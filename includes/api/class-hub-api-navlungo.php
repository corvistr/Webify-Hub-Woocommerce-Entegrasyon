<?php
/**
 * Navlungo Domestic API v2.1.
 *
 * @package Hub_Entegrasyon
 * @link https://domestic-docs.navlungo.com/v2-1
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Navlungo
 */
class Hub_API_Navlungo {

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	private static function host( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' )
			? 'https://domestic-api.navlungo.com/v2.1/'
			: 'https://domestic-api-qa.navlungo.com/v2.1/';
	}

	/**
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		$token = self::token( $settings, true );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		return array( 'message' => __( 'Navlungo oturumu açıldı.', 'hub-entegrasyon' ) );
	}

	/**
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'navlungo' );
		$address  = isset( $settings['sender_address_id'] ) ? absint( $settings['sender_address_id'] ) : 0;
		if ( $address < 1 ) {
			return new WP_Error( 'hub_navlungo', __( 'Gönderici adres kimliği gerekli.', 'hub-entegrasyon' ) );
		}
		$phone = self::phone( $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone() );
		if ( is_wp_error( $phone ) ) {
			return $phone;
		}
		$city     = trim( (string) Hub_Place::il( $order, 'shipping' ) );
		$district = trim( Hub_Place::ilce( $order, 'shipping' ) );
		$line     = trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() );
		if ( '' === $city || '' === trim( (string) $order->get_shipping_address_1() ) ) {
			return new WP_Error( 'hub_navlungo', __( 'Alıcı adresi ve ili gerekli.', 'hub-entegrasyon' ) );
		}
		if ( '' === $district ) {
			$district = $city;
		}
		$name = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
		if ( '' === $name ) {
			$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		}
		$carrier = isset( $settings['carrier_id'] ) ? absint( $settings['carrier_id'] ) : 1;
		if ( $carrier < 1 ) {
			$carrier = 1;
		}
		$post_type = isset( $settings['post_type'] ) ? absint( $settings['post_type'] ) : 2;
		if ( 1 !== $post_type ) {
			$post_type = 2;
		}
		$cod   = '';
		$price = '';
		if ( 'cod' === $order->get_payment_method() ) {
			$amount = (float) $order->get_total();
			if ( $amount <= 0 || $amount > 7000 ) {
				return new WP_Error( 'hub_navlungo', __( 'Kapıda nakit tutarı 0 ile 7.000 TL arasında olmalı.', 'hub-entegrasyon' ) );
			}
			$cod   = 1;
			$price = $amount;
		}
		$body = array(
			'platform' => 'woocommerce',
			'posts'    => array(
				array(
					'reference_id'     => (string) $order->get_order_number(),
					'carrier_id'       => $carrier,
					'post_type'        => $post_type,
					'cod_payment_type' => $cod,
					'sender'           => array(
						'addressId' => $address,
					),
					'recipient'        => array(
						'name'      => $name,
						'phone'     => $phone,
						'email'     => (string) $order->get_billing_email(),
						'address'   => $line,
						'country'   => 'tr',
						'city'      => $city,
						'district'  => $district,
						'post_code' => (string) $order->get_shipping_postcode(),
					),
					'post'             => array(
						'desi'          => self::desi( $order, $settings ),
						'package_count' => 1,
						'price'         => $price,
						'note'          => '',
					),
					'barcode_format'   => 'pdf-A5',
					'custom_data_1'    => (string) $order->get_id(),
				),
			),
		);
		$json = self::request( $settings, 'POST', 'post/create', $body );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$row = isset( $json['data'] ) ? $json['data'] : array();
		if ( isset( $row[0] ) && is_array( $row[0] ) ) {
			$row = $row[0];
		}
		$number = isset( $row['post_number'] ) ? (string) $row['post_number'] : '';
		if ( '' === $number ) {
			return new WP_Error( 'hub_navlungo', __( 'Navlungo gönderi numarası dönmedi.', 'hub-entegrasyon' ) );
		}
		$label = self::label( $settings, $number, isset( $row['barcode_url'] ) ? (string) $row['barcode_url'] : '' );
		$track = isset( $row['carrier_tracking_code'] ) ? (string) $row['carrier_tracking_code'] : '';
		if ( '' === $track ) {
			$track = $number;
		}
		return array(
			'tracking'   => $track,
			'reference'  => $number,
			'barcode'    => $number,
			'label'      => $label,
			'label_type' => '' !== $label ? 'pdf' : '',
		);
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $number   Post number.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $number ) {
		$number = rawurlencode( $number );
		$json   = self::request( $settings, 'GET', 'post/check/' . $number, null );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$data  = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : array();
		$label = isset( $data['carrier_name'] ) ? (string) $data['carrier_name'] : 'Navlungo';
		$lists = array( 'histories', 'status_history', 'actions', 'history' );
		foreach ( $lists as $key ) {
			if ( empty( $data[ $key ] ) || ! is_array( $data[ $key ] ) ) {
				continue;
			}
			$last = end( $data[ $key ] );
			if ( ! is_array( $last ) ) {
				continue;
			}
			if ( ! empty( $last['status'] ) && is_string( $last['status'] ) ) {
				$label = $last['status'];
			} elseif ( ! empty( $last['action'] ) && is_string( $last['action'] ) ) {
				$label = $last['action'];
			}
			break;
		}
		$fold = function_exists( 'mb_strtolower' ) ? mb_strtolower( $label, 'UTF-8' ) : strtolower( $label );
		$done = Hub_Place::delivered( $label );
		$code = isset( $data['carrier_tracking_code'] ) ? (string) $data['carrier_tracking_code'] : '';
		return array(
			'label'    => $label,
			'done'     => $done,
			'tracking' => $code,
		);
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $number   Post number.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $number ) {
		$json = self::request(
			$settings,
			'POST',
			'post/cancel',
			array(
				'post_number' => $number,
			)
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		return true;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $number   Post number.
	 * @param string $url      Barcode URL from create.
	 * @return string
	 */
	private static function label( $settings, $number, $url ) {
		$json = self::request(
			$settings,
			'POST',
			'barcode/getBarcode',
			array(
				'post_number'  => $number,
				'barcode_type' => 'pdf',
			)
		);
		if ( ! is_wp_error( $json ) ) {
			$data = isset( $json['data'] ) && is_array( $json['data'] ) ? $json['data'] : array();
			if ( ! empty( $data['barcode_pdf'] ) && is_string( $data['barcode_pdf'] ) ) {
				return $data['barcode_pdf'];
			}
			if ( ! empty( $data['barcode_url'] ) && is_string( $data['barcode_url'] ) ) {
				$url = $data['barcode_url'];
			}
		}
		if ( '' === $url ) {
			return '';
		}
		$res = wp_remote_get( $url, array( 'timeout' => 30 ) );
		if ( is_wp_error( $res ) ) {
			return '';
		}
		$body = wp_remote_retrieve_body( $res );
		if ( '' === $body || false === strpos( substr( $body, 0, 5 ), '%PDF' ) ) {
			return '';
		}
		return base64_encode( $body );
	}

	/**
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @return float
	 */
	private static function desi( $order, $settings ) {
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
		return $kg;
	}

	/**
	 * @param string $phone Phone.
	 * @return string|WP_Error
	 */
	private static function phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( 0 === strpos( $digits, '90' ) && strlen( $digits ) >= 12 ) {
			$digits = substr( $digits, 2 );
		}
		if ( 0 === strpos( $digits, '0' ) ) {
			$digits = substr( $digits, 1 );
		}
		if ( strlen( $digits ) < 10 ) {
			return new WP_Error( 'hub_navlungo', __( 'Alıcı cep telefonu gerekli.', 'hub-entegrasyon' ) );
		}
		$digits = substr( $digits, 0, 10 );
		return '+90 ' . substr( $digits, 0, 3 ) . ' ' . substr( $digits, 3, 3 ) . ' ' . substr( $digits, 6, 2 ) . ' ' . substr( $digits, 8, 2 );
	}

	/**
	 * @param array $settings Settings.
	 * @param bool  $fresh    Skip cache.
	 * @return string|WP_Error
	 */
	private static function token( $settings, $fresh = false ) {
		$user = isset( $settings['username'] ) ? trim( (string) $settings['username'] ) : '';
		$pass = isset( $settings['password'] ) ? (string) $settings['password'] : '';
		if ( '' === $user || '' === $pass ) {
			return new WP_Error( 'hub_navlungo', __( 'API kullanıcı adı ve şifre gerekli.', 'hub-entegrasyon' ) );
		}
		$key = 'hub_navlungo_' . md5( self::host( $settings ) . '|' . $user );
		if ( ! $fresh ) {
			$cached = get_transient( $key );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}
		$res = wp_remote_post(
			self::host( $settings ) . 'auth/api',
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'username' => $user,
						'password' => $pass,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$token = isset( $data['data']['access_token'] ) ? (string) $data['data']['access_token'] : '';
		if ( '' === $token || ( isset( $data['status'] ) && false === $data['status'] ) ) {
			return new WP_Error( 'hub_navlungo', self::message( $data, (int) wp_remote_retrieve_response_code( $res ) ) );
		}
		set_transient( $key, $token, 7 * HOUR_IN_SECONDS );
		return $token;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $method   Method.
	 * @param string $path     Path.
	 * @param array|null $body Body.
	 * @return array|WP_Error
	 */
	private static function request( $settings, $method, $path, $body ) {
		$token = self::token( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'X-localization' => 'tr',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::host( $settings ) . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 401 === $code ) {
			delete_transient( 'hub_navlungo_' . md5( self::host( $settings ) . '|' . trim( (string) ( $settings['username'] ?? '' ) ) ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( $code < 200 || $code >= 300 || ( isset( $data['status'] ) && false === $data['status'] ) ) {
			return new WP_Error( 'hub_navlungo', self::message( $data, $code ) );
		}
		return $data;
	}

	/**
	 * @param array $data Data.
	 * @param int   $code HTTP code.
	 * @return string
	 */
	private static function message( $data, $code ) {
		if ( ! empty( $data['message'] ) && is_string( $data['message'] ) && 'Doğrulama Hatası' !== $data['message'] ) {
			return $data['message'];
		}
		if ( ! empty( $data['error'] ) && is_array( $data['error'] ) ) {
			$bits = array();
			foreach ( $data['error'] as $rows ) {
				if ( is_array( $rows ) ) {
					foreach ( $rows as $row ) {
						if ( is_string( $row ) && '' !== $row ) {
							$bits[] = $row;
						}
					}
				} elseif ( is_string( $rows ) && '' !== $rows ) {
					$bits[] = $rows;
				}
			}
			if ( $bits ) {
				return implode( ' ', $bits );
			}
		}
		if ( ! empty( $data['message'] ) && is_string( $data['message'] ) ) {
			return $data['message'];
		}
		return sprintf( __( 'Navlungo yanıtı %d.', 'hub-entegrasyon' ), $code );
	}
}
