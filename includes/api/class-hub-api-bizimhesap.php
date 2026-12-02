<?php
/**
 * BizimHesap B2B invoice client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Bizimhesap
 */
class Hub_API_Bizimhesap {

	const URL_INVOICE  = 'https://bizimhesap.com/api/b2b/addinvoice';
	const URL_PRODUCTS = 'https://bizimhesap.com/api/b2b/products';

	/**
	 * Product list proves the key and token.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['firm_id'] ) || empty( $settings['api_key'] ) || empty( $settings['token'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Firma ID, API anahtarı ve token gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$res = self::request( $settings, 'GET', self::URL_PRODUCTS, null );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] >= 400 ) {
			return new WP_Error( 'hub_bizimhesap', self::message( $res['body'], __( 'BizimHesap kimliği kabul edilmedi.', 'hub-entegrasyon' ) ) );
		}
		return array( 'message' => __( 'BizimHesap bağlantısı hazır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Sales invoice from a WooCommerce order. The API returns a document URL.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'bizimhesap' );
		$lines    = self::lines( $order );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$when = $order->get_date_created() ? $order->get_date_created()->date( 'c' ) : gmdate( 'c' );
		$name = $order->get_billing_company() ? $order->get_billing_company() : $order->get_formatted_billing_full_name();
		$meta = $settings['vkn_meta'] ? $settings['vkn_meta'] : 'vat_number';
		$body = array(
			'firmId'      => $settings['firm_id'],
			'invoiceNo'   => 'WC' . $order->get_order_number(),
			'invoiceType' => '3',
			'note'        => sprintf( 'WooCommerce #%s', $order->get_order_number() ),
			'dates'       => array(
				'invoiceDate'  => $when,
				'dueDate'      => $when,
				'deliveryDate' => $when,
			),
			'customer'    => array(
				'customerId' => $order->get_customer_id() ? (string) $order->get_customer_id() : 'G' . $order->get_id(),
				'title'      => $name ? $name : 'Alici',
				'address'    => self::address( $order ),
				'taxOffice'  => (string) $order->get_meta( 'tax_office' ),
				'taxNo'      => (string) $order->get_meta( $meta ),
				'email'      => (string) $order->get_billing_email(),
				'phone'      => preg_replace( '/\D+/', '', (string) $order->get_billing_phone() ),
			),
			'details'     => $lines['details'],
			'amounts'     => array(
				'currency' => self::currency( $order->get_currency() ),
				'gross'    => self::money( $lines['gross'] ),
				'discount' => self::money( $lines['discount'] ),
				'net'      => self::money( $lines['net'] ),
				'tax'      => self::money( $lines['tax'] ),
				'total'    => self::money( $lines['total'] ),
			),
		);
		$res = self::request( $settings, 'POST', self::URL_INVOICE, $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$guid = (string) ( $res['body']['guid'] ?? '' );
		$url  = (string) ( $res['body']['url'] ?? '' );
		if ( $res['code'] >= 400 || ! empty( $res['body']['error'] ) || ! $guid ) {
			return new WP_Error( 'hub_bizimhesap', self::message( $res['body'], __( 'BizimHesap faturası oluşmadı.', 'hub-entegrasyon' ) ) );
		}
		$mailed = self::mail_link( $settings, $order, $url );
		return array(
			'guid'    => $guid,
			'url'     => $url,
			'mailed'  => $mailed,
			'message' => $mailed
				? __( 'BizimHesap faturası oluştu ve bağlantı müşteriye gönderildi.', 'hub-entegrasyon' )
				: __( 'BizimHesap faturası oluştu.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * Mail the document link. BizimHesap has no send method.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $url URL.
	 * @return bool
	 */
	protected static function mail_link( $settings, $order, $url ) {
		$email = $order->get_billing_email();
		if ( 'yes' !== ( $settings['email_customer'] ?? 'yes' ) || ! $email || ! $url ) {
			return false;
		}
		$sent = wp_mail(
			$email,
			sprintf( __( 'Faturanız #%s', 'hub-entegrasyon' ), $order->get_order_number() ),
			sprintf( __( "Fatura bağlantınız:\n%s", 'hub-entegrasyon' ), $url )
		);
		return (bool) $sent;
	}

	/**
	 * HTTP call with Key and Token headers.
	 *
	 * @param array      $settings Settings.
	 * @param string     $method Method.
	 * @param string     $url URL.
	 * @param array|null $body Body.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $url, $body ) {
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'Key'          => $settings['api_key'],
				'Token'        => $settings['token'],
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $res ),
			'body' => is_array( $json ) ? $json : array(),
		);
	}

	/**
	 * Line items plus shipping.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	protected static function lines( $order ) {
		$details  = array();
		$gross    = 0;
		$discount = 0;
		$net      = 0;
		$tax      = 0;
		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			$qty   = (float) $item->get_quantity();
			$line_gross = (float) $item->get_subtotal();
			$line_net   = (float) $item->get_total();
			$line_tax   = (float) $item->get_total_tax();
			$line_off   = max( 0, $line_gross - $line_net );
			$product    = $item->get_product();
			$rate       = $line_net > 0 ? round( ( $line_tax / $line_net ) * 100, 2 ) : 0;
			$details[]  = array(
				'productId'   => $product ? (string) $product->get_id() : 'K' . $item->get_id(),
				'productName' => $item->get_name(),
				'note'        => '',
				'barcode'     => $product ? (string) $product->get_sku() : '',
				'taxRate'     => self::money( $rate ),
				'quantity'    => $qty > 0 ? $qty : 1,
				'unitPrice'   => self::money( $qty > 0 ? $line_gross / $qty : $line_gross ),
				'grossPrice'  => self::money( $line_gross ),
				'discount'    => self::money( $line_off ),
				'net'         => self::money( $line_net ),
				'tax'         => self::money( $line_tax ),
				'total'       => self::money( $line_net + $line_tax ),
			);
			$gross    += $line_gross;
			$discount += $line_off;
			$net      += $line_net;
			$tax      += $line_tax;
		}
		$ship = (float) $order->get_shipping_total();
		$ship_tax = (float) $order->get_shipping_tax();
		if ( $ship > 0 || $ship_tax > 0 ) {
			$rate = $ship > 0 ? round( ( $ship_tax / $ship ) * 100, 2 ) : 0;
			$details[] = array(
				'productId'   => 'KARGO',
				'productName' => __( 'Kargo', 'hub-entegrasyon' ),
				'note'        => '',
				'barcode'     => '',
				'taxRate'     => self::money( $rate ),
				'quantity'    => 1,
				'unitPrice'   => self::money( $ship ),
				'grossPrice'  => self::money( $ship ),
				'discount'    => '0.00',
				'net'         => self::money( $ship ),
				'tax'         => self::money( $ship_tax ),
				'total'       => self::money( $ship + $ship_tax ),
			);
			$gross += $ship;
			$net   += $ship;
			$tax   += $ship_tax;
		}
		if ( ! $details ) {
			return new WP_Error( 'hub_bizimhesap', __( 'Fatura satırı yok.', 'hub-entegrasyon' ) );
		}
		return array(
			'details'  => $details,
			'gross'    => $gross,
			'discount' => $discount,
			'net'      => $net,
			'tax'      => $tax,
			'total'    => $net + $tax,
		);
	}

	/**
	 * Billing address on one line.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function address( $order ) {
		$parts = array_filter(
			array(
				$order->get_billing_address_1(),
				$order->get_billing_address_2(),
				Hub_Place::il( $order, 'billing' ),
				Hub_Place::ilce( $order, 'billing' ),
			)
		);
		$text = trim( implode( ' ', $parts ) );
		return $text ? $text : 'Adres';
	}

	/**
	 * BizimHesap currency code.
	 *
	 * @param string $code Woo currency.
	 * @return string
	 */
	protected static function currency( $code ) {
		$map = array(
			'TRY' => 'TL',
			'USD' => 'USD',
			'EUR' => 'EUR',
			'GBP' => 'GBP',
			'CHF' => 'CHF',
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : 'TL';
	}

	/**
	 * Two decimals, dot separator.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	protected static function money( $amount ) {
		return number_format( (float) $amount, 2, '.', '' );
	}

	/**
	 * Error text.
	 *
	 * @param array  $body Body.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	protected static function message( $body, $fallback ) {
		if ( ! empty( $body['error'] ) && is_string( $body['error'] ) ) {
			return $body['error'];
		}
		if ( ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
			return $body['message'];
		}
		return $fallback;
	}
}
