<?php
/**
 * Hepsiburada: stok kodu, stok/fiyat, sipariş ve fatura bağlantısı.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Hepsiburada_Sync
 */
class Hub_Hepsiburada_Sync {

	const QUEUE = 'hub_hb_stock_queue';

	/**
	 * Stock change hook.
	 *
	 * @param WC_Product $product Product.
	 */
	public static function on_stock( $product ) {
		if ( $product instanceof WC_Product ) {
			self::enqueue( $product->get_id() );
		}
	}

	/**
	 * Queue a product after a WooCommerce stock or price change.
	 *
	 * @param int $product_id Product id.
	 */
	public static function enqueue( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id || ! Hub_Settings::is_enabled( 'hepsiburada' ) ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( $product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				self::enqueue( $child_id );
			}
			return;
		}
		$settings = Hub_Settings::get( 'hepsiburada' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$queue[ (string) $product_id ] = time();
		if ( count( $queue ) > 4000 ) {
			$queue = array_slice( $queue, -3000, null, true );
		}
		update_option( self::QUEUE, $queue, false );
		if ( ! wp_next_scheduled( 'hub_hepsiburada_flush' ) ) {
			wp_schedule_single_event( time() + 90, 'hub_hepsiburada_flush' );
		}
	}

	/**
	 * Push queued SKUs.
	 */
	public static function flush_stock() {
		if ( ! function_exists( 'wc_get_product' ) || ! Hub_Settings::is_enabled( 'hepsiburada' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'hepsiburada' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-hepsiburada.php';
		$items = array();
		$keep  = array();
		$sent  = array();
		foreach ( $queue as $product_id => $stamp ) {
			$row = self::stock_row( absint( $product_id ), $settings );
			if ( ! $row ) {
				continue;
			}
			$hash = md5( wp_json_encode( $row ) );
			if ( $hash === (string) get_post_meta( absint( $product_id ), '_hub_hb_push', true ) ) {
				continue;
			}
			if ( count( $items ) >= 1000 ) {
				$keep[ $product_id ] = $stamp;
				continue;
			}
			$items[] = $row;
			$sent[]  = array( 'id' => absint( $product_id ), 'hash' => $hash );
		}
		if ( $items ) {
			$result = Hub_API_Hepsiburada::push_inventory( $settings, $items );
			if ( is_wp_error( $result ) ) {
				Hub_Logger::add( 'hepsiburada', 'error', $result->get_error_message() );
				return;
			}
			foreach ( $sent as $item ) {
				update_post_meta( $item['id'], '_hub_hb_push', $item['hash'] );
			}
			Hub_Logger::add( 'hepsiburada', 'success', sprintf( __( '%d stok kodunun stok ve fiyatı gönderildi.', 'hub-entegrasyon' ), count( $sent ) ) );
		}
		Hub_Market_Kit::save_queue( self::QUEUE, $queue, $keep );
	}

	/**
	 * Pull orders and send invoice links.
	 */
	public static function cron() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'hepsiburada' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'hepsiburada' );
		require_once HUB_PATH . 'includes/api/class-hub-api-hepsiburada.php';
		if ( 'yes' === ( $settings['sync_orders'] ?? 'yes' ) ) {
			self::pull_orders( $settings );
		}
		if ( 'yes' === ( $settings['sync_invoice'] ?? 'yes' ) ) {
			self::push_invoices( $settings );
		}
		self::flush_stock();
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function pull_orders( $settings ) {
		$rows = Hub_API_Hepsiburada::open_orders( $settings );
		if ( is_wp_error( $rows ) ) {
			Hub_Logger::add( 'hepsiburada', 'error', $rows->get_error_message() );
		} else {
			$groups = array();
			foreach ( $rows as $row ) {
				$number = isset( $row['orderNumber'] ) ? (string) $row['orderNumber'] : '';
				if ( '' === $number ) {
					continue;
				}
				if ( ! isset( $groups[ $number ] ) ) {
					$groups[ $number ] = array();
				}
				$groups[ $number ][] = $row;
			}
			foreach ( $groups as $number => $lines ) {
				self::import_order( $settings, (string) $number, $lines );
			}
		}

		$cancelled = Hub_API_Hepsiburada::cancelled_orders( $settings );
		if ( ! is_wp_error( $cancelled ) ) {
			foreach ( $cancelled as $row ) {
				$order = self::find_order( isset( $row['orderNumber'] ) ? (string) $row['orderNumber'] : '' );
				if ( $order && ! $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'cancelled', __( 'Hepsiburada siparişi iptal edildi.', 'hub-entegrasyon' ) ) );
				}
			}
		}

		$delivered = Hub_API_Hepsiburada::delivered_packages( $settings );
		if ( ! is_wp_error( $delivered ) ) {
			foreach ( $delivered as $row ) {
				$package = isset( $row['packageNumber'] ) ? (string) $row['packageNumber'] : '';
				$order   = self::find_package( $package );
				if ( ! $order && isset( $row['orderNumber'] ) ) {
					$order = self::find_order( (string) $row['orderNumber'] );
				}
				if ( $order && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'completed', __( 'Hepsiburada paketi teslim edildi.', 'hub-entegrasyon' ) ) );
				}
			}
		}
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $number   HB order number.
	 * @param array  $lines    Line items.
	 */
	protected static function import_order( $settings, $number, $lines ) {
		self::quiet( array( __CLASS__, 'import_order_now' ), array( $settings, $number, $lines ) );
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $number   HB order number.
	 * @param array  $lines    Line items.
	 */
	public static function import_order_now( $settings, $number, $lines ) {
		if ( self::find_order( $number ) ) {
			return;
		}
		$order = wc_create_order( array( 'created_via' => 'hub-hepsiburada' ) );
		if ( ! $order instanceof WC_Order ) {
			Hub_Logger::add( 'hepsiburada', 'error', __( 'WooCommerce siparişi açılamadı.', 'hub-entegrasyon' ) );
			return;
		}
		self::fill_addresses( $order, $lines[0] );
		$sum   = 0.0;
		$pack  = array();
		foreach ( $lines as $line ) {
			$qty = isset( $line['quantity'] ) ? (int) $line['quantity'] : 1;
			if ( $qty < 1 ) {
				$qty = 1;
			}
			$inc = self::amount( isset( $line['totalPrice'] ) ? $line['totalPrice'] : null );
			if ( $inc <= 0 ) {
				$inc = self::amount( isset( $line['unitPrice'] ) ? $line['unitPrice'] : null ) * $qty;
			}
			$inc  = round( $inc, 2 );
			$rate = self::vat_percent( $line );
			$ex   = $rate > 0 ? round( $inc / ( 1 + ( $rate / 100 ) ), 2 ) : $inc;
			$tax  = round( $inc - $ex, 2 );
			$sum += $inc;
			$sku  = '';
			if ( ! empty( $line['merchantSku'] ) ) {
				$sku = (string) $line['merchantSku'];
			} elseif ( ! empty( $line['merchantSKU'] ) ) {
				$sku = (string) $line['merchantSKU'];
			}
			$item = new WC_Order_Item_Product();
			$pid  = $sku ? wc_get_product_id_by_sku( $sku ) : 0;
			if ( $pid ) {
				$product = wc_get_product( $pid );
				if ( $product && $product->is_type( 'variation' ) ) {
					$item->set_variation_id( $pid );
					$item->set_product_id( $product->get_parent_id() );
				} else {
					$item->set_product_id( $pid );
				}
			} else {
				Hub_Logger::add( 'hepsiburada', 'error', sprintf( __( 'Stok kodu eşleşmedi: %s', 'hub-entegrasyon' ), $sku ) );
			}
			$name = isset( $line['productName'] ) ? (string) $line['productName'] : $sku;
			$item->set_name( $name ? $name : $number );
			$item->set_quantity( $qty );
			$item->set_subtotal( $ex );
			$item->set_total( $ex );
			$item->set_subtotal_tax( $tax );
			$item->set_total_tax( $tax );
			$order->add_item( $item );
			if ( ! empty( $line['id'] ) ) {
				$pack[] = array(
					'id'       => (string) $line['id'],
					'quantity' => $qty,
				);
			}
		}
		$order->set_currency( 'TRY' );
		$order->set_payment_method_title( 'Hepsiburada' );
		$order->set_total( $sum );
		$order->set_date_paid( time() );
		$order->update_meta_data( '_hub_hb_order', $number );
		$order->set_status( 'processing' );
		$order->save();
		wc_reduce_stock_levels( $order->get_id() );
		$order->add_order_note( sprintf( __( 'Hepsiburada siparişi %s.', 'hub-entegrasyon' ), $number ) );
		$created = Hub_API_Hepsiburada::create_package( $settings, $pack );
		if ( is_wp_error( $created ) ) {
			Hub_Logger::add( 'hepsiburada', 'error', sprintf( __( 'Sipariş %1$s paket: %2$s', 'hub-entegrasyon' ), $number, $created->get_error_message() ) );
		} else {
			if ( ! empty( $created['package'] ) ) {
				$order->update_meta_data( '_hub_hb_package', $created['package'] );
			}
			if ( ! empty( $created['cargo'] ) ) {
				$order->update_meta_data( '_hub_hb_cargo', $created['cargo'] );
			}
			$order->save();
		}
		Hub_Logger::add( 'hepsiburada', 'success', sprintf( __( 'Sipariş #%1$s Hepsiburada %2$s', 'hub-entegrasyon' ), $order->get_id(), $number ) );
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function push_invoices( $settings ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 15,
				'status'       => array( 'processing', 'completed' ),
				'meta_key'     => '_hub_hb_package',
				'meta_compare' => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			$package = (string) $order->get_meta( '_hub_hb_package' );
			if ( '' === $package || $order->get_meta( '_hub_hb_invoice' ) ) {
				continue;
			}
			$link = self::invoice_link( $order );
			if ( '' === $link ) {
				continue;
			}
			$sent = Hub_API_Hepsiburada::send_invoice_link( $settings, $package, $link );
			if ( is_wp_error( $sent ) ) {
				Hub_Logger::add( 'hepsiburada', 'error', sprintf( __( 'Sipariş #%s fatura linki: %s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
				continue;
			}
			$order->update_meta_data( '_hub_hb_invoice', 'yes' );
			$order->save();
			$order->add_order_note( __( 'Fatura bağlantısı Hepsiburada paketine yazıldı.', 'hub-entegrasyon' ) );
		}
	}

	/**
	 * @param int   $product_id Product id.
	 * @param array $settings   Settings.
	 * @return array|null
	 */
	protected static function stock_row( $product_id, $settings ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || $product->is_type( 'variable' ) ) {
			return null;
		}
		$sku = Hub_Market_Kit::sku( $product );
		if ( '' === $sku ) {
			return null;
		}
		$days = isset( $settings['dispatch_time'] ) ? (int) $settings['dispatch_time'] : 2;
		if ( $days < 0 ) {
			$days = 0;
		}
		$row = array(
			'merchantSku'  => $sku,
			'dispatchTime' => $days,
		);
		if ( $product->managing_stock() ) {
			$row['availableStock'] = max( 0, min( 20000, (int) $product->get_stock_quantity() ) );
		} elseif ( ! $product->is_in_stock() ) {
			$row['availableStock'] = 0;
		}
		$sale = round( (float) $product->get_price(), 2 );
		if ( $sale > 0 ) {
			$row['price'] = $sale;
		}
		return $row;
	}

	/**
	 * @param string $number Order number.
	 * @return WC_Order|null
	 */
	protected static function find_order( $number ) {
		if ( '' === $number ) {
			return null;
		}
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'status'     => Hub_Market_Kit::any_status(),
				'meta_key'   => '_hub_hb_order',
				'meta_value' => $number,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * @param string $package Package number.
	 * @return WC_Order|null
	 */
	protected static function find_package( $package ) {
		if ( '' === $package ) {
			return null;
		}
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'status'     => Hub_Market_Kit::any_status(),
				'meta_key'   => '_hub_hb_package',
				'meta_value' => $package,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * @param WC_Order $order Order.
	 * @param array    $line  First line.
	 */
	protected static function fill_addresses( $order, $line ) {
		$ship = isset( $line['shippingAddress'] ) && is_array( $line['shippingAddress'] ) ? $line['shippingAddress'] : array();
		$bill = array();
		if ( isset( $line['invoice']['address'] ) && is_array( $line['invoice']['address'] ) ) {
			$bill = $line['invoice']['address'];
		}
		if ( ! $bill ) {
			$bill = $ship;
		}
		$name = isset( $ship['name'] ) ? (string) $ship['name'] : ( isset( $line['customerName'] ) ? (string) $line['customerName'] : '' );
		$parts = preg_split( '/\s+/', trim( $name ), 2 );
		$first = isset( $parts[0] ) ? $parts[0] : '';
		$last  = isset( $parts[1] ) ? $parts[1] : '';
		$order->set_billing_first_name( $first );
		$order->set_billing_last_name( $last );
		$order->set_billing_address_1( isset( $bill['address'] ) ? $bill['address'] : '' );
		$order->set_billing_city( isset( $bill['city'] ) ? $bill['city'] : '' );
		$order->set_billing_state( isset( $bill['district'] ) ? $bill['district'] : ( isset( $bill['town'] ) ? $bill['town'] : '' ) );
		$order->set_billing_country( 'TR' );
		$order->set_billing_phone( isset( $bill['phoneNumber'] ) ? $bill['phoneNumber'] : ( isset( $ship['phoneNumber'] ) ? $ship['phoneNumber'] : '' ) );
		$order->set_billing_email( Hub_Market_Kit::mail( isset( $ship['email'] ) ? $ship['email'] : '' ) );
		$order->set_shipping_first_name( $first );
		$order->set_shipping_last_name( $last );
		$order->set_shipping_address_1( isset( $ship['address'] ) ? $ship['address'] : '' );
		$order->set_shipping_city( isset( $ship['city'] ) ? $ship['city'] : '' );
		$order->set_shipping_state( isset( $ship['district'] ) ? $ship['district'] : ( isset( $ship['town'] ) ? $ship['town'] : '' ) );
		$order->set_shipping_country( 'TR' );
		$tax = '';
		if ( ! empty( $line['invoice']['taxNumber'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $line['invoice']['taxNumber'] );
		} elseif ( ! empty( $line['invoice']['turkishIdentityNumber'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $line['invoice']['turkishIdentityNumber'] );
		}
		if ( strlen( $tax ) >= 10 ) {
			$order->update_meta_data( 'vat_number', $tax );
		}
		if ( ! empty( $line['invoice']['taxOffice'] ) ) {
			$order->update_meta_data( 'tax_office', (string) $line['invoice']['taxOffice'] );
		}
	}

	/**
	 * @param mixed $node Price node.
	 * @return float
	 */
	protected static function amount( $node ) {
		if ( is_array( $node ) && isset( $node['amount'] ) ) {
			return (float) $node['amount'];
		}
		if ( is_numeric( $node ) ) {
			return (float) $node;
		}
		return 0.0;
	}

	/**
	 * @param array $line Line.
	 * @return float
	 */
	protected static function vat_percent( $line ) {
		if ( isset( $line['vatRate'] ) ) {
			return (float) $line['vatRate'];
		}
		if ( isset( $line['vat'] ) ) {
			$vat = (float) $line['vat'];
			return $vat > 0 && $vat <= 1 ? $vat * 100 : $vat;
		}
		return 0.0;
	}

	/**
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function invoice_link( $order ) {
		foreach ( array( '_hub_bf_pdf', '_hub_bh_url', '_hub_tyf_url', '_hub_hbf_url' ) as $key ) {
			$url = (string) $order->get_meta( $key );
			if ( 0 === strpos( $url, 'http://' ) || 0 === strpos( $url, 'https://' ) ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * @param callable $callback Callback.
	 * @param array    $args     Arguments.
	 * @return mixed
	 */
	protected static function quiet( $callback, $args = array() ) {
		return Hub_Market_Kit::quiet( $callback, $args, 'hepsiburada' );
	}
}
