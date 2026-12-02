<?php
/**
 * Çiçeksepeti: stok kodu, stok/fiyat, sipariş ve fatura bağlantısı.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Ciceksepeti_Sync
 */
class Hub_Ciceksepeti_Sync {

	const QUEUE = 'hub_cs_stock_queue';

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
		if ( ! $product_id || ! Hub_Settings::is_enabled( 'ciceksepeti' ) ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( $product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				self::enqueue( $child_id );
			}
			return;
		}
		$settings = Hub_Settings::get( 'ciceksepeti' );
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
		if ( ! wp_next_scheduled( 'hub_ciceksepeti_flush' ) ) {
			wp_schedule_single_event( time() + 90, 'hub_ciceksepeti_flush' );
		}
	}

	/**
	 * Push queued SKUs. Stock and price go in two requests.
	 */
	public static function flush_stock() {
		if ( ! function_exists( 'wc_get_product' ) || ! Hub_Settings::is_enabled( 'ciceksepeti' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'ciceksepeti' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-ciceksepeti.php';
		$stock = array();
		$price = array();
		$keep  = array();
		$sent  = array();
		foreach ( $queue as $product_id => $stamp ) {
			$row = self::stock_row( absint( $product_id ) );
			if ( ! $row ) {
				continue;
			}
			$hash = md5( wp_json_encode( $row ) );
			if ( $hash === (string) get_post_meta( absint( $product_id ), '_hub_cs_push', true ) ) {
				continue;
			}
			if ( count( $sent ) >= 200 ) {
				$keep[ $product_id ] = $stamp;
				continue;
			}
			if ( isset( $row['stock'] ) ) {
				$stock[] = $row['stock'];
			}
			if ( isset( $row['price'] ) ) {
				$price[] = $row['price'];
			}
			$sent[] = array( 'id' => absint( $product_id ), 'hash' => $hash );
		}
		if ( $stock || $price ) {
			$result = Hub_API_Ciceksepeti::push_inventory( $settings, $stock, $price );
			if ( is_wp_error( $result ) ) {
				Hub_Logger::add( 'ciceksepeti', 'error', $result->get_error_message() );
				return;
			}
			foreach ( $sent as $item ) {
				update_post_meta( $item['id'], '_hub_cs_push', $item['hash'] );
			}
			Hub_Logger::add( 'ciceksepeti', 'success', sprintf( __( '%d stok kodunun stok ve fiyatı gönderildi.', 'hub-entegrasyon' ), count( $sent ) ) );
		}
		Hub_Market_Kit::save_queue( self::QUEUE, $queue, $keep );
	}

	/**
	 * Pull orders and send invoice links.
	 */
	public static function cron() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'ciceksepeti' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'ciceksepeti' );
		require_once HUB_PATH . 'includes/api/class-hub-api-ciceksepeti.php';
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
		foreach ( array( 1, 2 ) as $status_id ) {
			$rows = Hub_API_Ciceksepeti::orders( $settings, $status_id );
			if ( is_wp_error( $rows ) ) {
				Hub_Logger::add( 'ciceksepeti', 'error', $rows->get_error_message() );
				continue;
			}
			$groups = array();
			foreach ( $rows as $row ) {
				$number = isset( $row['orderId'] ) ? (string) $row['orderId'] : '';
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
		$delivered = Hub_API_Ciceksepeti::orders( $settings, 7 );
		if ( ! is_wp_error( $delivered ) ) {
			foreach ( $delivered as $row ) {
				$order = self::find_order( isset( $row['orderId'] ) ? (string) $row['orderId'] : '' );
				if ( $order && ! $order->has_status( array( 'completed', 'cancelled', 'refunded' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'completed', __( 'Çiçeksepeti teslim etti.', 'hub-entegrasyon' ) ) );
				}
			}
		}
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $number   Order id.
	 * @param array  $lines    Lines.
	 */
	protected static function import_order( $settings, $number, $lines ) {
		self::quiet( array( __CLASS__, 'import_order_now' ), array( $settings, $number, $lines ) );
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $number   Order id.
	 * @param array  $lines    Lines.
	 */
	public static function import_order_now( $settings, $number, $lines ) {
		if ( self::find_order( $number ) ) {
			return;
		}
		$order = wc_create_order( array( 'created_via' => 'hub-ciceksepeti' ) );
		if ( ! $order instanceof WC_Order ) {
			Hub_Logger::add( 'ciceksepeti', 'error', __( 'WooCommerce siparişi açılamadı.', 'hub-entegrasyon' ) );
			return;
		}
		self::fill_addresses( $order, $lines[0] );
		$sum  = 0.0;
		$ids  = array();
		foreach ( $lines as $line ) {
			$qty = isset( $line['quantity'] ) ? (int) $line['quantity'] : 1;
			if ( $qty < 1 ) {
				$qty = 1;
			}
			$inc = 0.0;
			foreach ( array( 'totalPrice', 'invoicePrice', 'itemPrice' ) as $key ) {
				if ( isset( $line[ $key ] ) && is_numeric( $line[ $key ] ) && (float) $line[ $key ] > 0 ) {
					$inc = (float) $line[ $key ];
					break;
				}
			}
			$inc  = round( $inc, 2 );
			$rate = isset( $line['tax'] ) && is_numeric( $line['tax'] ) && (float) $line['tax'] <= 100 ? (float) $line['tax'] : 0.0;
			$ex   = $rate > 0 ? round( $inc / ( 1 + ( $rate / 100 ) ), 2 ) : $inc;
			$tax  = round( $inc - $ex, 2 );
			$sum += $inc;
			$sku  = '';
			foreach ( array( 'code', 'stockCode', 'productCode' ) as $key ) {
				if ( ! empty( $line[ $key ] ) ) {
					$sku = (string) $line[ $key ];
					break;
				}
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
			} elseif ( '' !== $sku ) {
				Hub_Logger::add( 'ciceksepeti', 'error', sprintf( __( 'Stok kodu eşleşmedi: %s', 'hub-entegrasyon' ), $sku ) );
			}
			$name = '';
			if ( ! empty( $line['name'] ) ) {
				$name = (string) $line['name'];
			} elseif ( ! empty( $line['productName'] ) ) {
				$name = (string) $line['productName'];
			}
			$item->set_name( $name ? $name : $sku );
			$item->set_quantity( $qty );
			$item->set_subtotal( $ex );
			$item->set_total( $ex );
			$item->set_subtotal_tax( $tax );
			$item->set_total_tax( $tax );
			$order->add_item( $item );
			if ( ! empty( $line['orderItemId'] ) ) {
				$ids[] = (int) $line['orderItemId'];
			}
		}
		$order->set_currency( 'TRY' );
		$order->set_payment_method_title( 'Çiçeksepeti' );
		$order->set_total( $sum );
		$order->set_date_paid( time() );
		$order->update_meta_data( '_hub_cs_order', $number );
		$order->update_meta_data( '_hub_cs_items', wp_json_encode( $ids ) );
		$order->set_status( 'processing' );
		$order->save();
		wc_reduce_stock_levels( $order->get_id() );
		$order->add_order_note( sprintf( __( 'Çiçeksepeti siparişi %s.', 'hub-entegrasyon' ), $number ) );
		Hub_Logger::add( 'ciceksepeti', 'success', sprintf( __( 'Sipariş #%1$s Çiçeksepeti %2$s', 'hub-entegrasyon' ), $order->get_id(), $number ) );
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function push_invoices( $settings ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 15,
				'status'       => array( 'processing', 'completed' ),
				'meta_key'     => '_hub_cs_order',
				'meta_compare' => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( '_hub_cs_invoice' ) ) {
				continue;
			}
			$link = self::invoice_link( $order );
			$ids  = json_decode( (string) $order->get_meta( '_hub_cs_items' ), true );
			if ( '' === $link || ! is_array( $ids ) || ! $ids ) {
				continue;
			}
			$sent = Hub_API_Ciceksepeti::send_invoice( $settings, $ids, $link );
			if ( is_wp_error( $sent ) ) {
				Hub_Logger::add( 'ciceksepeti', 'error', sprintf( __( 'Sipariş #%s fatura: %s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
				continue;
			}
			$order->update_meta_data( '_hub_cs_invoice', 'yes' );
			$order->save();
			$order->add_order_note( __( 'Fatura bağlantısı Çiçeksepeti siparişine yazıldı.', 'hub-entegrasyon' ) );
		}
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
		$sku = Hub_Market_Kit::sku( $product );
		if ( '' === $sku ) {
			return null;
		}
		$row = array();
		if ( $product->managing_stock() ) {
			$row['stock'] = array(
				'stockCode'     => $sku,
				'stockQuantity' => max( 0, (int) $product->get_stock_quantity() ),
			);
		} elseif ( ! $product->is_in_stock() ) {
			$row['stock'] = array(
				'stockCode'     => $sku,
				'stockQuantity' => 0,
			);
		}
		$sale = round( (float) $product->get_price(), 2 );
		$list = round( (float) $product->get_regular_price(), 2 );
		if ( $sale > 0 ) {
			if ( $list < $sale ) {
				$list = $sale;
			}
			$row['price'] = array(
				'stockCode'  => $sku,
				'salesPrice' => $sale,
				'listPrice'  => $list,
			);
		}
		return $row ? $row : null;
	}

	/**
	 * @param string $number Order id.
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
				'meta_key'   => '_hub_cs_order',
				'meta_value' => $number,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * @param WC_Order $order Order.
	 * @param array    $line  First line.
	 */
	protected static function fill_addresses( $order, $line ) {
		$name  = isset( $line['receiverName'] ) ? (string) $line['receiverName'] : '';
		$parts = preg_split( '/\s+/', trim( $name ), 2 );
		$first = isset( $parts[0] ) ? $parts[0] : '';
		$last  = isset( $parts[1] ) ? $parts[1] : '';
		$city  = isset( $line['receiverCity'] ) ? (string) $line['receiverCity'] : '';
		$town  = '';
		if ( ! empty( $line['receiverDistrict'] ) ) {
			$town = (string) $line['receiverDistrict'];
		} elseif ( ! empty( $line['receiverRegion'] ) ) {
			$town = (string) $line['receiverRegion'];
		}
		$addr = isset( $line['receiverAddress'] ) ? (string) $line['receiverAddress'] : '';
		$order->set_billing_first_name( $first );
		$order->set_billing_last_name( $last );
		$order->set_billing_address_1( $addr );
		$order->set_billing_city( $city );
		$order->set_billing_state( $town );
		$order->set_billing_country( 'TR' );
		$order->set_billing_phone( isset( $line['receiverPhone'] ) ? (string) $line['receiverPhone'] : '' );
		$order->set_billing_email( Hub_Market_Kit::mail( isset( $line['invoiceEmail'] ) ? (string) $line['invoiceEmail'] : '' ) );
		$order->set_shipping_first_name( $first );
		$order->set_shipping_last_name( $last );
		$order->set_shipping_address_1( $addr );
		$order->set_shipping_city( $city );
		$order->set_shipping_state( $town );
		$order->set_shipping_country( 'TR' );
		$tax = '';
		foreach ( array( 'taxNumber', 'senderTaxNumber' ) as $key ) {
			if ( ! empty( $line[ $key ] ) ) {
				$tax = preg_replace( '/\D/', '', (string) $line[ $key ] );
				break;
			}
		}
		if ( strlen( $tax ) >= 10 ) {
			$order->update_meta_data( 'vat_number', $tax );
		}
	}

	/**
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function invoice_link( $order ) {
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
		return Hub_Market_Kit::quiet( $callback, $args, 'ciceksepeti' );
	}
}
