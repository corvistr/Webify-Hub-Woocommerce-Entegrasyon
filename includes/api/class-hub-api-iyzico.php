<?php
/**
 * iyzico Checkout Form (3D Host).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Iyzico
 */
class Hub_API_Iyzico {

	const PATH_INIT   = '/payment/iyzipos/checkoutform/initialize/auth/ecom';
	const PATH_DETAIL = '/payment/iyzipos/checkoutform/auth/ecom/detail';
	const PATH_REFUND = '/payment/refund';
	const PATH_CANCEL = '/payment/cancel';

	/**
	 * Credentials present.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['api_key'] ) || empty( $settings['secret_key'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'API anahtarı ve güvenlik anahtarı gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		return array( 'message' => __( 'iyzico kimlik bilgileri kayıtlı. Ödeme checkout’ta doğrulanır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Start Checkout Form. Returns payment page URL.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $callback Callback URL.
	 * @param string   $conversation Conversation id.
	 * @return array|WP_Error
	 */
	public static function initialize( $settings, $order, $callback, $conversation ) {
		$price = self::money( $order->get_total() );
		$buyer = self::buyer( $order );
		$body  = array(
			'locale'         => 'tr',
			'conversationId' => $conversation,
			'price'          => $price,
			'paidPrice'      => $price,
			'currency'       => self::currency( $order->get_currency() ),
			'basketId'       => $conversation,
			'paymentGroup'   => 'PRODUCT',
			'callbackUrl'    => $callback,
			'buyer'          => $buyer,
			'shippingAddress'=> self::address( $order, false ),
			'billingAddress' => self::address( $order, true ),
			'basketItems'    => array(
				array(
					'id'        => $conversation,
					'name'      => 'Siparis ' . $order->get_order_number(),
					'category1' => 'Genel',
					'itemType'  => 'PHYSICAL',
					'price'     => $price,
				),
			),
		);

		$res = self::post( $settings, self::PATH_INIT, $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ( $res['status'] ?? '' ) !== 'success' || empty( $res['paymentPageUrl'] ) ) {
			return new WP_Error( 'hub_iyzico', $res['errorMessage'] ?? __( 'iyzico ödeme sayfası açılamadı.', 'hub-entegrasyon' ) );
		}
		return $res;
	}

	/**
	 * Retrieve payment by token.
	 *
	 * @param array  $settings Settings.
	 * @param string $token Token.
	 * @param string $conversation Conversation id.
	 * @return array|WP_Error
	 */
	public static function retrieve( $settings, $token, $conversation ) {
		return self::post(
			$settings,
			self::PATH_DETAIL,
			array(
				'locale'         => 'tr',
				'conversationId' => $conversation,
				'token'          => $token,
			)
		);
	}

	/**
	 * Paid?
	 *
	 * @param array $res Retrieve response.
	 * @return bool
	 */
	public static function paid( $res ) {
		return ( $res['status'] ?? '' ) === 'success' && ( $res['paymentStatus'] ?? '' ) === 'SUCCESS';
	}

	/**
	 * The retrieved payment belongs to this order.
	 *
	 * @param array    $res   Retrieve response.
	 * @param WC_Order $order Order.
	 * @param string   $conv  Basket id sent at start.
	 * @return bool
	 */
	public static function matches( $res, $order, $conv ) {
		return (string) ( $res['basketId'] ?? '' ) === (string) $conv
			&& (float) ( $res['price'] ?? 0 ) + 0.009 >= (float) $order->get_total()
			&& strtoupper( (string) ( $res['currency'] ?? '' ) ) === self::currency( $order->get_currency() );
	}

	/**
	 * Full cancel, then refund.
	 *
	 * @param array  $settings Settings.
	 * @param string $payment_id Payment id.
	 * @param string $txn_id Transaction id.
	 * @param float  $amount Amount.
	 * @param string $currency Currency.
	 * @param bool   $full Full amount.
	 * @return array|WP_Error
	 */
	public static function refund( $settings, $payment_id, $txn_id, $amount, $currency, $full ) {
		$ip = self::ip();
		if ( $full && $payment_id ) {
			$cancel = self::post(
				$settings,
				self::PATH_CANCEL,
				array(
					'locale'         => 'tr',
					'conversationId' => $payment_id,
					'paymentId'      => $payment_id,
					'ip'             => $ip,
				)
			);
			if ( ! is_wp_error( $cancel ) && ( $cancel['status'] ?? '' ) === 'success' ) {
				return $cancel;
			}
		}

		if ( ! $txn_id ) {
			return new WP_Error( 'hub_iyzico', __( 'İade için işlem numarası yok.', 'hub-entegrasyon' ) );
		}

		$res = self::post(
			$settings,
			self::PATH_REFUND,
			array(
				'locale'               => 'tr',
				'conversationId'       => $txn_id,
				'paymentTransactionId' => $txn_id,
				'price'                => self::money( $amount ),
				'currency'             => self::currency( $currency ),
				'ip'                   => $ip,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ( $res['status'] ?? '' ) !== 'success' ) {
			return new WP_Error( 'hub_iyzico', $res['errorMessage'] ?? __( 'iyzico iade reddedildi.', 'hub-entegrasyon' ) );
		}
		return $res;
	}

	/**
	 * Signed POST.
	 *
	 * @param array  $settings Settings.
	 * @param string $path URI path.
	 * @param array  $payload Body.
	 * @return array|WP_Error
	 */
	public static function post( $settings, $path, $payload ) {
		if ( empty( $settings['api_key'] ) || empty( $settings['secret_key'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'API anahtarı ve güvenlik anahtarı gerekli.', 'hub-entegrasyon' ) );
		}

		$body = wp_json_encode( $payload );
		$rnd  = (string) wp_generate_password( 12, false );
		$sign = bin2hex( hash_hmac( 'sha256', $rnd . $path . $body, $settings['secret_key'], true ) );
		$auth = base64_encode( 'apiKey:' . $settings['api_key'] . '&randomKey:' . $rnd . '&signature:' . $sign );
		$base = ( 'live' === ( $settings['environment'] ?? 'test' ) ) ? 'https://api.iyzipay.com' : 'https://sandbox-api.iyzipay.com';

		$response = wp_remote_post(
			$base . $path,
			array(
				'timeout' => 45,
				'headers' => array(
					'Authorization' => 'IYZWSv2 ' . $auth,
					'x-iyzi-rnd'    => $rnd,
					'Content-Type'  => 'application/json',
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'hub_iyzico', __( 'iyzico yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		return $json;
	}

	/**
	 * Money string.
	 *
	 * @param float|string $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		return number_format( (float) $amount, 2, '.', '' );
	}

	/**
	 * iyzico currency.
	 *
	 * @param string $currency WC currency.
	 * @return string
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => 'TRY',
			'TL'  => 'TRY',
			'USD' => 'USD',
			'EUR' => 'EUR',
			'GBP' => 'GBP',
		);
		return $map[ strtoupper( $currency ) ] ?? 'TRY';
	}

	/**
	 * Buyer block.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	protected static function buyer( $order ) {
		$phone = preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );
		$phone = '+90' . substr( $phone ? $phone : '5555555555', -10 );
		$name     = $order->get_billing_first_name() ? $order->get_billing_first_name() : 'Ad';
		$last     = $order->get_billing_last_name() ? $order->get_billing_last_name() : 'Soyad';
		$customer = (int) $order->get_customer_id();
		return array(
			'id'                  => $customer ? (string) $customer : (string) $order->get_id(),
			'name'                => $name,
			'surname'             => $last,
			'gsmNumber'           => $phone,
			'email'               => $order->get_billing_email() ? $order->get_billing_email() : get_option( 'admin_email' ),
			'identityNumber'      => '11111111111',
			'registrationAddress' => self::line( $order ),
			'ip'                  => $order->get_customer_ip_address() ? $order->get_customer_ip_address() : self::ip(),
			'city'                => $order->get_billing_city() ? $order->get_billing_city() : 'Istanbul',
			'country'             => $order->get_billing_country() ? $order->get_billing_country() : 'Turkey',
		);
	}

	/**
	 * Address block.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $billing Billing.
	 * @return array
	 */
	protected static function address( $order, $billing ) {
		$city = $billing ? $order->get_billing_city() : $order->get_shipping_city();
		$name = trim( ( $billing ? $order->get_formatted_billing_full_name() : $order->get_formatted_shipping_full_name() ) );
		return array(
			'contactName' => $name ? $name : 'Alici',
			'city'        => $city ? $city : 'Istanbul',
			'country'     => 'Turkey',
			'address'     => self::line( $order ),
		);
	}

	/**
	 * Address line.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function line( $order ) {
		$line = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		return $line ? $line : 'Adres';
	}

	/**
	 * Server IP.
	 *
	 * @return string
	 */
	protected static function ip() {
		if ( class_exists( 'WC_Geolocation' ) ) {
			$ip = WC_Geolocation::get_ip_address();
			if ( $ip ) {
				return $ip;
			}
		}
		return '127.0.0.1';
	}
}
