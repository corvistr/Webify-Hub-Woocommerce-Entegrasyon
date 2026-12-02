<?php
/**
 * Amazon Türkiye: stok kodu, sipariş, satıcı kargosu ve fatura PDF.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

class Hub_Amazon_Sync {

	const QUEUE = 'hub_az_stock_queue';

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
		if ( ! $product_id || ! Hub_Settings::is_enabled( 'amazon' ) ) {
			return;
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( $product && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				self::enqueue( $child_id );
			}
			return;
		}
		$settings = Hub_Settings::get( 'amazon' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) ) {
			$queue = array();
		}
		$queue[ (string) $product_id ] = time();
		update_option( self::QUEUE, $queue, false );
		if ( ! wp_next_scheduled( 'hub_amazon_flush' ) ) {
			wp_schedule_single_event( time() + 90, 'hub_amazon_flush' );
		}
	}

	/**
	 * Push queued seller SKUs.
	 */
	public static function flush_stock() {
		if ( ! function_exists( 'wc_get_product' ) || ! Hub_Settings::is_enabled( 'amazon' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'amazon' );
		if ( 'yes' !== ( $settings['sync_stock'] ?? 'yes' ) ) {
			return;
		}
		$queue = get_option( self::QUEUE, array() );
		if ( ! is_array( $queue ) || ! $queue ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-amazon.php';
		$keep = array();
		$n    = 0;
		// Failed rows go to the end, so they cannot block the rest.
		$tried  = 0;
		$failed = array();
		foreach ( $queue as $product_id => $stamp ) {
			if ( $tried >= 20 ) {
				$keep[ $product_id ] = $stamp;
				continue;
			}
			$row = self::stock_row( absint( $product_id ) );
			if ( ! $row ) {
				continue;
			}
			$hash = md5( wp_json_encode( $row ) );
			if ( $hash === (string) get_post_meta( absint( $product_id ), '_hub_az_push', true ) ) {
				continue;
			}
			$tried++;
			$result = Hub_API_Amazon::push_offer( $settings, $row['sku'], $row['qty'], $row['price'] );
			if ( is_wp_error( $result ) ) {
				Hub_Logger::add( 'amazon', 'error', $result->get_error_message() );
				$failed[ $product_id ] = $stamp;
				continue;
			}
			update_post_meta( absint( $product_id ), '_hub_az_push', $hash );
			$n++;
		}
		Hub_Market_Kit::save_queue( self::QUEUE, $queue, $keep + $failed );
		if ( $n ) {
			Hub_Logger::add( 'amazon', 'success', sprintf( __( '%d stok kodunun stok ve fiyatı gönderildi.', 'hub-entegrasyon' ), $n ) );
		}
	}

	/**
	 * Pull orders, confirm merchant shipments, upload invoice PDFs.
	 */
	public static function cron() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'amazon' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'amazon' );
		require_once HUB_PATH . 'includes/api/class-hub-api-amazon.php';
		if ( 'yes' === ( $settings['sync_orders'] ?? 'yes' ) ) {
			self::pull_orders( $settings );
		}
		self::push_shipments( $settings );
		if ( 'yes' === ( $settings['sync_invoice'] ?? 'yes' ) ) {
			self::push_invoices( $settings );
		}
		self::flush_stock();
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function pull_orders( $settings ) {
		$after  = gmdate( 'Y-m-d\TH:i:s\Z', time() - 3 * DAY_IN_SECONDS );
		$token  = (string) get_option( 'hub_az_next', '' );
		$result = Hub_API_Amazon::orders( $settings, $after, $token );
		if ( is_wp_error( $result ) ) {
			// An expired page token would block every later run.
			delete_option( 'hub_az_next' );
			Hub_Logger::add( 'amazon', 'error', $result->get_error_message() );
			return;
		}
		update_option( 'hub_az_next', $result['next'], false );
		foreach ( $result['orders'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = self::order_id( $row );
			if ( '' === $id ) {
				continue;
			}
			$status = self::status( $row );
			if ( 0 === strpos( $status, 'PENDING' ) ) {
				continue; // Payment is not confirmed; address and prices are still empty.
			}
			if ( in_array( $status, array( 'CANCELED', 'CANCELLED' ), true ) ) {
				$order = self::find_order( $id );
				if ( $order && ! $order->has_status( array( 'cancelled', 'refunded' ) ) ) {
					self::quiet( array( $order, 'update_status' ), array( 'cancelled', __( 'Amazon siparişi iptal edildi.', 'hub-entegrasyon' ) ) );
				}
				continue;
			}
			if ( self::find_order( $id ) ) {
				continue;
			}
			if ( empty( $row['orderItems'] ) && empty( $row['OrderItems'] ) ) {
				$full = Hub_API_Amazon::order( $settings, $id );
				if ( ! is_wp_error( $full ) && is_array( $full ) ) {
					$row = array_merge( $row, $full );
				}
			}
			self::quiet( array( __CLASS__, 'import_now' ), array( $settings, $row ) );
		}
	}

	/**
	 * @param array $settings Settings.
	 * @param array $row      Order.
	 */
	public static function import_now( $settings, $row ) {
		$id = self::order_id( $row );
		if ( '' === $id || self::find_order( $id ) ) {
			return;
		}
		$items = self::items( $row );
		if ( ! $items ) {
			Hub_Logger::add( 'amazon', 'error', sprintf( __( 'Amazon siparişi %s kalemsiz geldi, sonraki kontrolde tekrar denenecek.', 'hub-entegrasyon' ), $id ) );
			return;
		}
		$order = wc_create_order( array( 'created_via' => 'hub-amazon' ) );
		if ( ! $order instanceof WC_Order ) {
			Hub_Logger::add( 'amazon', 'error', __( 'WooCommerce siparişi açılamadı.', 'hub-entegrasyon' ) );
			return;
		}
		$fba   = self::is_fba( $row );
		$sum   = 0.0;
		$lines = array();
		foreach ( $items as $line ) {
			$qty = max( 1, (int) $line['qty'] );
			$inc = round( (float) $line['total'], 2 );
			$sum += $inc;
			$item = new WC_Order_Item_Product();
			$pid  = $line['sku'] ? wc_get_product_id_by_sku( $line['sku'] ) : 0;
			if ( $pid ) {
				$item->set_product_id( $pid );
				$product = wc_get_product( $pid );
				if ( $product && $product->is_type( 'variation' ) ) {
					$item->set_variation_id( $pid );
					$item->set_product_id( $product->get_parent_id() );
				}
			} elseif ( $line['sku'] ) {
				Hub_Logger::add( 'amazon', 'error', sprintf( __( 'Stok kodu eşleşmedi: %s', 'hub-entegrasyon' ), $line['sku'] ) );
			}
			$item->set_name( $line['name'] ? $line['name'] : $line['sku'] );
			$item->set_quantity( $qty );
			$item->set_subtotal( $inc );
			$item->set_total( $inc );
			$order->add_item( $item );
			if ( $line['id'] ) {
				$lines[] = array(
					'id'  => $line['id'],
					'qty' => $qty,
				);
			}
		}
		self::fill_address( $order, $row );
		$tax = Hub_API_Amazon::buyer_tax( $settings, $id );
		if ( ! empty( $tax['tax'] ) ) {
			$order->update_meta_data( 'vat_number', $tax['tax'] );
		}
		if ( ! empty( $tax['company'] ) && '' === $order->get_billing_company() ) {
			$order->set_billing_company( $tax['company'] );
		}
		if ( ! empty( $tax['email'] ) && '' === $order->get_billing_email() ) {
			$order->set_billing_email( Hub_Market_Kit::mail( $tax['email'] ) );
		}
		$order->set_currency( 'TRY' );
		$order->set_payment_method_title( 'Amazon' );
		$order->set_total( $sum > 0 ? $sum : self::money( $row ) );
		$order->set_date_paid( time() );
		$order->update_meta_data( '_hub_az_order', $id );
		$order->update_meta_data( '_hub_az_channel', $fba ? 'FBA' : 'MFN' );
		$order->update_meta_data( '_hub_az_items', wp_json_encode( $lines ) );
		$shipped = in_array( self::status( $row ), array( 'SHIPPED', 'DELIVERED' ), true );
		$order->set_status( $shipped || $fba ? 'completed' : 'processing' );
		if ( $fba ) {
			// Sold from Amazon's warehouse, not from this shop's shelf.
			add_filter( 'woocommerce_can_reduce_order_stock', '__return_false', 99 );
		}
		try {
			$order->save();
		} finally {
			remove_filter( 'woocommerce_can_reduce_order_stock', '__return_false', 99 );
		}
		if ( ! $fba ) {
			wc_reduce_stock_levels( $order->get_id() );
		}
		$order->add_order_note( sprintf( __( 'Amazon siparişi %s.', 'hub-entegrasyon' ), $id ) );
		Hub_Logger::add( 'amazon', 'success', sprintf( __( 'Sipariş #%1$s Amazon %2$s', 'hub-entegrasyon' ), $order->get_id(), $id ) );
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function push_shipments( $settings ) {
		$orders = wc_get_orders(
			array(
				'limit'      => 15,
				'status'     => array( 'processing', 'completed' ),
				'meta_key'   => '_hub_az_channel',
				'meta_value' => 'MFN',
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( '_hub_az_shipped' ) ) {
				continue;
			}
			$tracking = (string) $order->get_meta( '_hub_tracking' );
			if ( '' === $tracking ) {
				continue;
			}
			$items = json_decode( (string) $order->get_meta( '_hub_az_items' ), true );
			$sent  = Hub_API_Amazon::confirm_shipment(
				$settings,
				(string) $order->get_meta( '_hub_az_order' ),
				is_array( $items ) ? $items : array(),
				(string) $order->get_meta( '_hub_carrier' ),
				$tracking
			);
			if ( is_wp_error( $sent ) ) {
				Hub_Logger::add( 'amazon', 'error', sprintf( __( 'Sipariş #%s kargo: %s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
				continue;
			}
			$order->update_meta_data( '_hub_az_shipped', 'yes' );
			$order->save();
			$order->add_order_note( __( 'Takip numarası Amazon’a yazıldı.', 'hub-entegrasyon' ) );
		}
	}

	/**
	 * @param array $settings Settings.
	 */
	protected static function push_invoices( $settings ) {
		$orders = wc_get_orders(
			array(
				'limit'        => 10,
				'status'       => array( 'processing', 'completed' ),
				'meta_key'     => '_hub_az_order',
				'meta_compare' => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			if ( $order->get_meta( '_hub_az_invoice' ) ) {
				continue;
			}
			$file = self::invoice_pdf( $order );
			if ( '' === $file ) {
				continue;
			}
			$bytes = file_get_contents( $file );
			if ( ! is_string( $bytes ) || 0 !== strpos( $bytes, '%PDF' ) ) {
				continue;
			}
			$number = self::invoice_number( $order );
			if ( '' === $number ) {
				$number = 'AZ' . $order->get_id();
			}
			$sent = Hub_API_Amazon::upload_invoice(
				$settings,
				(string) $order->get_meta( '_hub_az_order' ),
				$number,
				number_format( (float) $order->get_total(), 2, '.', '' ),
				number_format( (float) $order->get_total_tax(), 2, '.', '' ),
				$bytes
			);
			if ( is_wp_error( $sent ) ) {
				Hub_Logger::add( 'amazon', 'error', sprintf( __( 'Sipariş #%s fatura: %s', 'hub-entegrasyon' ), $order->get_id(), $sent->get_error_message() ) );
				continue;
			}
			$order->update_meta_data( '_hub_az_invoice', 'yes' );
			$order->save();
			$order->add_order_note( __( 'Fatura PDF Amazon’a yüklendi.', 'hub-entegrasyon' ) );
		}
	}

	/**
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function invoice_pdf( $order ) {
		foreach ( array( '_hub_kb_pdf', '_hub_uy_pdf', '_hub_parasut_pdf' ) as $key ) {
			$path = Hub_Invoice_Row::pdf_path( (string) $order->get_meta( $key ) );
			if ( '' !== $path ) {
				return $path;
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
			$no = (string) $order->get_meta( $key );
			if ( '' !== $no ) {
				return $no;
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
		$sku = Hub_Market_Kit::sku( $product );
		if ( '' === $sku ) {
			return null;
		}
		$qty = 0;
		if ( $product->managing_stock() ) {
			$qty = max( 0, (int) $product->get_stock_quantity() );
		} elseif ( $product->is_in_stock() ) {
			$qty = 20;
		}
		$price = round( (float) $product->get_price(), 2 );
		if ( $price <= 0 ) {
			return null;
		}
		return array(
			'sku'   => $sku,
			'qty'   => $qty,
			'price' => $price,
		);
	}

	/**
	 * @param array $row Order.
	 * @return string
	 */
	protected static function order_id( $row ) {
		if ( ! empty( $row['orderId'] ) ) {
			return (string) $row['orderId'];
		}
		return ! empty( $row['AmazonOrderId'] ) ? (string) $row['AmazonOrderId'] : '';
	}

	/**
	 * @param array $row Order.
	 * @return string
	 */
	protected static function status( $row ) {
		foreach ( array( 'orderStatus', 'OrderStatus' ) as $key ) {
			if ( ! empty( $row[ $key ] ) ) {
				return strtoupper( (string) $row[ $key ] );
			}
		}
		if ( isset( $row['fulfillment']['status'] ) ) {
			return strtoupper( (string) $row['fulfillment']['status'] );
		}
		return '';
	}

	/**
	 * @param array $row Order.
	 * @return bool
	 */
	protected static function is_fba( $row ) {
		$channel = '';
		if ( isset( $row['fulfillment']['channel'] ) ) {
			$channel = (string) $row['fulfillment']['channel'];
		} elseif ( isset( $row['FulfillmentChannel'] ) ) {
			$channel = (string) $row['FulfillmentChannel'];
		} elseif ( isset( $row['fulfillmentChannel'] ) ) {
			$channel = (string) $row['fulfillmentChannel'];
		}
		$channel = strtoupper( $channel );
		return false !== strpos( $channel, 'AFN' ) || false !== strpos( $channel, 'AMAZON' );
	}

	/**
	 * @param array $row Order.
	 * @return float
	 */
	protected static function money( $row ) {
		if ( isset( $row['orderTotal']['amount'] ) ) {
			return (float) $row['orderTotal']['amount'];
		}
		if ( isset( $row['OrderTotal']['Amount'] ) ) {
			return (float) $row['OrderTotal']['Amount'];
		}
		return 0.0;
	}

	/**
	 * @param array $row Order.
	 * @return array
	 */
	protected static function items( $row ) {
		$raw = array();
		if ( isset( $row['orderItems'] ) && is_array( $row['orderItems'] ) ) {
			$raw = $row['orderItems'];
		} elseif ( isset( $row['OrderItems'] ) && is_array( $row['OrderItems'] ) ) {
			$raw = $row['OrderItems'];
		} elseif ( isset( $row['items'] ) && is_array( $row['items'] ) ) {
			$raw = $row['items'];
		}
		$out = array();
		foreach ( $raw as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$qty   = isset( $line['quantityOrdered'] ) ? (int) $line['quantityOrdered'] : ( isset( $line['QuantityOrdered'] ) ? (int) $line['QuantityOrdered'] : 1 );
			$total = 0.0;
			if ( isset( $line['itemPrice']['amount'] ) ) {
				$total = (float) $line['itemPrice']['amount'];
			} elseif ( isset( $line['ItemPrice']['Amount'] ) ) {
				$total = (float) $line['ItemPrice']['Amount'];
			}
			$out[] = array(
				'id'    => isset( $line['orderItemId'] ) ? (string) $line['orderItemId'] : ( isset( $line['OrderItemId'] ) ? (string) $line['OrderItemId'] : '' ),
				'sku'   => isset( $line['sellerSku'] ) ? (string) $line['sellerSku'] : ( isset( $line['SellerSKU'] ) ? (string) $line['SellerSKU'] : '' ),
				'name'  => isset( $line['title'] ) ? (string) $line['title'] : ( isset( $line['Title'] ) ? (string) $line['Title'] : '' ),
				'qty'   => $qty,
				'total' => $total,
			);
		}
		return $out;
	}

	/**
	 * @param WC_Order $order Order.
	 * @param array    $row   Amazon order.
	 */
	protected static function fill_address( $order, $row ) {
		$buyer = isset( $row['buyer'] ) && is_array( $row['buyer'] ) ? $row['buyer'] : array();
		$ship  = array();
		if ( isset( $row['recipient']['deliveryAddress'] ) && is_array( $row['recipient']['deliveryAddress'] ) ) {
			$ship = $row['recipient']['deliveryAddress'];
		} elseif ( isset( $row['ShippingAddress'] ) && is_array( $row['ShippingAddress'] ) ) {
			$ship = $row['ShippingAddress'];
		}
		$name = isset( $buyer['buyerName'] ) ? (string) $buyer['buyerName'] : ( isset( $ship['name'] ) ? (string) $ship['name'] : ( isset( $ship['Name'] ) ? (string) $ship['Name'] : '' ) );
		$parts = preg_split( '/\s+/', trim( $name ), 2 );
		$order->set_billing_first_name( isset( $parts[0] ) ? $parts[0] : '' );
		$order->set_billing_last_name( isset( $parts[1] ) ? $parts[1] : '' );
		$order->set_billing_address_1( isset( $ship['addressLine1'] ) ? (string) $ship['addressLine1'] : ( isset( $ship['AddressLine1'] ) ? (string) $ship['AddressLine1'] : '' ) );
		$order->set_billing_address_2( isset( $ship['addressLine2'] ) ? (string) $ship['addressLine2'] : ( isset( $ship['AddressLine2'] ) ? (string) $ship['AddressLine2'] : '' ) );
		$order->set_billing_city( isset( $ship['city'] ) ? (string) $ship['city'] : ( isset( $ship['City'] ) ? (string) $ship['City'] : '' ) );
		$order->set_billing_state( isset( $ship['stateOrRegion'] ) ? (string) $ship['stateOrRegion'] : ( isset( $ship['StateOrRegion'] ) ? (string) $ship['StateOrRegion'] : '' ) );
		$order->set_billing_postcode( isset( $ship['postalCode'] ) ? (string) $ship['postalCode'] : ( isset( $ship['PostalCode'] ) ? (string) $ship['PostalCode'] : '' ) );
		$order->set_billing_country( 'TR' );
		$order->set_billing_phone( isset( $ship['phone'] ) ? (string) $ship['phone'] : ( isset( $ship['Phone'] ) ? (string) $ship['Phone'] : '' ) );
		$order->set_billing_email( Hub_Market_Kit::mail( isset( $buyer['buyerEmail'] ) ? (string) $buyer['buyerEmail'] : '' ) );
		$order->set_shipping_first_name( $order->get_billing_first_name() );
		$order->set_shipping_last_name( $order->get_billing_last_name() );
		$order->set_shipping_address_1( $order->get_billing_address_1() );
		$order->set_shipping_address_2( $order->get_billing_address_2() );
		$order->set_shipping_city( $order->get_billing_city() );
		$order->set_shipping_state( $order->get_billing_state() );
		$order->set_shipping_postcode( $order->get_billing_postcode() );
		$order->set_shipping_country( 'TR' );
	}

	/**
	 * @param string $id Amazon order id.
	 * @return WC_Order|null
	 */
	protected static function find_order( $id ) {
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'status'     => Hub_Market_Kit::any_status(),
				'meta_key'   => '_hub_az_order',
				'meta_value' => $id,
			)
		);
		return $found ? $found[0] : null;
	}

	/**
	 * @param callable $callback Callback.
	 * @param array    $args     Arguments.
	 * @return mixed
	 */
	protected static function quiet( $callback, $args = array() ) {
		return Hub_Market_Kit::quiet( $callback, $args, 'amazon' );
	}
}
