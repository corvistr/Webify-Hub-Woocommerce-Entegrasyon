<?php
/**
 * n11: stock code, seller packages and invoice link.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

class Hub_N11_Sync {

	const QUEUE = 'hub_n11_stock_queue';

	/**
	 * @param WC_Product $product Product.
	 */
	public static function on_stock( $product ) {
		if ( $product instanceof WC_Product ) {
			self::enqueue( $product->get_id() );
		}
	}

	/**
	 * @param int $product_id Product id.
	 */
	public static function enqueue( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id || ! Hub_Settings::is_enabled( 'n11' ) ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( $product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				self::enqueue( $child_id );
			}
			return;
		}
		$settings = Hub_Settings::get( 'n11' );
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
		if ( ! wp_next_scheduled( 'hub_n11_flush' ) ) {
			wp_schedule_single_event( time() + 90, 'hub_n11_flush' );
		}
	}

	/**
	 * Push queued stock codes.
	 */
	public static function flush_stock() {
		if ( ! function_exists( 'wc_get_product' ) || ! Hub_Settings::is_enabled( 'n11' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'n11' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-n11.php';
		$items = array();
		$keep  = array();
		$sent  = array();
		foreach ( $queue as $product_id => $stamp ) {
			$row = self::stock_row( absint( $product_id ) );
			if ( ! $row ) {
				continue;
			}
			$hash = md5( wp_json_encode( $row ) );
			if ( $hash === (string) get_post_meta( absint( $product_id ), '_hub_n11_push', true ) ) {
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
			$result = Hub_API_N11::push_stock( $settings, $items );
			if ( is_wp_error( $result ) ) {
				Hub_Logger::add( 'n11', 'error', $result->get_error_message() );
				return;
			}
			foreach ( $sent as $item ) {
				update_post_meta( $item['id'], '_hub_n11_push', $item['hash'] );
			}
			Hub_Logger::add( 'n11', 'success', sprintf( __( '%d stok kodunun stok ve fiyatı gönderildi.', 'hub-entegrasyon' ), count( $sent ) ) );
		}
		Hub_Market_Kit::save_queue( self::QUEUE, $queue, $keep );
	}

	/**
	 * Pull seller packages and send invoice links.
	 */
	public static function cron() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'n11' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'n11' );
		require_once HUB_PATH . 'includes/api/class-hub-api-n11.php';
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
		foreach ( array( 'Created', 'Picking', 'Shipped' ) as $status ) {
			$rows = Hub_API_N11::packages( $settings, $status );
			if ( is_wp_error( $rows ) ) {
				Hub_Logger::add( 'n11', 'error', $rows->get_error_message() );
				continue;
			}
			foreach ( $rows as $row ) {
				self::quiet( array( __CLASS__, 'import_now' ), array( $settings, $row, $status ) );
			}
		}
		foreach ( array( 'Cancelled', 'Unpacked', 'UnSupplied' ) as $status ) {
			$rows = Hub_API_N11::packages( $settings, $status );
			if ( is_wp_error( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				$order = self::find_order( $row );
				if ( $order && ! $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'cancelled', __( 'n11 paketi iptal edildi.', 'hub-entegrasyon' ) ) );
				}
			}
		}
		$rows = Hub_API_N11::packages( $settings, 'Delivered' );
		if ( ! is_wp_error( $rows ) ) {
			foreach ( $rows as $row ) {
				$order = self::find_order( $row );
				if ( $order && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'completed', __( 'n11 paketi teslim edildi.', 'hub-entegrasyon' ) ) );
				}
			}
		}
	}

	/**
	 * @param array  $settings Settings.
	 * @param array  $row      Package.
	 * @param string $status   Status.
	 */
	public static function import_now( $settings, $row, $status ) {
		if ( self::find_order( $row ) ) {
			return;
		}
		$package_id = isset( $row['id'] ) ? (string) $row['id'] : '';
		$order_no   = isset( $row['orderNumber'] ) ? (string) $row['orderNumber'] : '';
		if ( '' === $order_no ) {
			return;
		}
		$order = wc_create_order( array( 'created_via' => 'hub-n11' ) );
		if ( ! $order instanceof WC_Order ) {
			Hub_Logger::add( 'n11', 'error', __( 'WooCommerce siparişi açılamadı.', 'hub-entegrasyon' ) );
			return;
		}
		self::fill_address( $order, $row );
		$sum   = 0.0;
		$lines = array();
		foreach ( isset( $row['lines'] ) && is_array( $row['lines'] ) ? $row['lines'] : array() as $line ) {
			if ( isset( $line['sender'] ) && 'N11' === strtoupper( (string) $line['sender'] ) ) {
				continue;
			}
			$qty  = isset( $line['quantity'] ) ? (int) $line['quantity'] : 1;
			$qty  = $qty < 1 ? 1 : $qty;
			$inc  = isset( $line['sellerInvoiceAmount'] ) ? (float) $line['sellerInvoiceAmount'] : 0;
			$rate = isset( $line['vatRate'] ) ? (float) $line['vatRate'] : 0;
			$ex   = $rate > 0 ? round( $inc / ( 1 + ( $rate / 100 ) ), 2 ) : $inc;
			$tax  = round( $inc - $ex, 2 );
			$sum += $inc;
			$item = new WC_Order_Item_Product();
			$sku  = isset( $line['stockCode'] ) ? (string) $line['stockCode'] : '';
			$pid  = $sku ? wc_get_product_id_by_sku( $sku ) : 0;
			if ( $pid ) {
				$item->set_product_id( $pid );
				$product = wc_get_product( $pid );
				if ( $product && $product->is_type( 'variation' ) ) {
					$item->set_variation_id( $pid );
					$item->set_product_id( $product->get_parent_id() );
				}
			} elseif ( '' !== $sku ) {
				Hub_Logger::add( 'n11', 'error', sprintf( __( 'Stok kodu eşleşmedi: %s', 'hub-entegrasyon' ), $sku ) );
			}
			$item->set_name( isset( $line['productName'] ) ? (string) $line['productName'] : $sku );
			$item->set_quantity( $qty );
			$item->set_subtotal( $ex );
			$item->set_total( $ex );
			$item->set_subtotal_tax( $tax );
			$item->set_total_tax( $tax );
			$order->add_item( $item );
			if ( ! empty( $line['orderLineId'] ) ) {
				$lines[] = (int) $line['orderLineId'];
			}
		}
		if ( ! $order->get_item_count() ) {
			$order->delete( true );
			return;
		}
		$order->set_currency( 'TRY' );
		$order->set_payment_method_title( 'n11' );
		$order->set_total( $sum );
		$order->set_date_paid( time() );
		$order->update_meta_data( '_hub_n11_package', $package_id );
		$order->update_meta_data( '_hub_n11_order', $order_no );
		$order->update_meta_data( '_hub_n11_status', $status );
		if ( ! empty( $row['micro'] ) ) {
			$order->update_meta_data( '_hub_n11_micro', 'yes' );
		}
		if ( ! empty( $row['cargoTrackingNumber'] ) ) {
			$order->update_meta_data( '_hub_n11_cargo', (string) $row['cargoTrackingNumber'] );
		}
		$order->set_status( 'Delivered' === $status ? 'completed' : 'processing' );
		$order->save();
		wc_reduce_stock_levels( $order->get_id() );
		$order->add_order_note( sprintf( __( 'n11 siparişi %1$s, paket %2$s.', 'hub-entegrasyon' ), $order_no, $package_id ) );
		if ( 'Created' === $status && $lines ) {
			$pick = Hub_API_N11::mark_picking( $settings, $lines );
			if ( is_wp_error( $pick ) ) {
				Hub_Logger::add( 'n11', 'error', sprintf( __( 'Sipariş %1$s hazırlanıyor bildirimi: %2$s', 'hub-entegrasyon' ), $order_no, $pick->get_error_message() ) );
			}
		}
		Hub_Logger::add( 'n11', 'success', sprintf( __( 'Sipariş #%1$s n11 %2$s', 'hub-entegrasyon' ), $order->get_id(), $order_no ) );
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function push_invoices( $settings ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 15,
				'status'       => array( 'processing', 'completed' ),
				'meta_key'     => '_hub_n11_order',
				'meta_compare' => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( '_hub_n11_invoice' ) || 'yes' === (string) $order->get_meta( '_hub_n11_micro' ) ) {
				continue;
			}
			$link = self::invoice_link( $order );
			if ( '' === $link ) {
				continue;
			}
			$sent = Hub_API_N11::send_invoice_link( $settings, (string) $order->get_meta( '_hub_n11_order' ), $link );
			if ( is_wp_error( $sent ) ) {
				Hub_Logger::add( 'n11', 'error', sprintf( __( 'Sipariş #%s fatura linki: %s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
				continue;
			}
			$order->update_meta_data( '_hub_n11_invoice', 'yes' );
			$order->save();
			$order->add_order_note( __( 'Fatura bağlantısı n11 siparişine yazıldı.', 'hub-entegrasyon' ) );
		}
	}

	/**
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function invoice_link( $order ) {
		foreach ( array( '_hub_bf_pdf', '_hub_bh_url', '_hub_tyf_url', '_hub_hbf_url' ) as $key ) {
			$url = (string) $order->get_meta( $key );
			if ( 0 !== strpos( $url, 'https://' ) ) {
				continue;
			}
			$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			if ( preg_match( '/\.(pdf|png|jpe?g)$/', $path ) ) {
				return $url;
			}
		}
		return '';
	}

	/**
	 * @param int $product_id Product id.
	 * @return array|null
	 */
	protected static function stock_row( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || $product->is_type( 'variable' ) ) {
			return null;
		}
		$code = Hub_Market_Kit::sku( $product );
		if ( '' === $code ) {
			return null;
		}
		$sale = round( (float) $product->get_price(), 2 );
		if ( $sale <= 0 ) {
			return null;
		}
		$regular = round( (float) $product->get_regular_price(), 2 );
		$list    = $regular >= $sale ? $regular : $sale;
		$qty     = 0;
		if ( $product->managing_stock() ) {
			$qty = max( 0, (int) $product->get_stock_quantity() );
		} elseif ( $product->is_in_stock() ) {
			$qty = 20;
		}
		return array(
			'stockCode' => $code,
			'listPrice' => number_format( $list, 2, '.', '' ),
			'salePrice' => number_format( $sale, 2, '.', '' ),
			'quantity'  => $qty,
		);
	}

	/**
	 * @param array $row Package.
	 * @return WC_Order|null
	 */
	protected static function find_order( $row ) {
		$id = isset( $row['id'] ) ? (string) $row['id'] : '';
		if ( '' !== $id ) {
			$found = wc_get_orders(
				array(
					'limit'      => 1,
					'status'     => Hub_Market_Kit::any_status(),
					'meta_key'   => '_hub_n11_package',
					'meta_value' => $id,
				)
			);
			return $found ? $found[0] : null;
		}
		$no = isset( $row['orderNumber'] ) ? (string) $row['orderNumber'] : '';
		if ( '' === $no ) {
			return null;
		}
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'status'     => Hub_Market_Kit::any_status(),
				'meta_key'   => '_hub_n11_order',
				'meta_value' => $no,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * @param WC_Order $order Order.
	 * @param array    $row   Package.
	 */
	protected static function fill_address( $order, $row ) {
		$bill = isset( $row['billingAddress'] ) && is_array( $row['billingAddress'] ) ? $row['billingAddress'] : array();
		$ship = isset( $row['shippingAddress'] ) && is_array( $row['shippingAddress'] ) ? $row['shippingAddress'] : $bill;
		$name = isset( $bill['fullName'] ) ? (string) $bill['fullName'] : ( isset( $row['customerfullName'] ) ? (string) $row['customerfullName'] : '' );
		$parts = preg_split( '/\s+/', trim( $name ), 2 );
		$order->set_billing_first_name( isset( $parts[0] ) ? $parts[0] : '' );
		$order->set_billing_last_name( isset( $parts[1] ) ? $parts[1] : '' );
		if ( isset( $bill['invoiceType'] ) && 2 === (int) $bill['invoiceType'] ) {
			$order->set_billing_company( $name );
		}
		$order->set_billing_address_1( isset( $bill['address'] ) ? (string) $bill['address'] : '' );
		$order->set_billing_city( isset( $bill['city'] ) ? (string) $bill['city'] : '' );
		$order->set_billing_state( isset( $bill['district'] ) ? (string) $bill['district'] : '' );
		$order->set_billing_postcode( isset( $bill['postalCode'] ) ? (string) $bill['postalCode'] : '' );
		$order->set_billing_country( 'TR' );
		$order->set_billing_phone( isset( $bill['gsm'] ) ? (string) $bill['gsm'] : '' );
		$order->set_billing_email( Hub_Market_Kit::mail( isset( $row['customerEmail'] ) ? (string) $row['customerEmail'] : '' ) );
		$ship_name = isset( $ship['fullName'] ) ? (string) $ship['fullName'] : $name;
		$ship_parts = preg_split( '/\s+/', trim( $ship_name ), 2 );
		$order->set_shipping_first_name( isset( $ship_parts[0] ) ? $ship_parts[0] : '' );
		$order->set_shipping_last_name( isset( $ship_parts[1] ) ? $ship_parts[1] : '' );
		$order->set_shipping_address_1( isset( $ship['address'] ) ? (string) $ship['address'] : '' );
		$order->set_shipping_city( isset( $ship['city'] ) ? (string) $ship['city'] : '' );
		$order->set_shipping_state( isset( $ship['district'] ) ? (string) $ship['district'] : '' );
		$order->set_shipping_postcode( isset( $ship['postalCode'] ) ? (string) $ship['postalCode'] : '' );
		$order->set_shipping_country( 'TR' );
		$tax = '';
		if ( ! empty( $row['taxId'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $row['taxId'] );
		} elseif ( ! empty( $bill['taxId'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $bill['taxId'] );
		} elseif ( ! empty( $row['tcIdentityNumber'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $row['tcIdentityNumber'] );
		}
		if ( strlen( $tax ) >= 10 ) {
			$order->update_meta_data( 'vat_number', $tax );
		}
		if ( ! empty( $row['taxOffice'] ) ) {
			$order->update_meta_data( 'tax_office', (string) $row['taxOffice'] );
		}
	}

	/**
	 * @param callable $callback Callback.
	 * @param array    $args     Arguments.
	 * @return mixed
	 */
	protected static function quiet( $callback, $args = array() ) {
		return Hub_Market_Kit::quiet( $callback, $args, 'n11' );
	}
}
