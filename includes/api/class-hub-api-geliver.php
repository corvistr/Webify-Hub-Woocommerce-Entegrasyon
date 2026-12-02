<?php
/**
 * Geliver REST: shipment, offer, label and tracking.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Geliver
 */
class Hub_API_Geliver {

	const HOST = 'https://api.geliver.io/api/v1';

	/**
	 * Token check.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['token'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'API token gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$res = self::request( $settings, 'GET', '/shipments?limit=1&page=1' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array( 'message' => __( 'Geliver bağlantısı hazır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create a shipment, accept an offer and store the label.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'geliver' );
		if ( empty( $settings['token'] ) || empty( $settings['sender_address_id'] ) ) {
			return new WP_Error( 'hub_geliver', __( 'API token ve gönderici adres kimliği gerekli.', 'hub-entegrasyon' ) );
		}
		$who = self::recipient( $order );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$body = array(
			'senderAddressID'  => (string) $settings['sender_address_id'],
			'recipientAddress' => array(
				'name'         => $who['name'],
				'email'        => $who['email'],
				'phone'        => $who['phone'],
				'address1'     => $who['address'],
				'countryCode'  => 'TR',
				'cityName'     => $who['city'],
				'districtName' => $who['district'],
			),
			'length'           => self::dim( $settings, 'length' ),
			'width'            => self::dim( $settings, 'width' ),
			'height'           => self::dim( $settings, 'height' ),
			'distanceUnit'     => 'cm',
			'weight'           => self::weight( $order, $settings ),
			'massUnit'         => 'kg',
			'order'            => array(
				'orderNumber'         => (string) $order->get_order_number(),
				'sourceIdentifier'    => home_url(),
				'sourceCode'          => 'HUB',
				'totalAmount'         => (string) $order->get_total(),
				'totalAmountCurrency' => $order->get_currency() ? $order->get_currency() : 'TRY',
			),
		);
		if ( '' !== $who['code'] ) {
			$body['recipientAddress']['cityCode'] = $who['code'];
		}
		if ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) {
			$body['test'] = true;
		}

		$service = isset( $settings['provider_service_code'] ) ? trim( (string) $settings['provider_service_code'] ) : '';
		if ( '' !== $service ) {
			$tx = self::request(
				$settings,
				'POST',
				'/transactions',
				array(
					'shipment'            => $body,
					'providerServiceCode' => $service,
				)
			);
			return is_wp_error( $tx ) ? $tx : self::from_transaction( $tx );
		}

		$shipment = self::request( $settings, 'POST', '/shipments', $body );
		if ( is_wp_error( $shipment ) ) {
			return $shipment;
		}
		$shipment = self::wait_offers( $settings, $shipment );
		$offer    = self::pick_offer( $shipment, isset( $settings['offer'] ) ? (string) $settings['offer'] : 'cheapest' );
		if ( '' === $offer ) {
			if ( ! empty( $shipment['id'] ) ) {
				self::request( $settings, 'DELETE', '/shipments/' . rawurlencode( (string) $shipment['id'] ) );
			}
			return new WP_Error( 'hub_geliver', __( 'Kargo teklifi hazır değil. Kısa süre sonra yeniden deneyin.', 'hub-entegrasyon' ) );
		}
		$tx = self::request( $settings, 'POST', '/transactions', array( 'offerID' => $offer ) );
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		return self::from_transaction( $tx );
	}

	/**
	 * Shipment status. The argument is the Geliver shipment id.
	 *
	 * @param array  $settings Settings.
	 * @param string $shipment Shipment id.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $shipment ) {
		$res = self::request( $settings, 'GET', '/shipments/' . rawurlencode( $shipment ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = '';
		if ( isset( $res['trackingStatus']['trackingStatusCode'] ) ) {
			$code = strtoupper( (string) $res['trackingStatus']['trackingStatusCode'] );
		} elseif ( isset( $res['statusCode'] ) ) {
			$code = strtoupper( (string) $res['statusCode'] );
		}
		$map  = array(
			'PRE_TRANSIT'            => __( 'Hazırlanıyor', 'hub-entegrasyon' ),
			'TRANSIT'                => __( 'Yolda', 'hub-entegrasyon' ),
			'DELIVERED'              => __( 'Teslim edildi', 'hub-entegrasyon' ),
			'RETURNED'               => __( 'İade', 'hub-entegrasyon' ),
			'FAILURE'                => __( 'Teslim edilemedi', 'hub-entegrasyon' ),
			'SHIPPED'                => __( 'Yolda', 'hub-entegrasyon' ),
			'CANCELED'               => __( 'İptal', 'hub-entegrasyon' ),
			'CANCELLED'              => __( 'İptal', 'hub-entegrasyon' ),
			'TRACKING_CODE_CREATED'  => __( 'Takip kodu oluştu', 'hub-entegrasyon' ),
			'LABEL_PRINTED'          => __( 'Etiket hazır', 'hub-entegrasyon' ),
			'OFFER_ACCEPTED'         => __( 'Teklif kabul edildi', 'hub-entegrasyon' ),
		);
		$label = isset( $map[ $code ] ) ? $map[ $code ] : ( '' !== $code ? $code : __( 'Durum bekleniyor', 'hub-entegrasyon' ) );
		$out   = array(
			'code'  => $code,
			'label' => $label,
			'done'  => in_array( $code, array( 'DELIVERED', 'CANCELED', 'CANCELLED', 'RETURNED' ), true ),
			'lost'  => 'DELIVERED' !== $code,
		);
		if ( ! empty( $res['trackingNumber'] ) ) {
			$out['tracking'] = (string) $res['trackingNumber'];
		}
		return $out;
	}

	/**
	 * Cancel before the carrier picks the parcel up.
	 *
	 * @param array  $settings Settings.
	 * @param string $shipment Shipment id.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $shipment ) {
		$res = self::request( $settings, 'DELETE', '/shipments/' . rawurlencode( $shipment ) );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array               $settings Settings.
	 * @param array<string,mixed> $shipment Shipment.
	 * @return array<string,mixed>
	 */
	private static function wait_offers( $settings, $shipment ) {
		$try = 0;
		while ( $try < 3 ) {
			if ( '' !== self::pick_offer( $shipment, 'cheapest' ) || '' !== self::pick_offer( $shipment, 'fastest' ) ) {
				return $shipment;
			}
			if ( empty( $shipment['id'] ) || $try > 1 ) {
				break;
			}
			sleep( 1 );
			$next = self::request( $settings, 'GET', '/shipments/' . rawurlencode( (string) $shipment['id'] ) );
			if ( ! is_wp_error( $next ) ) {
				$shipment = $next;
			}
			$try++;
		}
		return $shipment;
	}

	/**
	 * @param array<string,mixed> $shipment Shipment.
	 * @param string              $mode     cheapest or fastest.
	 * @return string
	 */
	private static function pick_offer( $shipment, $mode ) {
		$offers = isset( $shipment['offers'] ) && is_array( $shipment['offers'] ) ? $shipment['offers'] : array();
		$key    = 'fastest' === $mode ? 'fastest' : 'cheapest';
		if ( isset( $offers[ $key ]['id'] ) && '' !== (string) $offers[ $key ]['id'] ) {
			return (string) $offers[ $key ]['id'];
		}
		if ( isset( $offers['cheapest']['id'] ) ) {
			return (string) $offers['cheapest']['id'];
		}
		return '';
	}

	/**
	 * @param array<string,mixed> $tx Transaction.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function from_transaction( $tx ) {
		$shipment = isset( $tx['shipment'] ) && is_array( $tx['shipment'] ) ? $tx['shipment'] : array();
		$id       = isset( $shipment['id'] ) ? (string) $shipment['id'] : '';
		if ( '' === $id ) {
			return new WP_Error( 'hub_geliver', __( 'Geliver gönderi kimliği dönmedi.', 'hub-entegrasyon' ) );
		}
		$tracking = '';
		if ( ! empty( $shipment['trackingNumber'] ) ) {
			$tracking = (string) $shipment['trackingNumber'];
		} elseif ( ! empty( $shipment['barcode'] ) ) {
			$tracking = (string) $shipment['barcode'];
		} else {
			$tracking = $id;
		}
		$url   = '';
		if ( ! empty( $shipment['labelURL'] ) ) {
			$url = (string) $shipment['labelURL'];
		} elseif ( ! empty( $shipment['labelUrl'] ) ) {
			$url = (string) $shipment['labelUrl'];
		}
		$label = self::label_pdf( $url );
		return array(
			'tracking'   => $tracking,
			'reference'  => $id,
			'barcode'    => isset( $shipment['barcode'] ) ? (string) $shipment['barcode'] : '',
			'label'      => $label,
			'label_type' => 'pdf',
		);
	}

	/**
	 * @param string $url Label URL.
	 * @return string
	 */
	private static function label_pdf( $url ) {
		if ( '' === $url || 0 !== strpos( $url, 'https://' ) ) {
			return '';
		}
		$res = wp_remote_get( $url, array( 'timeout' => 30 ) );
		if ( is_wp_error( $res ) ) {
			return '';
		}
		$raw = wp_remote_retrieve_body( $res );
		if ( 0 === strpos( $raw, '%PDF' ) ) {
			return base64_encode( $raw );
		}
		return '';
	}

	/**
	 * @param WC_Order $order Order.
	 * @return array<string,string>|WP_Error
	 */
	private static function recipient( $order ) {
		$phone = preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );
		if ( 0 === strpos( $phone, '90' ) && 12 === strlen( $phone ) ) {
			$phone = substr( $phone, 2 );
		}
		if ( 0 === strpos( $phone, '0' ) && 11 === strlen( $phone ) ) {
			$phone = substr( $phone, 1 );
		}
		if ( 10 !== strlen( $phone ) ) {
			return new WP_Error( 'hub_geliver', __( 'Alıcı cep telefonu gerekli.', 'hub-entegrasyon' ) );
		}
		$name    = $order->get_formatted_shipping_full_name() ? $order->get_formatted_shipping_full_name() : $order->get_formatted_billing_full_name();
		$city    = Hub_Place::il( $order, 'shipping' ) ? Hub_Place::il( $order, 'shipping' ) : Hub_Place::il( $order, 'billing' );
		$state   = Hub_Place::ilce( $order, 'shipping' ) ? Hub_Place::ilce( $order, 'shipping' ) : Hub_Place::ilce( $order, 'billing' );
		$address = trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() );
		if ( '' === $address ) {
			$address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		}
		$district = (string) $state;
		if ( '' === trim( $city ) || '' === $address ) {
			return new WP_Error( 'hub_geliver', __( 'Alıcı adresi ve ili gerekli.', 'hub-entegrasyon' ) );
		}
		return array(
			'name'     => $name ? $name : 'Alici',
			'email'    => $order->get_billing_email() ? $order->get_billing_email() : get_option( 'admin_email' ),
			'phone'    => '+90' . $phone,
			'address'  => $address,
			'city'     => $city,
			'code'     => self::plate( $state, $city ),
			'district' => '' !== trim( $district ) ? $district : 'Merkez',
		);
	}

	/**
	 * @param string $state State.
	 * @param string $city  City.
	 * @return string
	 */
	private static function plate( $state, $city ) {
		$state = strtoupper( trim( (string) $state ) );
		if ( preg_match( '/^TR(\d{2})$/', $state, $match ) ) {
			return $match[1];
		}
		if ( preg_match( '/^(\d{1,2})$/', $state, $match ) ) {
			return str_pad( $match[1], 2, '0', STR_PAD_LEFT );
		}
		$name = self::fold( $city );
		$map  = array(
			'adana' => '01', 'adiyaman' => '02', 'afyonkarahisar' => '03', 'afyon' => '03', 'agri' => '04',
			'amasya' => '05', 'ankara' => '06', 'antalya' => '07', 'artvin' => '08', 'aydin' => '09',
			'balikesir' => '10', 'bilecik' => '11', 'bingol' => '12', 'bitlis' => '13', 'bolu' => '14',
			'burdur' => '15', 'bursa' => '16', 'canakkale' => '17', 'cankiri' => '18', 'corum' => '19',
			'denizli' => '20', 'diyarbakir' => '21', 'edirne' => '22', 'elazig' => '23', 'erzincan' => '24',
			'erzurum' => '25', 'eskisehir' => '26', 'gaziantep' => '27', 'giresun' => '28', 'gumushane' => '29',
			'hakkari' => '30', 'hatay' => '31', 'isparta' => '32', 'mersin' => '33', 'icel' => '33',
			'istanbul' => '34', 'izmir' => '35', 'kars' => '36', 'kastamonu' => '37', 'kayseri' => '38',
			'kirklareli' => '39', 'kirsehir' => '40', 'kocaeli' => '41', 'izmit' => '41', 'konya' => '42',
			'kutahya' => '43', 'malatya' => '44', 'manisa' => '45', 'kahramanmaras' => '46', 'mardin' => '47',
			'mugla' => '48', 'mus' => '49', 'nevsehir' => '50', 'nigde' => '51', 'ordu' => '52',
			'rize' => '53', 'sakarya' => '54', 'adapazari' => '54', 'samsun' => '55', 'siirt' => '56',
			'sinop' => '57', 'sivas' => '58', 'tekirdag' => '59', 'tokat' => '60', 'trabzon' => '61',
			'tunceli' => '62', 'sanliurfa' => '63', 'urfa' => '63', 'usak' => '64', 'van' => '65',
			'yozgat' => '66', 'zonguldak' => '67', 'aksaray' => '68', 'bayburt' => '69', 'karaman' => '70',
			'kirikkale' => '71', 'batman' => '72', 'sirnak' => '73', 'bartin' => '74', 'ardahan' => '75',
			'igdir' => '76', 'yalova' => '77', 'karabuk' => '78', 'kilis' => '79', 'osmaniye' => '80',
			'duzce' => '81',
		);
		return isset( $map[ $name ] ) ? $map[ $name ] : '';
	}

	/**
	 * @param string $text Text.
	 * @return string
	 */
	private static function fold( $text ) {
		$text = strtr(
			(string) $text,
			array(
				'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g',
				'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c',
			)
		);
		return strtolower( trim( $text ) );
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $key      length, width or height.
	 * @return string
	 */
	private static function dim( $settings, $key ) {
		$value = isset( $settings[ $key ] ) ? (float) $settings[ $key ] : 10;
		if ( $value <= 0 ) {
			$value = 10;
		}
		return (string) $value;
	}

	/**
	 * @param WC_Order $order    Order.
	 * @param array    $settings Settings.
	 * @return string
	 */
	private static function weight( $order, $settings ) {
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
		if ( $kg <= 0 ) {
			$kg = isset( $settings['weight'] ) ? (float) $settings['weight'] : 1;
		}
		if ( $kg <= 0 ) {
			$kg = 1;
		}
		return (string) $kg;
	}

	/**
	 * @param array      $settings Settings.
	 * @param string     $method   Method.
	 * @param string     $path     Path.
	 * @param array|null $body     JSON body.
	 * @return array|WP_Error
	 */
	private static function request( $settings, $method, $path, $body = null ) {
		$token = isset( $settings['token'] ) ? trim( (string) $settings['token'] ) : '';
		if ( '' === $token ) {
			return new WP_Error( 'hub_geliver', __( 'API token gerekli.', 'hub-entegrasyon' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::HOST . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( $code < 200 || $code >= 300 || ( isset( $data['result'] ) && false === $data['result'] ) ) {
			$message = '';
			if ( ! empty( $data['additionalMessage'] ) && is_string( $data['additionalMessage'] ) ) {
				$message = $data['additionalMessage'];
			} elseif ( ! empty( $data['message'] ) && is_string( $data['message'] ) ) {
				$message = $data['message'];
			}
			if ( '' === $message ) {
				$message = sprintf( __( 'Geliver yanıtı %d.', 'hub-entegrasyon' ), $code );
			}
			return new WP_Error( 'hub_geliver', $message );
		}
		if ( isset( $data['data'] ) && is_array( $data['data'] ) && ! isset( $data['totalPages'] ) ) {
			return $data['data'];
		}
		return $data;
	}
}
