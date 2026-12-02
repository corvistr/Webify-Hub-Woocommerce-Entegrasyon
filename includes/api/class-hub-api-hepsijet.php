<?php
/**
 * HepsiJET REST client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Hepsijet
 */
class Hub_API_Hepsijet {

	const HOST_TEST = 'https://integration-apitest.hepsijet.com';
	const HOST_LIVE = 'https://integration.hepsijet.com';

	/**
	 * Fetch a token.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		foreach ( array( 'username', 'password', 'company_name', 'abbreviation_code', 'company_address_id', 'xdock_code' ) as $key ) {
			if ( empty( $settings[ $key ] ) ) {
				return new WP_Error( 'hub_cfg', __( 'Kullanıcı, şifre, firma, kısaltma, adres no ve aktarma kodu gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
			}
		}
		delete_transient( self::cache_key( $settings ) );
		$token = self::token( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		return array( 'message' => __( 'HepsiJET bağlantısı hazır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create a delivery and try to pull the PDF label.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'hepsijet' );
		$who      = self::who( $order );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$code = self::barcode( $settings, $order );
		if ( is_wp_error( $code ) ) {
			return $code;
		}
		$kg   = self::kg( $order );
		$body = array(
			'company'      => array(
				'name'             => $settings['company_name'],
				'abbreviationCode' => $settings['abbreviation_code'],
			),
			'currentXDock' => array(
				'abbreviationCode' => $settings['xdock_code'],
			),
			'delivery'     => array(
				'customerDeliveryNo'    => $code,
				'customerOrderId'       => $code,
				'totalParcels'          => 1,
				'desi'                  => 1,
				'weight'                => $kg,
				'width'                 => 10,
				'height'                => 10,
				'length'                => 10,
				'deliveryTotalPrice'    => 0,
				'deliverySlotOriginal'  => 0,
				'deliveryDateOriginal'  => current_time( 'Y-m-d' ),
				'deliveryType'          => $settings['delivery_type'] ? $settings['delivery_type'] : 'RETAIL',
				'recipientPerson'       => $who['name'],
				'recipientPersonPhone1' => $who['phone'],
				'product'               => array(
					'productCode' => $settings['product_code'] ? $settings['product_code'] : 'HX_STD',
				),
				'receiver'              => array(
					'firstName' => $who['first'],
					'lastName'  => $who['last'],
					'phone1'    => $who['phone'],
					'email'     => $who['email'],
				),
				'senderAddress'         => array(
					'companyAddressId' => $settings['company_address_id'],
				),
				'recipientAddress'      => array(
					'addressLine1' => $who['address'],
					'country'      => array( 'name' => 'Türkiye' ),
					'city'         => array( 'name' => $who['city'] ),
					'town'         => array( 'name' => $who['district'] ),
				),
				'deliveryContent'       => array(
					array(
						'sku'         => 'WC-' . $order->get_id(),
						'description' => 'WooCommerce',
						'quantity'    => 1,
					),
				),
			),
		);
		$res = self::call( $settings, 'POST', 'rest/delivery/sendDeliveryOrderEnhanced', $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ( $res['body']['status'] ?? '' ) !== 'OK' ) {
			return new WP_Error( 'hub_hepsijet', self::message( $res['body'] ) );
		}
		$label = self::label_pdf( $settings, $code );
		return array(
			'tracking'   => $code,
			'reference'  => $code,
			'barcode'    => $code,
			'label'      => is_string( $label ) ? $label : '',
			'label_type' => 'pdf',
		);
	}

	/**
	 * Headline status.
	 *
	 * @param array  $settings Settings.
	 * @param string $tracking Barcode.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $tracking ) {
		$res = self::call( $settings, 'POST', 'rest/delivery/integration/track', array(
			'barcodes'     => array( $tracking ),
			'isTrackAdded' => true,
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ( $res['body']['status'] ?? '' ) !== 'OK' ) {
			return new WP_Error( 'hub_hepsijet', self::message( $res['body'] ) );
		}
		$row  = isset( $res['body']['data'][0] ) && is_array( $res['body']['data'][0] ) ? $res['body']['data'][0] : array();
		$code = (string) ( $row['integrationStatus'] ?? '' );
		$map  = array(
			'NEO'              => __( 'Hazırlanıyor', 'hub-entegrasyon' ),
			'ACCEPTED'         => __( 'Teslim alındı', 'hub-entegrasyon' ),
			'OUT_FOR_DELIVERY' => __( 'Dağıtımda', 'hub-entegrasyon' ),
			'DELIVERED'        => __( 'Teslim edildi', 'hub-entegrasyon' ),
			'FAILED_ATTEMPT'   => __( 'Teslim denemesi başarısız', 'hub-entegrasyon' ),
			'RETURNED'         => __( 'İade', 'hub-entegrasyon' ),
			'CANCELLED'        => __( 'İptal', 'hub-entegrasyon' ),
			'DELETED'          => __( 'İptal', 'hub-entegrasyon' ),
		);
		return array(
			'code'  => $code,
			'label' => isset( $map[ $code ] ) ? $map[ $code ] : $code,
			'done'  => in_array( $code, array( 'DELIVERED', 'CANCELLED', 'DELETED' ), true ),
			'lost'  => 'DELIVERED' !== $code,
		);
	}

	/**
	 * Delete before pickup.
	 *
	 * @param array  $settings Settings.
	 * @param string $tracking Barcode.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $tracking ) {
		$res = self::call( $settings, 'POST', 'rest/delivery/deleteDeliveryOrder/' . rawurlencode( $tracking ), array(
			'deleteReason' => 'IPTAL',
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ( $res['body']['status'] ?? '' ) !== 'OK' ) {
			return new WP_Error( 'hub_hepsijet', self::message( $res['body'] ) );
		}
		return true;
	}

	/**
	 * PDF bytes as base64, or empty string.
	 *
	 * @param array  $settings Settings.
	 * @param string $code Barcode.
	 * @return string
	 */
	protected static function label_pdf( $settings, $code ) {
		$res = self::call( $settings, 'POST', 'delivery/barcodes-label?format=PDF', array(
			'barcodes' => array( $code ),
		) );
		if ( is_wp_error( $res ) ) {
			return '';
		}
		if ( 0 === strpos( $res['raw'], '%PDF' ) ) {
			return base64_encode( $res['raw'] );
		}
		$data = $res['body']['data'] ?? null;
		if ( is_string( $data ) && $data ) {
			return $data;
		}
		return '';
	}

	/**
	 * Authenticated call.
	 *
	 * @param array      $settings Settings.
	 * @param string     $method Method.
	 * @param string     $path Path.
	 * @param array|null $body Body.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $method, $path, $body = null ) {
		$token = self::token( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$host = 'live' === ( $settings['environment'] ?? 'test' ) ? self::HOST_LIVE : self::HOST_TEST;
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'X-Auth-Token' => $token,
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $host . '/' . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$raw  = wp_remote_retrieve_body( $res );
		$json = json_decode( $raw, true );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $res ),
			'raw'  => $raw,
			'body' => is_array( $json ) ? $json : array(),
		);
	}

	/**
	 * Token, cached 50 minutes.
	 *
	 * @param array $settings Settings.
	 * @return string|WP_Error
	 */
	protected static function token( $settings ) {
		$key = self::cache_key( $settings );
		$hit = get_transient( $key );
		if ( is_string( $hit ) && $hit ) {
			return $hit;
		}
		$host = 'live' === ( $settings['environment'] ?? 'test' ) ? self::HOST_LIVE : self::HOST_TEST;
		$res  = wp_remote_get(
			$host . '/auth/getToken',
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $settings['username'] . ':' . $settings['password'] ),
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $json ) || ( $json['status'] ?? '' ) !== 'OK' || empty( $json['data']['token'] ) ) {
			return new WP_Error( 'hub_hepsijet', self::message( is_array( $json ) ? $json : array() ) );
		}
		set_transient( $key, $json['data']['token'], 50 * MINUTE_IN_SECONDS );
		return $json['data']['token'];
	}

	/**
	 * 9-16 character barcode prefixed with the company code.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @return string|WP_Error
	 */
	protected static function barcode( $settings, $order ) {
		$prefix = preg_replace( '/[^A-Za-z0-9]/', '', (string) $settings['abbreviation_code'] );
		if ( ! $prefix ) {
			return new WP_Error( 'hub_hepsijet', __( 'Kısaltma kodu gerekli.', 'hub-entegrasyon' ) );
		}
		$code = substr( $prefix . $order->get_id(), 0, 16 );
		if ( strlen( $code ) < 9 ) {
			// Left padding: right padding made order 1 and order 10 share a barcode.
			$code = $prefix . str_pad( (string) $order->get_id(), max( 1, 9 - strlen( $prefix ) ), '0', STR_PAD_LEFT );
		}
		return $code;
	}

	/**
	 * Cache key.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function cache_key( $settings ) {
		return 'hub_hj_' . md5( ( $settings['environment'] ?? 'test' ) . '|' . ( $settings['username'] ?? '' ) );
	}

	/**
	 * Recipient.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	protected static function who( $order ) {
		$phone = preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );
		if ( 0 === strpos( $phone, '90' ) && 12 === strlen( $phone ) ) {
			$phone = substr( $phone, 2 );
		}
		if ( 10 !== strlen( $phone ) && ! ( 11 === strlen( $phone ) && 0 === strpos( $phone, '0' ) ) ) {
			return new WP_Error( 'hub_hepsijet', __( 'Alıcı cep telefonu gerekli.', 'hub-entegrasyon' ) );
		}
		$name  = $order->get_formatted_shipping_full_name() ? $order->get_formatted_shipping_full_name() : $order->get_formatted_billing_full_name();
		$parts = preg_split( '/\s+/', trim( (string) $name ), 2 );
		$city  = Hub_Place::il( $order, 'shipping' ) ? Hub_Place::il( $order, 'shipping' ) : Hub_Place::il( $order, 'billing' );
		$state = Hub_Place::ilce( $order, 'shipping' );
		if ( ! $state || preg_match( '/^TR/i', $state ) ) {
			$state = $city;
		}
		$address = trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() );
		if ( ! $address ) {
			$address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		}
		return array(
			'name'     => $name ? $name : 'Alici',
			'first'    => $parts[0] ? $parts[0] : 'Alici',
			'last'     => isset( $parts[1] ) ? $parts[1] : '.',
			'phone'    => $phone,
			'email'    => $order->get_billing_email() ? $order->get_billing_email() : get_option( 'admin_email' ),
			'city'     => $city ? $city : 'Istanbul',
			'district' => $state ? $state : 'Merkez',
			'address'  => $address ? $address : 'Adres',
		);
	}

	/**
	 * Kilograms.
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	protected static function kg( $order ) {
		$kg = 0;
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product ) {
				$kg += (float) $product->get_weight() * (int) $item->get_quantity();
			}
		}
		if ( 'g' === get_option( 'woocommerce_weight_unit' ) ) {
			$kg = $kg / 1000;
		}
		return $kg > 0 ? $kg : 1;
	}

	/**
	 * Error text.
	 *
	 * @param array $body Body.
	 * @return string
	 */
	protected static function message( $body ) {
		if ( ! empty( $body['message'] ) && is_string( $body['message'] ) ) {
			return $body['message'];
		}
		return __( 'HepsiJET isteği başarısız.', 'hub-entegrasyon' );
	}
}
