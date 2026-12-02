<?php
/**
 * DHL eCommerce Turkey (MNG) REST client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Dhl
 */
class Hub_API_Dhl {

	const HOST_TEST = 'https://testapi.mngkargo.com.tr';
	const HOST_LIVE = 'https://api.mngkargo.com.tr';

	/**
	 * Mint a token to verify credentials.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		foreach ( array( 'client_id', 'client_secret', 'customer_number', 'password' ) as $key ) {
			if ( empty( $settings[ $key ] ) ) {
				return new WP_Error( 'hub_cfg', __( 'Client ID, client secret, müşteri numarası ve şifre gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
			}
		}
		delete_transient( self::cache_key( $settings ) );
		$token = self::token( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		return array( 'message' => __( 'DHL eCommerce bağlantısı hazır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create order, then barcode label.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'dhl' );
		$ref       = self::reference( $order );
		$piece     = self::piece( $order, $ref );
		$recipient = self::recipient( $order );
		if ( '' === $recipient['mobilePhoneNumber'] ) {
			return new WP_Error( 'hub_dhl', __( 'Alıcı cep telefonu 10 haneli olmalı (başında 0 olmadan).', 'hub-entegrasyon' ) );
		}
		$payload  = array(
			'order'          => array(
				'referenceId'          => $ref,
				'barcode'              => $ref,
				'billOfLandingId'      => substr( (string) $order->get_order_number(), 0, 30 ),
				'isCOD'                => 0,
				'codAmount'            => 0,
				'shipmentServiceType'  => 1,
				'packagingType'        => 3,
				'content'              => 'WooCommerce',
				'smsPreference1'       => 0,
				'smsPreference2'       => 0,
				'smsPreference3'       => 0,
				'paymentType'          => (int) ( $settings['payment_type'] ?? 1 ),
				'deliveryType'         => 1,
				'description'          => 'WooCommerce',
				'marketPlaceShortCode' => '',
				'marketPlaceSaleCode'  => '',
			),
			'orderPieceList' => array( $piece ),
			'recipient'      => $recipient,
		);

		$created = self::request( $settings, 'POST', '/mngapi/api/standardcmdapi/createOrder', $payload );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		if ( $created['code'] >= 400 && ! self::already_exists( $created['body'] ) ) {
			return new WP_Error( 'hub_dhl', self::message( $created['body'] ) );
		}

		$barcode = self::request(
			$settings,
			'POST',
			'/mngapi/api/barcodecmdapi/createbarcode',
			array(
				'referenceId'                 => $ref,
				'billOfLandingId'             => substr( (string) $order->get_order_number(), 0, 30 ),
				'isCOD'                       => 0,
				'codAmount'                   => 0,
				'printReferenceBarcodeOnError'=> 1,
				'message'                     => '',
				'additionalContent1'          => '',
				'additionalContent2'          => '',
				'additionalContent3'          => '',
				'additionalContent4'          => '',
				'orderPieceList'              => array( $piece ),
				'packagingType'               => 3,
			)
		);
		if ( is_wp_error( $barcode ) ) {
			return $barcode;
		}
		if ( 20001 === self::error_code( $barcode['body'] ) || ( $barcode['code'] >= 400 && self::branch_missing( $barcode['body'] ) ) ) {
			sleep( 3 );
			$barcode = self::request(
				$settings,
				'POST',
				'/mngapi/api/barcodecmdapi/createbarcode',
				array(
					'referenceId'                 => $ref,
					'billOfLandingId'             => substr( (string) $order->get_order_number(), 0, 30 ),
					'isCOD'                       => 0,
					'codAmount'                   => 0,
					'printReferenceBarcodeOnError'=> 1,
					'orderPieceList'              => array( $piece ),
					'packagingType'               => 3,
				)
			);
			if ( is_wp_error( $barcode ) ) {
				return $barcode;
			}
		}
		if ( $barcode['code'] >= 400 ) {
			return new WP_Error( 'hub_dhl', self::message( $barcode['body'] ) );
		}

		$row      = self::first( $barcode['body'] );
		$shipment = (string) ( $row['shipmentId'] ?? $row['orderInvoiceId'] ?? $ref );
		$zpl      = '';
		$scan     = '';
		if ( ! empty( $row['barcodes'][0] ) && is_array( $row['barcodes'][0] ) ) {
			$zpl  = (string) ( $row['barcodes'][0]['value'] ?? '' );
			$scan = (string) ( $row['barcodes'][0]['barcode'] ?? '' );
		}

		return array(
			'tracking'  => $shipment ? $shipment : $ref,
			'reference' => $ref,
			'zpl'       => $zpl,
			'barcode'   => $scan,
		);
	}

	/**
	 * Headline status.
	 *
	 * @param array  $settings Settings.
	 * @param string $reference Reference or shipment id.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $reference ) {
		$digits = ctype_digit( $reference );
		$path   = $digits
			? '/mngapi/api/standardqueryapi/getshipmentstatusByShipmentId/' . rawurlencode( $reference )
			: '/mngapi/api/standardqueryapi/getshipmentstatus/' . rawurlencode( $reference );
		$res    = self::request( $settings, 'GET', $path );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] >= 400 ) {
			return new WP_Error( 'hub_dhl', self::message( $res['body'] ) );
		}
		$row  = self::first( $res['body'] );
		$code = (string) ( $row['shipmentStatusCode'] ?? $row['statusCode'] ?? '' );
		return array(
			'code'  => $code,
			'label' => self::status_label( $code ),
		);
	}

	/**
	 * Cancel barcode (if issued) then the order.
	 *
	 * @param array  $settings Settings.
	 * @param string $reference Reference.
	 * @param string $shipment_id Shipment id.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $reference, $shipment_id = '' ) {
		if ( $shipment_id ) {
			self::request(
				$settings,
				'PUT',
				'/mngapi/api/barcodecmdapi/cancelshipment',
				array(
					'referenceId' => $reference,
					'shipmentId'  => $shipment_id,
				)
			);
		}
		$res = self::request( $settings, 'PUT', '/mngapi/api/standardcmdapi/cancelorder/' . rawurlencode( $reference ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] >= 400 && ! self::already_exists( $res['body'] ) ) {
			return new WP_Error( 'hub_dhl', self::message( $res['body'] ) );
		}
		return true;
	}

	/**
	 * Status label.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function status_label( $code ) {
		$map = array(
			'1' => __( 'Gönderi hazırlandı', 'hub-entegrasyon' ),
			'2' => __( 'Transfer aşamasında', 'hub-entegrasyon' ),
			'3' => __( 'Teslimat birimine ulaştı', 'hub-entegrasyon' ),
			'4' => __( 'Alıcı adresine yönlendirildi', 'hub-entegrasyon' ),
			'5' => __( 'Teslim edildi', 'hub-entegrasyon' ),
			'6' => __( 'Teslim edilemedi', 'hub-entegrasyon' ),
			'7' => __( 'Geri geliyor', 'hub-entegrasyon' ),
			'8' => __( 'Destek gerekiyor', 'hub-entegrasyon' ),
		);
		return $map[ $code ] ?? $code;
	}

	/**
	 * JWT, cached 7 hours.
	 *
	 * @param array $settings Settings.
	 * @return string|WP_Error
	 */
	public static function token( $settings ) {
		$key = self::cache_key( $settings );
		$hit = get_transient( $key );
		if ( is_string( $hit ) && $hit ) {
			return $hit;
		}
		$res = self::request(
			$settings,
			'POST',
			'/mngapi/api/token',
			array(
				'customerNumber' => $settings['customer_number'],
				'password'       => $settings['password'],
				'identityType'   => 1,
			),
			false
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = self::first( $res['body'] );
		$jwt  = $body['jwt'] ?? ( $res['body']['jwt'] ?? '' );
		if ( $res['code'] >= 400 || ! $jwt ) {
			return new WP_Error( 'hub_dhl', self::message( $res['body'] ) );
		}
		set_transient( $key, $jwt, 7 * HOUR_IN_SECONDS );
		return $jwt;
	}

	/**
	 * HTTP call.
	 *
	 * @param array       $settings Settings.
	 * @param string      $method Method.
	 * @param string      $path Path.
	 * @param array|null  $body Body.
	 * @param bool        $auth Send bearer.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $path, $body = null, $auth = true ) {
		$headers = array(
			'X-IBM-Client-Id'     => $settings['client_id'],
			'X-IBM-Client-Secret' => $settings['client_secret'],
			'Accept'              => 'application/json',
		);
		if ( $auth ) {
			$jwt = self::token( $settings );
			if ( is_wp_error( $jwt ) ) {
				return $jwt;
			}
			$headers['Authorization'] = 'Bearer ' . $jwt;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => $headers,
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::base( $settings ) . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$raw  = wp_remote_retrieve_body( $response );
		$json = json_decode( $raw, true );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => is_array( $json ) ? $json : array( 'message' => $raw ),
		);
	}

	/**
	 * Recipient block. City/district codes 0 so names are used.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	protected static function recipient( $order ) {
		$city     = Hub_Place::il( $order, 'shipping' ) ? Hub_Place::il( $order, 'shipping' ) : Hub_Place::il( $order, 'billing' );
		$district = Hub_Place::ilce( $order, 'shipping' );
		if ( ! $district || preg_match( '/^TR/i', $district ) ) {
			$district = $city;
		}
		$address = trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() );
		if ( ! $address ) {
			$address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		}
		$name = $order->get_formatted_shipping_full_name();
		if ( ! $name ) {
			$name = $order->get_formatted_billing_full_name();
		}
		$email = $order->get_billing_email() ? $order->get_billing_email() : get_option( 'admin_email' );
		return array(
			'refCustomerId'        => '',
			'cityCode'             => 0,
			'cityName'             => $city ? $city : 'Istanbul',
			'districtCode'         => 0,
			'districtName'         => $district ? $district : 'Merkez',
			'address'              => $address ? $address : 'Adres',
			'bussinessPhoneNumber' => '',
			'email'                => $email,
			'taxOffice'            => 'SAHIS',
			'taxNumber'            => '11111111110',
			'fullName'             => $name ? $name : 'Alici',
			'homePhoneNumber'      => '',
			'mobilePhoneNumber'    => self::phone( $order->get_billing_phone() ),
		);
	}

	/**
	 * One piece.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $ref Reference.
	 * @return array
	 */
	protected static function piece( $order, $ref ) {
		$kg = 0;
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product ) {
				$kg += (float) $product->get_weight() * (int) $item->get_quantity();
			}
		}
		$unit = get_option( 'woocommerce_weight_unit' );
		if ( 'g' === $unit ) {
			$kg = $kg / 1000;
		}
		$kg = max( 1, (int) round( $kg ) );
		return array(
			'barcode' => $ref . '_PARCA1',
			'desi'    => 1,
			'kg'      => $kg,
			'content' => 'WooCommerce',
		);
	}

	/**
	 * 10-digit mobile.
	 *
	 * @param string $phone Phone.
	 * @return string
	 */
	protected static function phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( 0 === strpos( $digits, '90' ) && 12 === strlen( $digits ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( 0 === strpos( $digits, '0' ) && 11 === strlen( $digits ) ) {
			$digits = substr( $digits, 1 );
		}
		$digits = substr( $digits, -10 );
		return strlen( $digits ) === 10 ? $digits : '';
	}

	/**
	 * Unique reference.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function reference( $order ) {
		return substr( 'WC' . $order->get_id(), 0, 20 );
	}

	/**
	 * Host.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function base( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' ) ? self::HOST_LIVE : self::HOST_TEST;
	}

	/**
	 * Transient key.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function cache_key( $settings ) {
		$env = ( $settings['environment'] ?? 'test' ) . '|' . ( $settings['client_id'] ?? '' ) . '|' . ( $settings['customer_number'] ?? '' );
		return 'hub_dhl_jwt_' . md5( $env );
	}

	/**
	 * First element if the API wrapped the object.
	 *
	 * @param mixed $body Body.
	 * @return array
	 */
	protected static function first( $body ) {
		if ( isset( $body[0] ) && is_array( $body[0] ) ) {
			return $body[0];
		}
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Duplicate order.
	 *
	 * @param mixed $body Body.
	 * @return bool
	 */
	protected static function already_exists( $body ) {
		return 3002 === self::error_code( $body ) || false !== strpos( self::message( $body ), 'ZATEN VAR' );
	}

	/**
	 * Branch not resolved.
	 *
	 * @param mixed $body Body.
	 * @return bool
	 */
	protected static function branch_missing( $body ) {
		return 20001 === self::error_code( $body ) || false !== strpos( self::message( $body ), 'VARIŞ ŞUBESİ' );
	}

	/**
	 * Error code.
	 *
	 * @param mixed $body Body.
	 * @return int
	 */
	protected static function error_code( $body ) {
		$row = self::first( $body );
		$err = isset( $row['error'] ) && is_array( $row['error'] ) ? $row['error'] : $row;
		return (int) ( $err['Code'] ?? $err['code'] ?? 0 );
	}

	/**
	 * Human message.
	 *
	 * @param mixed $body Body.
	 * @return string
	 */
	protected static function message( $body ) {
		$row = self::first( $body );
		$err = isset( $row['error'] ) && is_array( $row['error'] ) ? $row['error'] : $row;
		if ( ! empty( $err['Description'] ) ) {
			return (string) $err['Description'];
		}
		if ( ! empty( $err['description'] ) ) {
			return (string) $err['description'];
		}
		if ( ! empty( $row['message'] ) ) {
			return (string) $row['message'];
		}
		return __( 'DHL eCommerce isteği başarısız.', 'hub-entegrasyon' );
	}
}
