<?php
/**
 * idefix: barcode stock, seller shipments and invoice link.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

class Hub_Idefix_Sync {

	const QUEUE = 'hub_idf_stock_queue';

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
		if ( ! $product_id || ! Hub_Settings::is_enabled( 'idefix' ) ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( $product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				self::enqueue( $child_id );
			}
			return;
		}
		$settings = Hub_Settings::get( 'idefix' );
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
		if ( ! wp_next_scheduled( 'hub_idefix_flush' ) ) {
			wp_schedule_single_event( time() + 90, 'hub_idefix_flush' );
		}
	}

	/**
	 * Push queued barcodes.
	 */
	public static function flush_stock() {
		if ( ! function_exists( 'wc_get_product' ) || ! Hub_Settings::is_enabled( 'idefix' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'idefix' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-idefix.php';
		$items = array();
		$keep  = array();
		$sent  = array();
		$days  = isset( $settings['dispatch_time'] ) ? max( 1, (int) $settings['dispatch_time'] ) : 2;
		foreach ( $queue as $product_id => $stamp ) {
			$row = self::stock_row( absint( $product_id ), $days );
			if ( ! $row ) {
				continue;
			}
			$hash = md5( wp_json_encode( $row ) );
			if ( $hash === (string) get_post_meta( absint( $product_id ), '_hub_idf_push', true ) ) {
				continue;
			}
			if ( count( $items ) >= 100 ) {
				$keep[ $product_id ] = $stamp;
				continue;
			}
			$items[] = $row;
			$sent[]  = array( 'id' => absint( $product_id ), 'hash' => $hash );
		}
		if ( $items ) {
			$result = Hub_API_Idefix::push_stock( $settings, $items );
			if ( is_wp_error( $result ) ) {
				Hub_Logger::add( 'idefix', 'error', $result->get_error_message() );
				return;
			}
			foreach ( $sent as $item ) {
				update_post_meta( $item['id'], '_hub_idf_push', $item['hash'] );
			}
			Hub_Logger::add( 'idefix', 'success', sprintf( __( '%d barkodun stok ve fiyatı gönderildi.', 'hub-entegrasyon' ), count( $sent ) ) );
		}
		Hub_Market_Kit::save_queue( self::QUEUE, $queue, $keep );
	}

	/**
	 * Pull shipments and send invoice links.
	 */
	public static function cron() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'idefix' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'idefix' );
		require_once HUB_PATH . 'includes/api/class-hub-api-idefix.php';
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
		foreach ( array( 'shipment_ready', 'shipment_picking', 'shipment_invoiced', 'shipment_in_cargo' ) as $state ) {
			$rows = Hub_API_Idefix::shipments( $settings, $state );
			if ( is_wp_error( $rows ) ) {
				Hub_Logger::add( 'idefix', 'error', $rows->get_error_message() );
				continue;
			}
			foreach ( $rows as $row ) {
				self::quiet( array( __CLASS__, 'import_now' ), array( $settings, $row, $state ) );
			}
		}
		foreach ( array( 'shipment_cancelled', 'shipment_unsupplied' ) as $state ) {
			$rows = Hub_API_Idefix::shipments( $settings, $state );
			if ( is_wp_error( $rows ) ) {
				continue;
			}
			foreach ( $rows as $row ) {
				$order = self::find_order( $row );
				if ( $order && ! $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'cancelled', __( 'idefix sevkiyatı iptal edildi.', 'hub-entegrasyon' ) ) );
				}
			}
		}
		$rows = Hub_API_Idefix::shipments( $settings, 'shipment_delivered' );
		if ( ! is_wp_error( $rows ) ) {
			foreach ( $rows as $row ) {
				$order = self::find_order( $row );
				if ( $order && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'completed', __( 'idefix sevkiyatı teslim edildi.', 'hub-entegrasyon' ) ) );
				}
			}
		}
	}

	/**
	 * @param array  $settings Settings.
	 * @param array  $row      Shipment.
	 * @param string $state    State.
	 */
	public static function import_now( $settings, $row, $state ) {
		if ( self::find_order( $row ) ) {
			return;
		}
		$shipment = isset( $row['id'] ) ? (string) $row['id'] : '';
		$order_no = isset( $row['orderNumber'] ) ? (string) $row['orderNumber'] : '';
		if ( '' === $shipment || '' === $order_no ) {
			return;
		}
		$order = wc_create_order( array( 'created_via' => 'hub-idefix' ) );
		if ( ! $order instanceof WC_Order ) {
			Hub_Logger::add( 'idefix', 'error', __( 'WooCommerce siparişi açılamadı.', 'hub-entegrasyon' ) );
			return;
		}
		self::fill_address( $order, $row );
		$sum = 0.0;
		foreach ( isset( $row['items'] ) && is_array( $row['items'] ) ? $row['items'] : array() as $line ) {
			$qty = 1;
			foreach ( array( 'quantity', 'itemQuantity', 'count' ) as $key ) {
				if ( isset( $line[ $key ] ) ) {
					$qty = (int) $line[ $key ];
					break;
				}
			}
			$qty = $qty < 1 ? 1 : $qty;
			$inc = isset( $line['vendorAmount'] ) ? (float) $line['vendorAmount'] : ( isset( $line['discountedTotalPrice'] ) ? (float) $line['discountedTotalPrice'] : 0 );
			$rate = isset( $line['vatRate'] ) ? (float) $line['vatRate'] : 0;
			$ex   = $rate > 0 ? round( $inc / ( 1 + ( $rate / 100 ) ), 2 ) : $inc;
			$tax  = round( $inc - $ex, 2 );
			$sum += $inc;
			$item = new WC_Order_Item_Product();
			$sku  = isset( $line['barcode'] ) ? (string) $line['barcode'] : '';
			if ( '' === $sku && isset( $line['merchantSku'] ) ) {
				$sku = (string) $line['merchantSku'];
			}
			$pid = $sku ? wc_get_product_id_by_sku( $sku ) : 0;
			if ( $pid ) {
				$item->set_product_id( $pid );
				$product = wc_get_product( $pid );
				if ( $product && $product->is_type( 'variation' ) ) {
					$item->set_variation_id( $pid );
					$item->set_product_id( $product->get_parent_id() );
				}
			} elseif ( '' !== $sku ) {
				Hub_Logger::add( 'idefix', 'error', sprintf( __( 'Barkod eşleşmedi: %s', 'hub-entegrasyon' ), $sku ) );
			}
			$item->set_name( isset( $line['productName'] ) ? (string) $line['productName'] : $sku );
			$item->set_quantity( $qty );
			$item->set_subtotal( $ex );
			$item->set_total( $ex );
			$item->set_subtotal_tax( $tax );
			$item->set_total_tax( $tax );
			$order->add_item( $item );
		}
		if ( ! $order->get_item_count() ) {
			$order->delete( true );
			return;
		}
		$order->set_currency( 'TRY' );
		$order->set_payment_method_title( 'idefix' );
		$order->set_total( $sum );
		$order->set_date_paid( time() );
		$order->update_meta_data( '_hub_idf_shipment', $shipment );
		$order->update_meta_data( '_hub_idf_order', $order_no );
		$order->update_meta_data( '_hub_idf_status', $state );
		if ( ! empty( $row['cargoTrackingNumber'] ) ) {
			$order->update_meta_data( '_hub_idf_cargo', (string) $row['cargoTrackingNumber'] );
		}
		$order->set_status( 'shipment_delivered' === $state ? 'completed' : 'processing' );
		$order->save();
		wc_reduce_stock_levels( $order->get_id() );
		$order->add_order_note( sprintf( __( 'idefix siparişi %1$s, sevkiyat %2$s.', 'hub-entegrasyon' ), $order_no, $shipment ) );
		if ( 'shipment_ready' === $state ) {
			$pick = Hub_API_Idefix::update_status( $settings, $shipment, 'picking' );
			if ( is_wp_error( $pick ) ) {
				Hub_Logger::add( 'idefix', 'error', sprintf( __( 'Sevkiyat %1$s hazırlanıyor bildirimi: %2$s', 'hub-entegrasyon' ), $shipment, $pick->get_error_message() ) );
			}
		}
		Hub_Logger::add( 'idefix', 'success', sprintf( __( 'Sipariş #%1$s idefix %2$s', 'hub-entegrasyon' ), $order->get_id(), $order_no ) );
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function push_invoices( $settings ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 15,
				'status'       => array( 'processing', 'completed' ),
				'meta_key'     => '_hub_idf_shipment',
				'meta_compare' => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( '_hub_idf_invoice' ) ) {
				continue;
			}
			$link = self::invoice_link( $order );
			if ( '' === $link ) {
				continue;
			}
			$shipment = (string) $order->get_meta( '_hub_idf_shipment' );
			$sent     = Hub_API_Idefix::send_invoice_link( $settings, $shipment, $link );
			if ( is_wp_error( $sent ) ) {
				Hub_Logger::add( 'idefix', 'error', sprintf( __( 'Sipariş #%s fatura linki: %s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
				continue;
			}
			$number = self::invoice_number( $order );
			if ( '' !== $number ) {
				$marked = Hub_API_Idefix::update_status( $settings, $shipment, 'invoiced', $number );
				if ( is_wp_error( $marked ) ) {
					Hub_Logger::add( 'idefix', 'error', sprintf( __( 'Sipariş #%s faturalandı bildirimi: %s', 'hub-entegrasyon' ), $order->get_id(), $marked->get_error_message() ) );
				}
			}
			$order->update_meta_data( '_hub_idf_invoice', 'yes' );
			$order->save();
			$order->add_order_note( __( 'Fatura bağlantısı idefix sevkiyatına yazıldı.', 'hub-entegrasyon' ) );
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
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function invoice_number( $order ) {
		foreach ( array( '_hub_kb_no', '_hub_uy_no', '_hub_parasut_no', '_hub_bf_no', '_hub_dia_no', '_hub_invoice_no', '_hub_tyf_no' ) as $key ) {
			$number = trim( (string) $order->get_meta( $key ) );
			if ( '' !== $number ) {
				return $number;
			}
		}
		return '';
	}

	/**
	 * @param int $product_id Product id.
	 * @param int $days       Dispatch days.
	 * @return array|null
	 */
	protected static function stock_row( $product_id, $days ) {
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
		$qty     = 0;
		if ( $product->managing_stock() ) {
			$qty = max( 0, (int) $product->get_stock_quantity() );
		} elseif ( $product->is_in_stock() ) {
			$qty = 20;
		}
		return array(
			'barcode'          => $code,
			'price'            => $sale,
			'comparePrice'     => $regular > $sale ? $regular : 0,
			'inventoryQuantity' => $qty,
			'deliveryDuration' => $days,
			'deliveryType'     => 'regular',
		);
	}

	/**
	 * @param array $row Shipment.
	 * @return WC_Order|null
	 */
	protected static function find_order( $row ) {
		$id = isset( $row['id'] ) ? (string) $row['id'] : '';
		if ( '' === $id ) {
			return null;
		}
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'status'     => Hub_Market_Kit::any_status(),
				'meta_key'   => '_hub_idf_shipment',
				'meta_value' => $id,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * @param WC_Order $order Order.
	 * @param array    $row   Shipment.
	 */
	protected static function fill_address( $order, $row ) {
		$bill = isset( $row['invoiceAddress'] ) && is_array( $row['invoiceAddress'] ) ? $row['invoiceAddress'] : array();
		$ship = isset( $row['shippingAddress'] ) && is_array( $row['shippingAddress'] ) ? $row['shippingAddress'] : $bill;
		$order->set_billing_first_name( isset( $bill['firstName'] ) ? (string) $bill['firstName'] : '' );
		$order->set_billing_last_name( isset( $bill['lastName'] ) ? (string) $bill['lastName'] : '' );
		if ( ! empty( $bill['isCommercial'] ) && ! empty( $bill['company'] ) ) {
			$order->set_billing_company( (string) $bill['company'] );
		}
		$order->set_billing_address_1( isset( $bill['address1'] ) ? (string) $bill['address1'] : '' );
		$order->set_billing_city( isset( $bill['city'] ) ? (string) $bill['city'] : '' );
		$order->set_billing_state( isset( $bill['county'] ) ? (string) $bill['county'] : '' );
		$order->set_billing_postcode( isset( $bill['postalCode'] ) ? (string) $bill['postalCode'] : '' );
		$order->set_billing_country( 'TR' );
		$order->set_billing_phone( isset( $bill['phone'] ) ? (string) $bill['phone'] : '' );
		$order->set_billing_email( Hub_Market_Kit::mail( isset( $row['customerContactMail'] ) ? (string) $row['customerContactMail'] : '' ) );
		$order->set_shipping_first_name( isset( $ship['firstName'] ) ? (string) $ship['firstName'] : '' );
		$order->set_shipping_last_name( isset( $ship['lastName'] ) ? (string) $ship['lastName'] : '' );
		$order->set_shipping_address_1( isset( $ship['address1'] ) ? (string) $ship['address1'] : '' );
		$order->set_shipping_city( isset( $ship['city'] ) ? (string) $ship['city'] : '' );
		$order->set_shipping_state( isset( $ship['county'] ) ? (string) $ship['county'] : '' );
		$order->set_shipping_postcode( isset( $ship['postalCode'] ) ? (string) $ship['postalCode'] : '' );
		$order->set_shipping_country( 'TR' );
		$tax = '';
		if ( ! empty( $bill['taxNumber'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $bill['taxNumber'] );
		} elseif ( ! empty( $bill['identificationNumber'] ) ) {
			$tax = preg_replace( '/\D/', '', (string) $bill['identificationNumber'] );
		}
		if ( strlen( $tax ) >= 10 ) {
			$order->update_meta_data( 'vat_number', $tax );
		}
		if ( ! empty( $bill['taxOffice'] ) ) {
			$order->update_meta_data( 'tax_office', (string) $bill['taxOffice'] );
		}
	}

	/**
	 * @param callable $callback Callback.
	 * @param array    $args     Arguments.
	 * @return mixed
	 */
	protected static function quiet( $callback, $args = array() ) {
		return Hub_Market_Kit::quiet( $callback, $args, 'idefix' );
	}
}
