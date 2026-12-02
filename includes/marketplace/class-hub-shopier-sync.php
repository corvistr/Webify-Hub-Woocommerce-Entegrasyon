<?php
/**
 * Shopier orders, stock and webhooks.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Shopier_Sync
 */
class Hub_Shopier_Sync {

	const QUEUE = 'hub_shopier_stock_queue';

	/**
	 * @param int $product_id Product id.
	 */
	public static function enqueue( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id || ! Hub_Settings::is_enabled( 'shopier' ) ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( $product && $product->is_type( 'variation' ) ) {
			$product_id = (int) $product->get_parent_id();
		}
		if ( $product && $product->is_type( 'variable' ) ) {
			$product_id = (int) $product->get_id();
		}
		$settings = Hub_Settings::get( 'shopier' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		if ( ! get_post_meta( $product_id, '_hub_shopier_id', true ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$queue[ (string) $product_id ] = time();
		if ( count( $queue ) > 2000 ) {
			$queue = array_slice( $queue, -1500, null, true );
		}
		update_option( self::QUEUE, $queue, false );
		if ( ! wp_next_scheduled( 'hub_shopier_flush' ) ) {
			wp_schedule_single_event( time() + 90, 'hub_shopier_flush' );
		}
	}

	/**
	 * @param WC_Product $product Product.
	 */
	public static function on_stock( $product ) {
		if ( $product instanceof WC_Product ) {
			self::enqueue( $product->get_id() );
		}
	}

	/**
	 * Push queued stock and prices.
	 */
	public static function flush_stock() {
		if ( ! function_exists( 'wc_get_product' ) || ! Hub_Settings::is_enabled( 'shopier' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'shopier' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-shopier.php';
		$keep = array();
		$sent = 0;
		// Failed rows go to the end, so they cannot block the rest.
		$tried  = 0;
		$failed = array();
		foreach ( $queue as $product_id => $stamp ) {
			if ( $tried >= 20 ) {
				$keep[ $product_id ] = $stamp;
				continue;
			}
			$product = wc_get_product( absint( $product_id ) );
			$remote  = $product ? (string) get_post_meta( $product->get_id(), '_hub_shopier_id', true ) : '';
			if ( ! $product || '' === $remote ) {
				continue;
			}
			$body = self::stock_body( $product );
			if ( is_wp_error( $body ) ) {
				Hub_Logger::add( 'shopier', 'error', $body->get_error_message() );
				continue;
			}
			$tried++;
			$result = Hub_API_Shopier::update_product( $settings, $remote, $body );
			if ( is_wp_error( $result ) ) {
				Hub_Logger::add( 'shopier', 'error', $result->get_error_message() );
				$failed[ $product_id ] = $stamp;
				continue;
			}
			$sent++;
		}
		Hub_Market_Kit::save_queue( self::QUEUE, $queue, $keep + $failed );
		if ( $sent ) {
			Hub_Logger::add( 'shopier', 'success', sprintf( __( '%d ürünün stok ve fiyatı Shopier’a gitti.', 'hub-entegrasyon' ), $sent ) );
		}
	}

	/**
	 * Pull orders and close shipped ones.
	 */
	public static function cron() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'shopier' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'shopier' );
		require_once HUB_PATH . 'includes/api/class-hub-api-shopier.php';
		if ( 'yes' === ( $settings['sync_orders'] ?? 'yes' ) ) {
			self::pull_orders( $settings );
		}
		if ( 'yes' === ( $settings['sync_fulfill'] ?? 'yes' ) ) {
			self::push_fulfillment( $settings );
		}
		self::flush_stock();
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function webhook( $request ) {
		$raw   = $request->get_body();
		$event = (string) $request->get_header( 'shopier-event' );
		if ( ! self::signature_ok( $request, $raw ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 401 );
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( ! Hub_Settings::is_enabled( 'shopier' ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		if ( ! function_exists( 'wc_create_order' ) ) {
			return new WP_REST_Response( array( 'ok' => false ), 503 );
		}
		if ( 'order.created' === $event ) {
			self::quiet( array( __CLASS__, 'import_order_now' ), array( $data ) );
		} elseif ( 'order.addressUpdated' === $event ) {
			self::update_address( $data );
		} elseif ( 'order.fulfilled' === $event ) {
			self::mark( isset( $data['id'] ) ? (string) $data['id'] : '', 'completed', __( 'Shopier gönderiyi kapattı.', 'hub-entegrasyon' ) );
		} elseif ( 'refund.updated' === $event ) {
			$status = isset( $data['status'] ) ? (string) $data['status'] : '';
			$order  = isset( $data['orderId'] ) ? (string) $data['orderId'] : '';
			if ( 'succeeded' === $status && '' !== $order ) {
				self::mark( $order, 'refunded', __( 'Shopier iadesi tamamlandı.', 'hub-entegrasyon' ) );
			}
		}
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function pull_orders( $settings ) {
		$rows = Hub_API_Shopier::orders( $settings, 'unfulfilled', 2 );
		if ( is_wp_error( $rows ) ) {
			Hub_Logger::add( 'shopier', 'error', $rows->get_error_message() );
			return;
		}
		foreach ( $rows as $row ) {
			self::quiet( array( __CLASS__, 'import_order_now' ), array( $row ) );
		}
	}

	/**
	 * @param array $row Order payload.
	 */
	public static function import_order_now( $row ) {
		$id = isset( $row['id'] ) ? (string) $row['id'] : '';
		if ( '' === $id || self::find_order( $id ) ) {
			return;
		}
		// The webhook and the hourly pull can carry the same order at the same moment.
		$lock = 'hub_shopier_lock_' . md5( $id );
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( time() - (int) get_option( $lock ) > 120 ) {
				delete_option( $lock );
			}
			return;
		}
		try {
			self::build_order( $id, $row );
		} finally {
			delete_option( $lock );
		}
	}

	/**
	 * @param string $id  Shopier order id.
	 * @param array  $row Order payload.
	 */
	protected static function build_order( $id, $row ) {
		$order = wc_create_order( array( 'created_via' => 'hub-shopier' ) );
		if ( ! $order instanceof WC_Order ) {
			Hub_Logger::add( 'shopier', 'error', __( 'WooCommerce siparişi açılamadı.', 'hub-entegrasyon' ) );
			return;
		}
		$ship = isset( $row['shippingInfo'] ) && is_array( $row['shippingInfo'] ) ? $row['shippingInfo'] : array();
		$bill = isset( $row['billingInfo'] ) && is_array( $row['billingInfo'] ) ? $row['billingInfo'] : $ship;
		self::address( $order, 'shipping', $ship );
		self::address( $order, 'billing', $bill );
		if ( ! empty( $row['note'] ) ) {
			$order->set_customer_note( (string) $row['note'] );
		}
		$lines = isset( $row['lineItems'] ) && is_array( $row['lineItems'] ) ? $row['lineItems'] : array();
		$type  = 'physical';
		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			if ( isset( $line['type'] ) && 'digital' === $line['type'] ) {
				$type = 'digital';
			}
			self::add_line( $order, $line );
		}
		$shipping = isset( $row['totals']['shipping'] ) ? (float) $row['totals']['shipping'] : 0;
		if ( $shipping > 0 ) {
			$item = new WC_Order_Item_Shipping();
			$item->set_method_title( 'Shopier' );
			$item->set_total( $shipping );
			$order->add_item( $item );
		}
		$grand = isset( $row['totals']['total'] ) ? (float) $row['totals']['total'] : 0;
		$currency = isset( $row['currency'] ) ? strtoupper( (string) $row['currency'] ) : '';
		if ( isset( get_woocommerce_currencies()[ $currency ] ) ) {
			$order->set_currency( $currency );
		}
		$order->set_payment_method_title( 'Shopier' );
		$order->update_meta_data( '_hub_shopier_order', $id );
		$order->update_meta_data( '_hub_channel', 'shopier' );
		$order->update_meta_data( '_hub_shopier_type', $type );
		if ( ! empty( $bill['nationalId'] ) ) {
			$order->update_meta_data( '_hub_shopier_tckn', (string) $bill['nationalId'] );
		}
		if ( ! empty( $bill['taxNumber'] ) ) {
			$order->update_meta_data( '_hub_shopier_tax', (string) $bill['taxNumber'] );
		}
		if ( ! empty( $bill['taxOffice'] ) ) {
			$order->update_meta_data( '_hub_shopier_tax_office', (string) $bill['taxOffice'] );
		}
		$order->calculate_totals( false );
		if ( $grand > 0 ) {
			$order->set_total( $grand );
		}
		$order->set_status( 'processing' );
		$order->set_date_paid( time() );
		$order->save();
		$order->add_order_note( sprintf( __( 'Shopier siparişi %s alındı.', 'hub-entegrasyon' ), $id ) );
		Hub_Logger::add( 'shopier', 'success', sprintf( __( 'Sipariş #%s Shopier %s', 'hub-entegrasyon' ), $order->get_id(), $id ) );
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function push_fulfillment( $settings ) {
		$orders = wc_get_orders(
			array(
				'limit'      => 20,
				'status'     => array( 'processing', 'completed' ),
				'meta_key'   => '_hub_channel',
				'meta_value' => 'shopier',
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( '_hub_shopier_closed' ) || ! $order->get_meta( '_hub_tracking' ) ) {
				continue;
			}
			$remote = (string) $order->get_meta( '_hub_shopier_order' );
			if ( '' === $remote ) {
				continue;
			}
			$result = Hub_API_Shopier::fulfill(
				$settings,
				$remote,
				self::company( (string) $order->get_meta( '_hub_carrier' ) ),
				(string) $order->get_meta( '_hub_tracking' ),
				(string) $order->get_meta( '_hub_shopier_type' )
			);
			if ( is_wp_error( $result ) ) {
				Hub_Logger::add( 'shopier', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order->get_id(), $result->get_error_message() ) );
				continue;
			}
			$order->update_meta_data( '_hub_shopier_closed', 'yes' );
			$order->save();
			$order->add_order_note( __( 'Shopier gönderisi kapatıldı.', 'hub-entegrasyon' ) );
		}
	}

	/**
	 * @param WC_Order             $order Order.
	 * @param array<string,mixed>  $line  Line.
	 */
	protected static function add_line( $order, $line ) {
		$qty = isset( $line['quantity'] ) ? (int) $line['quantity'] : 1;
		if ( $qty < 1 ) {
			$qty = 1;
		}
		$total = isset( $line['total'] ) ? (float) $line['total'] : 0;
		$unit  = isset( $line['price'] ) ? (float) $line['price'] : 0;
		if ( $total <= 0 && $unit > 0 ) {
			$total = $unit * $qty;
		}
		$product = null;
		$remote  = isset( $line['productId'] ) ? (string) $line['productId'] : '';
		if ( '' !== $remote ) {
			$found = get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => '_hub_shopier_id',
					'meta_value'     => $remote,
				)
			);
			if ( $found ) {
				$product = wc_get_product( (int) $found[0] );
			}
		}
		$item = new WC_Order_Item_Product();
		if ( $product ) {
			$item->set_product( $product );
		}
		$name = isset( $line['title'] ) ? (string) $line['title'] : __( 'Shopier ürünü', 'hub-entegrasyon' );
		if ( ! empty( $line['selection'] ) && is_array( $line['selection'] ) ) {
			$bits = array();
			foreach ( $line['selection'] as $pick ) {
				if ( is_array( $pick ) && ! empty( $pick['title'] ) ) {
					$bits[] = (string) $pick['title'];
				}
			}
			if ( $bits ) {
				$name .= ' (' . implode( ', ', $bits ) . ')';
			}
		}
		$item->set_name( $name );
		$item->set_quantity( $qty );
		$item->set_subtotal( $total );
		$item->set_total( $total );
		$order->add_item( $item );
	}

	/**
	 * @param WC_Order            $order Order.
	 * @param string              $kind  billing or shipping.
	 * @param array<string,mixed> $info  Address.
	 */
	protected static function address( $order, $kind, $info ) {
		$map = array(
			'first_name' => 'firstName',
			'last_name'  => 'lastName',
			'company'    => 'company',
			'address_1'  => 'address',
			'address_2'  => 'district',
			'city'       => 'city',
			'state'      => 'state',
			'postcode'   => 'postcode',
			'email'      => 'email',
			'phone'      => 'phone',
		);
		foreach ( $map as $wc => $key ) {
			if ( ! isset( $info[ $key ] ) ) {
				continue;
			}
			$setter = 'set_' . $kind . '_' . $wc;
			if ( is_callable( array( $order, $setter ) ) ) {
				$order->$setter( 'email' === $wc ? Hub_Market_Kit::mail( $info[ $key ] ) : (string) $info[ $key ] );
			}
		}
		$country = isset( $info['country'] ) ? (string) $info['country'] : '';
		if ( strlen( $country ) > 2 ) {
			$fold    = function_exists( 'mb_strtolower' ) ? mb_strtolower( $country, 'UTF-8' ) : strtolower( $country );
			$country = ( false !== strpos( $fold, 'turk' ) || false !== strpos( $fold, 'türk' ) ) ? 'TR' : '';
		}
		if ( '' !== $country ) {
			$setter = 'set_' . $kind . '_country';
			$order->$setter( strtoupper( $country ) );
		}
	}

	/**
	 * @param array $row Order payload.
	 */
	protected static function update_address( $row ) {
		$id    = isset( $row['id'] ) ? (string) $row['id'] : '';
		$order = self::find_order( $id );
		if ( ! $order ) {
			return;
		}
		$ship = isset( $row['shippingInfo'] ) && is_array( $row['shippingInfo'] ) ? $row['shippingInfo'] : array();
		self::address( $order, 'shipping', $ship );
		$order->save();
	}

	/**
	 * @param string $remote  Shopier order id.
	 * @param string $status  Woo status.
	 * @param string $note    Note.
	 */
	protected static function mark( $remote, $status, $note ) {
		$order = self::find_order( $remote );
		// A refund can follow a completed order.
		$final = 'refunded' === $status ? array( 'cancelled', 'refunded' ) : array( 'completed', 'cancelled', 'refunded' );
		if ( ! $order || $order->has_status( $final ) ) {
			return;
		}
		self::quiet( array( $order, 'update_status' ), array( $status, $note ) );
	}

	/**
	 * @param string $id Shopier order id.
	 * @return WC_Order|null
	 */
	protected static function find_order( $id ) {
		if ( '' === $id || ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'status'     => Hub_Market_Kit::any_status(),
				'meta_key'   => '_hub_shopier_order',
				'meta_value' => $id,
			)
		);
		return $orders ? $orders[0] : null;
	}

	/**
	 * @param WC_Product $product Product.
	 * @return array|WP_Error
	 */
	protected static function stock_body( $product ) {
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'TRY';
		if ( ! in_array( $currency, array( 'TRY', 'USD', 'EUR' ), true ) ) {
			return new WP_Error( 'hub_shopier', __( 'Shopier para birimi TRY, USD veya EUR olmalıdır.', 'hub-entegrasyon' ) );
		}
		if ( $product->is_type( 'variable' ) ) {
			$picks = get_post_meta( $product->get_id(), '_hub_shopier_picks', true );
			if ( ! is_array( $picks ) || ! $picks ) {
				return new WP_Error( 'hub_shopier', __( 'Varyasyon eşlemesi yok.', 'hub-entegrasyon' ) );
			}
			$variants = array();
			$first    = true;
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( ! $child || empty( $picks[ $child_id ] ) || ! is_array( $picks[ $child_id ] ) ) {
					continue;
				}
				$variants[] = array(
					'selectionId'   => array_values( $picks[ $child_id ] ),
					'stockQuantity' => self::qty( $child ),
					'priceData'     => array(
						'currency' => $currency,
						'price'    => self::money( (float) $child->get_price() ),
					),
					'primary'       => $first,
				);
				$first = false;
			}
			if ( ! $variants ) {
				return new WP_Error( 'hub_shopier', __( 'Güncellenecek varyasyon yok.', 'hub-entegrasyon' ) );
			}
			return array( 'variants' => $variants );
		}
		return array(
			'stockQuantity' => self::qty( $product ),
			'priceData'     => array(
				'currency' => $currency,
				'price'    => self::money( (float) $product->get_price() ),
			),
		);
	}

	/**
	 * @param WC_Product $product Product.
	 * @return int
	 */
	protected static function qty( $product ) {
		if ( ! $product->managing_stock() ) {
			return $product->is_in_stock() ? 1 : 0;
		}
		return max( 0, (int) $product->get_stock_quantity() );
	}

	/**
	 * @param float $amount Amount.
	 * @return string
	 */
	protected static function money( $amount ) {
		return number_format( $amount, 2, '.', '' );
	}

	/**
	 * @param string $carrier Hub carrier id.
	 * @return string
	 */
	protected static function company( $carrier ) {
		$map = array(
			'yurtici' => 'yurtici',
			'ptt'     => 'ptt',
			'aras'    => 'aras',
			'surat'   => 'surat',
			'hepsijet'=> 'hepsijet',
			'dhl'     => 'dhl',
		);
		return isset( $map[ $carrier ] ) ? $map[ $carrier ] : 'other';
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @param string          $raw     Body.
	 * @return bool
	 */
	protected static function signature_ok( $request, $raw ) {
		$tokens = get_option( 'hub_shopier_hook_tokens', array() );
		if ( ! is_array( $tokens ) || ! $tokens ) {
			// Without a token nobody can be verified. Orders still arrive with the hourly pull.
			return false;
		}
		$given = (string) $request->get_header( 'shopier-signature' );
		$stamp = (string) $request->get_header( 'shopier-timestamp' );
		if ( '' === $given ) {
			return false;
		}
		foreach ( $tokens as $token ) {
			$token = (string) $token;
			if ( '' === $token ) {
				continue;
			}
			$checks = array(
				hash_hmac( 'sha256', $raw, $token ),
				base64_encode( hash_hmac( 'sha256', $raw, $token, true ) ),
				hash_hmac( 'sha256', $stamp . '.' . $raw, $token ),
				base64_encode( hash_hmac( 'sha256', $stamp . '.' . $raw, $token, true ) ),
			);
			foreach ( $checks as $check ) {
				if ( strlen( $check ) === strlen( $given ) && hash_equals( $check, $given ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * @param callable $callback Callback.
	 * @param array    $args     Arguments.
	 * @return mixed
	 */
	protected static function quiet( $callback, $args = array() ) {
		return Hub_Market_Kit::quiet( $callback, $args, 'shopier' );
	}
}
