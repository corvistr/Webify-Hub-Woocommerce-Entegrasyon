<?php
/**
 * PayTR iFrame API.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Paytr
 */
class Hub_API_Paytr {

	const TOKEN_URL  = 'https://www.paytr.com/odeme/api/get-token';
	const IFRAME_URL = 'https://www.paytr.com/odeme/guvenli/';
	const DIRECT_URL = 'https://www.paytr.com/odeme';
	const REFUND_URL = 'https://www.paytr.com/odeme/iade';

	/**
	 * Credentials present.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['merchant_id'] ) || empty( $settings['merchant_key'] ) || empty( $settings['merchant_salt'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Üye işyeri numarası, mağaza parolası ve gizli anahtar gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		return array( 'message' => __( 'PayTR kimlik bilgileri kayıtlı. Bildirim adresini mağaza paneline yazın.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create iframe token.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $oid Merchant oid.
	 * @param string   $ok_url Ok URL.
	 * @param string   $fail_url Fail URL.
	 * @return array|WP_Error
	 */
	public static function token( $settings, $order, $oid, $ok_url, $fail_url ) {
		if ( empty( $settings['merchant_id'] ) || empty( $settings['merchant_key'] ) || empty( $settings['merchant_salt'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'PayTR kimlik bilgileri eksik.', 'hub-entegrasyon' ) );
		}

		$email    = $order->get_billing_email() ? $order->get_billing_email() : get_option( 'admin_email' );
		$amount   = (string) (int) round( (float) $order->get_total() * 100 );
		$basket   = base64_encode(
			wp_json_encode(
				array(
					array( 'Siparis ' . $order->get_order_number(), self::money( $order->get_total() ), 1 ),
				)
			)
		);
		$test     = 'live' === ( $settings['environment'] ?? 'test' ) ? '0' : '1';
		$currency = self::currency( $order->get_currency() );
		$ip       = $order->get_customer_ip_address() ? $order->get_customer_ip_address() : '127.0.0.1';
		$user     = $settings['merchant_id'];
		$plain    = $user . $ip . $oid . $email . $amount . $basket . '0' . '0' . $currency . $test . $settings['merchant_salt'];
		$token    = base64_encode( hash_hmac( 'sha256', $plain, $settings['merchant_key'], true ) );

		$body = array(
			'merchant_id'       => $user,
			'user_ip'           => $ip,
			'merchant_oid'      => $oid,
			'email'             => $email,
			'payment_amount'    => $amount,
			'paytr_token'       => $token,
			'user_basket'       => $basket,
			'debug_on'          => $test,
			'no_installment'    => '0',
			'max_installment'   => '0',
			'user_name'         => trim( $order->get_formatted_billing_full_name() ),
			'user_address'      => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_city() ),
			'user_phone'        => $order->get_billing_phone(),
			'merchant_ok_url'   => $ok_url,
			'merchant_fail_url' => $fail_url,
			'timeout_limit'     => '30',
			'currency'          => $currency,
			'test_mode'         => $test,
			'lang'              => 'tr',
		);

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 45,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) || ( $json['status'] ?? '' ) !== 'success' || empty( $json['token'] ) ) {
			return new WP_Error( 'hub_paytr', $json['reason'] ?? __( 'PayTR token alınamadı.', 'hub-entegrasyon' ) );
		}
		return array(
			'token' => $json['token'],
			'url'   => self::IFRAME_URL . $json['token'],
		);
	}

	/**
	 * Direkt API hidden fields. Card inputs stay on the browser form.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $oid Merchant oid.
	 * @param string   $ok_url Ok URL.
	 * @param string   $fail_url Fail URL.
	 * @param string   $non_3d 0 = 3D Pay, 1 = NonSecure.
	 * @return array|WP_Error
	 */
	public static function direct_fields( $settings, $order, $oid, $ok_url, $fail_url, $non_3d = '0' ) {
		if ( empty( $settings['merchant_id'] ) || empty( $settings['merchant_key'] ) || empty( $settings['merchant_salt'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'PayTR kimlik bilgileri eksik.', 'hub-entegrasyon' ) );
		}

		$email     = $order->get_billing_email() ? $order->get_billing_email() : get_option( 'admin_email' );
		$amount    = self::money( $order->get_total() );
		$basket    = base64_encode(
			wp_json_encode(
				array(
					array( 'Siparis ' . $order->get_order_number(), $amount, 1 ),
				)
			)
		);
		$test      = 'live' === ( $settings['environment'] ?? 'test' ) ? '0' : '1';
		$currency  = self::currency( $order->get_currency() );
		$ip        = $order->get_customer_ip_address() ? $order->get_customer_ip_address() : '127.0.0.1';
		$type      = 'card';
		$install   = '0';
		$non_3d    = '1' === (string) $non_3d ? '1' : '0';
		$plain     = $settings['merchant_id'] . $ip . $oid . $email . $amount . $type . $install . $currency . $test . $non_3d . $settings['merchant_salt'];
		$token     = base64_encode( hash_hmac( 'sha256', $plain, $settings['merchant_key'], true ) );

		return array(
			'merchant_id'      => $settings['merchant_id'],
			'user_ip'          => $ip,
			'merchant_oid'     => $oid,
			'email'            => $email,
			'payment_type'     => $type,
			'payment_amount'   => $amount,
			'installment_count'=> $install,
			'currency'         => $currency,
			'test_mode'        => $test,
			'non_3d'           => $non_3d,
			'merchant_ok_url'  => $ok_url,
			'merchant_fail_url'=> $fail_url,
			'user_name'        => trim( $order->get_formatted_billing_full_name() ),
			'user_address'     => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_city() ),
			'user_phone'       => $order->get_billing_phone(),
			'user_basket'      => $basket,
			'debug_on'         => $test,
			'client_lang'      => 'tr',
			'paytr_token'      => $token,
		);
	}

	/**
	 * Notification hash.
	 *
	 * @param array  $data Posted.
	 * @param string $key Merchant key.
	 * @param string $salt Merchant salt.
	 * @return bool
	 */
	public static function verify( $data, $key, $salt ) {
		$hash = str_replace( ' ', '+', (string) ( $data['hash'] ?? '' ) );
		$plain = ( $data['merchant_oid'] ?? '' ) . $salt . ( $data['status'] ?? '' ) . ( $data['total_amount'] ?? '' );
		$calc  = base64_encode( hash_hmac( 'sha256', $plain, $key, true ) );
		return hash_equals( $calc, $hash );
	}

	/**
	 * Refund.
	 *
	 * @param array  $settings Settings.
	 * @param string $oid Merchant oid.
	 * @param float  $amount Amount.
	 * @return array|WP_Error
	 */
	public static function refund( $settings, $oid, $amount ) {
		$return = self::money( $amount );
		$plain  = $settings['merchant_id'] . $oid . $return . $settings['merchant_salt'];
		$token  = base64_encode( hash_hmac( 'sha256', $plain, $settings['merchant_key'], true ) );
		$response = wp_remote_post(
			self::REFUND_URL,
			array(
				'timeout' => 45,
				'body'    => array(
					'merchant_id'  => $settings['merchant_id'],
					'merchant_oid' => $oid,
					'return_amount'=> $return,
					'paytr_token'  => $token,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) || ( $json['status'] ?? '' ) !== 'success' ) {
			return new WP_Error( 'hub_paytr', $json['err_msg'] ?? __( 'PayTR iade reddedildi.', 'hub-entegrasyon' ) );
		}
		return $json;
	}

	/**
	 * TL amount.
	 *
	 * @param float|string $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		return number_format( (float) $amount, 2, '.', '' );
	}

	/**
	 * PayTR currency.
	 *
	 * @param string $currency WC currency.
	 * @return string
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => 'TL',
			'TL'  => 'TL',
			'USD' => 'USD',
			'EUR' => 'EUR',
			'GBP' => 'GBP',
		);
		return $map[ strtoupper( $currency ) ] ?? 'TL';
	}
}
