<?php
/**
 * Trendyol Türkiye: barkod stok/fiyat, sipariş ve fatura bağlantısı.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Trendyol_Sync
 */
class Hub_Trendyol_Sync {

	const QUEUE = 'hub_ty_stock_queue';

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
		if ( ! $product_id || ! Hub_Settings::is_enabled( 'trendyol' ) ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( $product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				self::enqueue( $child_id );
			}
			return;
		}
		$settings = Hub_Settings::get( 'trendyol' );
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
		if ( ! wp_next_scheduled( 'hub_trendyol_flush' ) ) {
			wp_schedule_single_event( time() + 90, 'hub_trendyol_flush' );
		}
	}

	/**
	 * Push queued barcodes.
	 */
	public static function flush_stock() {
		if ( ! function_exists( 'wc_get_product' ) || ! Hub_Settings::is_enabled( 'trendyol' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'trendyol' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-trendyol.php';
		$items = array();
		$keep  = array();
		$sent  = array();
		foreach ( $queue as $product_id => $stamp ) {
			$row = self::stock_row( absint( $product_id ) );
			if ( ! $row ) {
				continue;
			}
			$hash = md5( wp_json_encode( $row ) );
			if ( $hash === (string) get_post_meta( absint( $product_id ), '_hub_ty_push', true ) ) {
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
			$result = Hub_API_Trendyol::push_inventory( $settings, $items );
			if ( is_wp_error( $result ) ) {
				Hub_Logger::add( 'trendyol', 'error', $result->get_error_message() );
				return;
			}
			foreach ( $sent as $item ) {
				update_post_meta( $item['id'], '_hub_ty_push', $item['hash'] );
			}
			Hub_Logger::add( 'trendyol', 'success', sprintf( __( '%d barkodun stok ve fiyatı gönderildi.', 'hub-entegrasyon' ), count( $sent ) ) );
		}
		Hub_Market_Kit::save_queue( self::QUEUE, $queue, $keep );
	}

	/**
	 * Pull Turkey packages and send invoice links.
	 */
	public static function cron() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'trendyol' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'trendyol' );
		require_once HUB_PATH . 'includes/api/class-hub-api-trendyol.php';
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
		foreach ( array( 'Created', 'Picking' ) as $status ) {
			$rows = Hub_API_Trendyol::packages( $settings, $status );
			if ( is_wp_error( $rows ) ) {
				Hub_Logger::add( 'trendyol', 'error', $rows->get_error_message() );
				continue;
			}
			foreach ( $rows as $row ) {
				self::import_package( $settings, $row, $status );
			}
		}
		foreach ( array( 'Cancelled', 'UnSupplied' ) as $status ) {
			$rows = Hub_API_Trendyol::packages( $settings, $status );
			if ( is_wp_error( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				$order = self::find_order( $row );
				if ( $order && ! $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'cancelled', __( 'Trendyol paketi iptal edildi.', 'hub-entegrasyon' ) ) );
				}
			}
		}
		$rows = Hub_API_Trendyol::packages( $settings, 'Delivered' );
		if ( ! is_wp_error( $rows ) ) {
			foreach ( $rows as $row ) {
				$order = self::find_order( $row );
				if ( $order && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'completed', __( 'Trendyol paketi teslim edildi.', 'hub-entegrasyon' ) ) );
				}
			}
		}
	}

	/**
	 * @param array  $settings Settings.
	 * @param array  $row      Package.
	 * @param string $status   Status.
	 */
	protected static function import_package( $settings, $row, $status ) {
		self::quiet( array( __CLASS__, 'import_package_now' ), array( $settings, $row, $status ) );
	}

	/**
	 * @param array  $settings Settings.
	 * @param array  $row      Package.
	 * @param string $status   Status.
	 */
	public static function import_package_now( $settings, $row, $status ) {
		if ( self::find_order( $row ) ) {
			return;
		}
		$package_id = self::package_id( $row );
		if ( ! $package_id ) {
			return;
		}
		$order = wc_create_order( array( 'created_via' => 'hub-trendyol' ) );
		if ( ! $order instanceof WC_Order ) {
			Hub_Logger::add( 'trendyol', 'error', __( 'WooCommerce siparişi açılamadı.', 'hub-entegrasyon' ) );
			return;
		}
		self::fill_addresses( $order, $row );
		$lines = array();
		$sum   = 0.0;
		foreach ( isset( $row['lines'] ) && is_array( $row['lines'] ) ? $row['lines'] : array() as $line ) {
			$qty = isset( $line['quantity'] ) ? (int) $line['quantity'] : 1;
			if ( $qty < 1 ) {
				$qty = 1;
			}
			$unit = isset( $line['lineUnitPrice'] ) ? (float) $line['lineUnitPrice'] : 0;
			$inc  = round( $unit * $qty, 2 );
			$rate = isset( $line['vatRate'] ) ? (float) $line['vatRate'] : 0;
			$ex   = $rate > 0 ? round( $inc / ( 1 + ( $rate / 100 ) ), 2 ) : $inc;
			$tax  = round( $inc - $ex, 2 );
			$sum += $inc;
			$item = new WC_Order_Item_Product();
			$sku  = isset( $line['barcode'] ) ? (string) $line['barcode'] : '';
			$pid  = $sku ? wc_get_product_id_by_sku( $sku ) : 0;
			if ( $pid ) {
				$item->set_product_id( $pid );
				$product = wc_get_product( $pid );
				if ( $product && $product->is_type( 'variation' ) ) {
					$item->set_variation_id( $pid );
					$item->set_product_id( $product->get_parent_id() );
				}
			} else {
				Hub_Logger::add( 'trendyol', 'error', sprintf( __( 'Barkod eşleşmedi: %s', 'hub-entegrasyon' ), $sku ) );
			}
			$item->set_name( isset( $line['productName'] ) ? (string) $line['productName'] : $sku );
			$item->set_quantity( $qty );
			$item->set_subtotal( $ex );
			$item->set_total( $ex );
			$item->set_subtotal_tax( $tax );
			$item->set_total_tax( $tax );
			$order->add_item( $item );
			if ( ! empty( $line['lineId'] ) ) {
				$lines[] = array(
					'lineId'   => (int) $line['lineId'],
					'quantity' => $qty,
				);
			}
		}
		$order->set_currency( 'TRY' );
		$order->set_payment_method_title( 'Trendyol' );
		$order->set_total( $sum );
		$order->set_date_paid( time() );
		$order->update_meta_data( '_hub_ty_package', (string) $package_id );
		$order->update_meta_data( '_hub_ty_order', isset( $row['orderNumber'] ) ? (string) $row['orderNumber'] : '' );
		$order->update_meta_data( '_hub_ty_status', $status );
		$order->update_meta_data( '_hub_ty_lines', wp_json_encode( $lines ) );
		if ( ! empty( $row['cargoTrackingNumber'] ) ) {
			$order->update_meta_data( '_hub_ty_cargo', (string) $row['cargoTrackingNumber'] );
		}
		$order->set_status( 'processing' );
		$order->save();
		wc_reduce_stock_levels( $order->get_id() );
		$order->add_order_note( sprintf( __( 'Trendyol siparişi %1$s, paket %2$s.', 'hub-entegrasyon' ), $order->get_meta( '_hub_ty_order' ), $package_id ) );
		if ( 'Created' === $status ) {
			$pick = Hub_API_Trendyol::mark_picking( $settings, $package_id, $lines );
			if ( is_wp_error( $pick ) ) {
				Hub_Logger::add( 'trendyol', 'error', sprintf( __( 'Paket %1$s hazırlanıyor bildirimi: %2$s', 'hub-entegrasyon' ), $package_id, $pick->get_error_message() ) );
			}
		}
		Hub_Logger::add( 'trendyol', 'success', sprintf( __( 'Sipariş #%1$s Trendyol paket %2$s', 'hub-entegrasyon' ), $order->get_id(), $package_id ) );
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function push_invoices( $settings ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 15,
				'status'       => array( 'processing', 'completed' ),
				'meta_key'     => '_hub_ty_package',
				'meta_compare' => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( '_hub_ty_invoice' ) || ! $order->get_meta( '_hub_ty_package' ) ) {
				continue;
			}
			$link = self::invoice_link( $order );
			if ( '' === $link ) {
				continue;
			}
			$number = (string) $order->get_meta( '_hub_bf_no' );
			if ( '' === $number ) {
				$number = (string) $order->get_meta( '_hub_parasut_no' );
			}
			$sent = Hub_API_Trendyol::send_invoice_link( $settings, (int) $order->get_meta( '_hub_ty_package' ), $link, $number );
			if ( is_wp_error( $sent ) ) {
				Hub_Logger::add( 'trendyol', 'error', sprintf( __( 'Sipariş #%s fatura linki: %s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
				continue;
			}
			$order->update_meta_data( '_hub_ty_invoice', 'yes' );
			$order->save();
			$order->add_order_note( __( 'Fatura bağlantısı Trendyol paketine yazıldı.', 'hub-entegrasyon' ) );
		}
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
	 * @param int $product_id Product id.
	 * @return array|null
	 */
	protected static function stock_row( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || $product->is_type( 'variable' ) ) {
			return null;
		}
		$barcode = Hub_Market_Kit::sku( $product );
		if ( '' === $barcode ) {
			return null;
		}
		$row = array( 'barcode' => $barcode );
		if ( $product->managing_stock() ) {
			$qty = (int) $product->get_stock_quantity();
			$row['quantity'] = max( 0, min( 20000, $qty ) );
		} elseif ( ! $product->is_in_stock() ) {
			$row['quantity'] = 0;
		}
		$sale    = round( (float) $product->get_price(), 2 );
		$regular = round( (float) $product->get_regular_price(), 2 );
		if ( $sale > 0 ) {
			$row['salePrice'] = $sale;
			$row['listPrice'] = $regular >= $sale ? $regular : $sale;
		}
		return $row;
	}

	/**
	 * @param array $row Package.
	 * @return WC_Order|null
	 */
	protected static function find_order( $row ) {
		$id = self::package_id( $row );
		if ( ! $id ) {
			return null;
		}
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'status'     => Hub_Market_Kit::any_status(),
				'meta_key'   => '_hub_ty_package',
				'meta_value' => (string) $id,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * @param array $row Package.
	 * @return int
	 */
	protected static function package_id( $row ) {
		if ( ! empty( $row['shipmentPackageId'] ) ) {
			return (int) $row['shipmentPackageId'];
		}
		return ! empty( $row['id'] ) ? (int) $row['id'] : 0;
	}

	/**
	 * @param WC_Order $order Order.
	 * @param array    $row   Package.
	 */
	protected static function fill_addresses( $order, $row ) {
		$ship = isset( $row['shipmentAddress'] ) && is_array( $row['shipmentAddress'] ) ? $row['shipmentAddress'] : array();
		$bill = isset( $row['invoiceAddress'] ) && is_array( $row['invoiceAddress'] ) ? $row['invoiceAddress'] : $ship;
		$order->set_billing_first_name( isset( $bill['firstName'] ) ? $bill['firstName'] : ( $row['customerFirstName'] ?? '' ) );
		$order->set_billing_last_name( isset( $bill['lastName'] ) ? $bill['lastName'] : ( $row['customerLastName'] ?? '' ) );
		$order->set_billing_company( isset( $bill['company'] ) ? $bill['company'] : '' );
		$order->set_billing_address_1( isset( $bill['address1'] ) ? $bill['address1'] : '' );
		$order->set_billing_address_2( isset( $bill['address2'] ) ? $bill['address2'] : '' );
		$order->set_billing_city( isset( $bill['city'] ) ? $bill['city'] : '' );
		$order->set_billing_state( isset( $bill['district'] ) ? $bill['district'] : '' );
		$order->set_billing_postcode( isset( $bill['postalCode'] ) ? $bill['postalCode'] : '' );
		$order->set_billing_country( 'TR' );
		$order->set_billing_phone( isset( $bill['phone'] ) ? $bill['phone'] : ( $ship['phone'] ?? '' ) );
		$order->set_billing_email( Hub_Market_Kit::mail( isset( $row['customerEmail'] ) ? $row['customerEmail'] : '' ) );
		$order->set_shipping_first_name( isset( $ship['firstName'] ) ? $ship['firstName'] : $order->get_billing_first_name() );
		$order->set_shipping_last_name( isset( $ship['lastName'] ) ? $ship['lastName'] : $order->get_billing_last_name() );
		$order->set_shipping_address_1( isset( $ship['address1'] ) ? $ship['address1'] : '' );
		$order->set_shipping_address_2( isset( $ship['address2'] ) ? $ship['address2'] : '' );
		$order->set_shipping_city( isset( $ship['city'] ) ? $ship['city'] : '' );
		$order->set_shipping_state( isset( $ship['district'] ) ? $ship['district'] : '' );
		$order->set_shipping_postcode( isset( $ship['postalCode'] ) ? $ship['postalCode'] : '' );
		$order->set_shipping_country( 'TR' );
		$tax = '';
		if ( ! empty( $bill['taxNumber'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $bill['taxNumber'] );
		} elseif ( ! empty( $row['identityNumber'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $row['identityNumber'] );
		}
		if ( strlen( $tax ) >= 10 ) {
			$order->update_meta_data( 'vat_number', $tax );
		}
		if ( ! empty( $bill['taxOffice'] ) ) {
			$order->update_meta_data( 'tax_office', (string) $bill['taxOffice'] );
		}
	}

	/**
	 * Run a callback without marketplace customer mail.
	 *
	 * @param callable $callback Callback.
	 * @param array    $args     Arguments.
	 * @return mixed
	 */
	protected static function quiet( $callback, $args = array() ) {
		return Hub_Market_Kit::quiet( $callback, $args, 'trendyol' );
	}
}
