<?php
/**
 * Kolay Gelsin (Sendeo) REST client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Kolaygelsin
 */
class Hub_API_Kolaygelsin {

	const HOST_TEST = 'https://apiintg.klyglsn.com/api/request';
	const HOST_LIVE = 'https://api.kolaygelsin.com/api/request';

	/**
	 * Token is a static bearer; a tracking call proves it is accepted.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['api_token'] ) || empty( $settings['customer_id'] ) || empty( $settings['address_id'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'API token, müşteri numarası ve adres numarası gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$res = self::post( $settings, 'GetIntegrationShipment', array(
			'ShipmentIdList'           => array(),
			'CustomerSpecificCodeList' => array( 'HUB-PING' ),
			'CustomerBarcodeList'      => array(),
			'CustomerTrackingIdList'   => array(),
			'OnlyLatestEvents'         => true,
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] === 401 || $res['code'] === 403 ) {
			return new WP_Error( 'hub_kolaygelsin', __( 'Kolay Gelsin token kabul edilmedi.', 'hub-entegrasyon' ) );
		}
		return array( 'message' => __( 'Kolay Gelsin bağlantısı hazır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create a shipment from a WooCommerce order.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'kolaygelsin' );
		$who      = self::who( $order );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$code = 'WC' . $order->get_id();
		$kg   = self::kg( $order );
		$body = array(
			'SenderCustomer'        => array(
				'CustomerId' => (int) $settings['customer_id'],
				'Address'    => array( 'AddressId' => (int) $settings['address_id'] ),
			),
			'Recipient'             => array(
				'RecipientType'          => 1,
				'RecipientName'          => $who['first'],
				'RecipientSurname'       => $who['last'],
				'Gsm'                    => $who['phone'],
				'Email'                  => $who['email'],
				'OnlyDeliverToRecipient' => false,
				'Address'                => array(
					'CityId'        => self::plate( $who['city'] ),
					'TownName'      => $who['district'],
					'AddressTypeId' => 1,
					'AddressText'   => $who['address'],
					'PostalCode'    => $who['postcode'],
				),
			),
			'ShipmentItemList'      => array(
				array(
					'Width'             => 10,
					'Length'            => 10,
					'Height'            => 10,
					'Weight'            => $kg,
					'ContentText'       => 'WooCommerce',
					'HasCommercialValue'=> false,
					'CustomerBarcode'   => $code . '-1',
				),
			),
			'PackageType'           => 2,
			'PayingParty'           => (int) ( $settings['payment_type'] ?? 1 ),
			'OnlyDeliverToRecipient'=> false,
			'CustomerSpecificCode'  => $code,
		);
		$res = self::post( $settings, 'SaveIntegrationShipmentV2', $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$payload = isset( $res['body']['Payload'] ) && is_array( $res['body']['Payload'] ) ? $res['body']['Payload'] : array();
		if ( (int) ( $res['body']['ResultCode'] ?? 0 ) !== 200 || empty( $payload['ShipmentId'] ) ) {
			return new WP_Error( 'hub_kolaygelsin', self::message( $res['body'] ) );
		}
		$label = '';
		if ( ! empty( $payload['ShipmentItemLabelList'][0]['ShipmentItemLabel'] ) ) {
			$label = (string) $payload['ShipmentItemLabelList'][0]['ShipmentItemLabel'];
		}
		return array(
			'tracking'   => (string) $payload['ShipmentId'],
			'reference'  => $code,
			'label'      => $label,
			'label_type' => 'html',
		);
	}

	/**
	 * Latest event text.
	 *
	 * @param array  $settings Settings.
	 * @param string $tracking Shipment id.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $tracking ) {
		$res = self::post( $settings, 'GetIntegrationShipment', array(
			'ShipmentIdList'           => ctype_digit( $tracking ) ? array( (int) $tracking ) : array(),
			'CustomerSpecificCodeList' => array(),
			'CustomerBarcodeList'      => ctype_digit( $tracking ) ? array() : array( $tracking ),
			'CustomerTrackingIdList'   => array(),
			'OnlyLatestEvents'         => true,
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( (int) ( $res['body']['ResultCode'] ?? 0 ) !== 200 ) {
			return new WP_Error( 'hub_kolaygelsin', self::message( $res['body'] ) );
		}
		$row   = isset( $res['body']['Payload'][0] ) && is_array( $res['body']['Payload'][0] ) ? $res['body']['Payload'][0] : array();
		$event = isset( $row['CargoEventLogModelList'][0] ) ? $row['CargoEventLogModelList'][0] : array();
		$label = (string) ( $event['EventDescription'] ?? '' );
		$code  = (string) ( $event['CargoEventType'] ?? '' );
		return array(
			'code'  => $code,
			'label' => $label ? $label : $code,
			'done'  => in_array( (int) $code, array( 29, 31 ), true ),
		);
	}

	/**
	 * Cancel by numeric shipment id.
	 *
	 * @param array  $settings Settings.
	 * @param string $tracking Shipment id.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $tracking ) {
		$res = self::post( $settings, 'CancelIntegrationShipment', array(
			'ShipmentId'                 => (int) $tracking,
			'DeliveryCancellationReason' => 1,
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( (int) ( $res['body']['ResultCode'] ?? 0 ) !== 200 ) {
			return new WP_Error( 'hub_kolaygelsin', self::message( $res['body'] ) );
		}
		return true;
	}

	/**
	 * POST JSON.
	 *
	 * @param array  $settings Settings.
	 * @param string $method API method.
	 * @param array  $body Body.
	 * @return array|WP_Error
	 */
	protected static function post( $settings, $method, $body ) {
		$host = 'live' === ( $settings['environment'] ?? 'test' ) ? self::HOST_LIVE : self::HOST_TEST;
		$res  = wp_remote_post(
			$host . '/' . $method,
			array(
				'timeout' => 45,
				'headers' => array(
					'Authorization' => 'Bearer ' . $settings['api_token'],
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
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
	 * Plate code 1-81.
	 *
	 * @param string $city City.
	 * @return int
	 */
	protected static function plate( $city ) {
		$folded = self::fold( $city );
		$map    = array(
			'adana' => 1, 'adiyaman' => 2, 'afyon' => 3, 'afyonkarahisar' => 3, 'agri' => 4, 'amasya' => 5,
			'ankara' => 6, 'antalya' => 7, 'artvin' => 8, 'aydin' => 9, 'balikesir' => 10, 'bilecik' => 11,
			'bingol' => 12, 'bitlis' => 13, 'bolu' => 14, 'burdur' => 15, 'bursa' => 16, 'canakkale' => 17,
			'cankiri' => 18, 'corum' => 19, 'denizli' => 20, 'diyarbakir' => 21, 'edirne' => 22, 'elazig' => 23,
			'erzincan' => 24, 'erzurum' => 25, 'eskisehir' => 26, 'gaziantep' => 27, 'giresun' => 28, 'gumushane' => 29,
			'hakkari' => 30, 'hatay' => 31, 'isparta' => 32, 'mersin' => 33, 'icel' => 33, 'istanbul' => 34,
			'izmir' => 35, 'kars' => 36, 'kastamonu' => 37, 'kayseri' => 38, 'kirklareli' => 39, 'kirsehir' => 40,
			'kocaeli' => 41, 'konya' => 42, 'kutahya' => 43, 'malatya' => 44, 'manisa' => 45, 'kahramanmaras' => 46,
			'mardin' => 47, 'mugla' => 48, 'mus' => 49, 'nevsehir' => 50, 'nigde' => 51, 'ordu' => 52,
			'rize' => 53, 'sakarya' => 54, 'samsun' => 55, 'siirt' => 56, 'sinop' => 57, 'sivas' => 58,
			'tekirdag' => 59, 'tokat' => 60, 'trabzon' => 61, 'tunceli' => 62, 'sanliurfa' => 63, 'usak' => 64,
			'van' => 65, 'yozgat' => 66, 'zonguldak' => 67, 'aksaray' => 68, 'bayburt' => 69, 'karaman' => 70,
			'kirikkale' => 71, 'batman' => 72, 'sirnak' => 73, 'bartin' => 74, 'ardahan' => 75, 'igdir' => 76,
			'yalova' => 77, 'karabuk' => 78, 'kilis' => 79, 'osmaniye' => 80, 'duzce' => 81,
		);
		if ( isset( $map[ $folded ] ) ) {
			return $map[ $folded ];
		}
		if ( ctype_digit( trim( $city ) ) ) {
			$n = (int) $city;
			if ( $n >= 1 && $n <= 81 ) {
				return $n;
			}
		}
		return 0;
	}

	/**
	 * Fold Turkish letters for plate lookup.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected static function fold( $text ) {
		$text = str_replace( array( 'İ', 'I', 'ı' ), array( 'i', 'i', 'i' ), (string) $text );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return strtr( $text, array( 'ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u' ) );
	}

	/**
	 * Recipient pieces.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	protected static function who( $order ) {
		$phone = preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );
		if ( 0 === strpos( $phone, '90' ) && 12 === strlen( $phone ) ) {
			$phone = substr( $phone, 2 );
		}
		if ( 0 === strpos( $phone, '0' ) && 11 === strlen( $phone ) ) {
			$phone = substr( $phone, 1 );
		}
		if ( 10 !== strlen( $phone ) ) {
			return new WP_Error( 'hub_kolaygelsin', __( 'Alıcı cep telefonu 10 haneli olmalı.', 'hub-entegrasyon' ) );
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
		if ( ! self::plate( $city ) ) {
			return new WP_Error( 'hub_kolaygelsin', __( 'Alıcı ili plaka koduna çevrilemedi.', 'hub-entegrasyon' ) );
		}
		return array(
			'first'    => $parts[0] ? $parts[0] : 'Alici',
			'last'     => isset( $parts[1] ) ? $parts[1] : '.',
			'phone'    => '0' . $phone,
			'email'    => $order->get_billing_email() ? $order->get_billing_email() : get_option( 'admin_email' ),
			'city'     => $city,
			'district' => $state,
			'address'  => $address ? $address : 'Adres',
			'postcode' => $order->get_shipping_postcode() ? $order->get_shipping_postcode() : $order->get_billing_postcode(),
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
		if ( ! empty( $body['ResultMessage'] ) ) {
			return (string) $body['ResultMessage'];
		}
		return __( 'Kolay Gelsin isteği başarısız.', 'hub-entegrasyon' );
	}
}
