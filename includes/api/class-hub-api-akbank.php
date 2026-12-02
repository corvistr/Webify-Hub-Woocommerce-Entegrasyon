<?php
/**
 * Akbank Sanal POS — 3D Pay Hosting + Payment API.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Akbank
 */
class Hub_API_Akbank {

	const HOSTING_TEST = 'https://virtualpospaymentgatewaypre.akbank.com/payhosting';
	const HOSTING_LIVE = 'https://virtualpospaymentgateway.akbank.com/payhosting';
	const API_TEST     = 'https://apipre.akbank.com/api/v1/payment/virtualpos/transaction/process';
	const API_LIVE     = 'https://api.akbank.com/api/v1/payment/virtualpos/transaction/process';

	/**
	 * Hosting URL.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function hosting_url( $settings ) {
		return self::is_live( $settings ) ? self::HOSTING_LIVE : self::HOSTING_TEST;
	}

	/**
	 * Payment API URL.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function api_url( $settings ) {
		return self::is_live( $settings ) ? self::API_LIVE : self::API_TEST;
	}

	/**
	 * Live?
	 *
	 * @param array $settings Settings.
	 * @return bool
	 */
	public static function is_live( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' );
	}

	/**
	 * Credential test via query.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['merchant_safe_id'] ) || empty( $settings['terminal_safe_id'] ) || empty( $settings['secret_key'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Güvenli işyeri numarası, güvenli terminal numarası ve güvenlik anahtarı gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}

		$res = self::query( $settings, wp_generate_uuid4() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = self::code( $res );
		if ( in_array( $code, array( 'VPS-1039', 'VPS-1040', 'VPS-1002', 'VPS-1003', 'VPS-2150', 'VPS-2151' ), true ) ) {
			return new WP_Error( 'hub_ak', self::error_message( $res ), array( 'status' => 400 ) );
		}

		return array(
			'message' => __( 'Akbank bağlantısı doğrulandı (sorgu yanıt verdi).', 'hub-entegrasyon' ),
		);
	}

	/**
	 * 3D Pay Hosting form fields.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $ok_url Success URL.
	 * @param string   $fail_url Fail URL.
	 * @return array<string,string>
	 */
	public static function hosting_fields( $settings, $order, $ok_url, $fail_url ) {
		$order_id = (string) $order->get_meta( '_hub_ak_order_id' );
		if ( ! $order_id ) {
			$order_id = wp_generate_uuid4();
			$order->update_meta_data( '_hub_ak_order_id', $order_id );
		}
		$order->update_meta_data( '_hub_ak_amount', self::amount( $order->get_total() ) );
		$order->save();

		$fields = array(
			'paymentModel'       => '3D_PAY_HOSTING',
			'txnCode'            => $settings['txn_code'] ?: '3000',
			'merchantSafeId'     => $settings['merchant_safe_id'],
			'terminalSafeId'     => $settings['terminal_safe_id'],
			'orderId'            => $order_id,
			'lang'               => 'TR',
			'amount'             => self::amount( $order->get_total() ),
			'ccbRewardAmount'    => '0.00',
			'pcbRewardAmount'    => '0.00',
			'xcbRewardAmount'    => '0.00',
			'currencyCode'       => (string) self::currency( $order->get_currency() ),
			'installCount'       => (string) max( 1, absint( $settings['install_count'] ?? 1 ) ),
			'okUrl'              => $ok_url,
			'failUrl'            => $fail_url,
			'emailAddress'       => $order->get_billing_email(),
			'randomNumber'       => self::random_number(),
			'requestDateTime'    => self::now(),
		);

		$fields['hash'] = self::hmac( self::hosting_plain( $fields ), $settings['secret_key'] );
		return $fields;
	}

	/**
	 * Hosting request hash payload.
	 *
	 * @param array $f Fields.
	 * @return string
	 */
	public static function hosting_plain( $f ) {
		$keys = array(
			'paymentModel',
			'txnCode',
			'merchantSafeId',
			'terminalSafeId',
			'orderId',
			'lang',
			'amount',
			'ccbRewardAmount',
			'pcbRewardAmount',
			'xcbRewardAmount',
			'currencyCode',
			'installCount',
			'okUrl',
			'failUrl',
			'emailAddress',
			'mobilePhone',
			'homePhone',
			'workPhone',
			'subMerchantId',
			'randomNumber',
			'requestDateTime',
			'b2bIdentityNumber',
			'merchantData',
			'merchantBranchNo',
			'mobileEci',
			'walletProgramData',
			'mobileAssignedId',
			'mobileDeviceType',
		);
		$out = '';
		foreach ( $keys as $key ) {
			$out .= isset( $f[ $key ] ) ? (string) $f[ $key ] : '';
		}
		return $out;
	}

	/**
	 * Verify callback hashParams.
	 *
	 * @param array  $posted Callback.
	 * @param string $secret Secret.
	 * @return bool
	 */
	public static function verify_response_hash( $posted, $secret ) {
		if ( '' === (string) $secret ) {
			return false;
		}
		$p     = array_change_key_case( $posted, CASE_LOWER );
		$given = $p['hash'] ?? '';
		$params = $p['hashparams'] ?? '';
		if ( ! $given || ! $params ) {
			return false;
		}
		// A '+' in a form value can arrive as a space.
		$names = array_map( 'strtolower', array_filter( preg_split( '/[+\s]+/', (string) $params ) ) );
		if ( count( $names ) !== count( array_unique( $names ) ) || ! in_array( 'orderid', $names, true ) || ! in_array( 'responsecode', $names, true ) ) {
			return false;
		}
		$plain = '';
		foreach ( $names as $name ) {
			$plain .= $p[ $name ] ?? '';
		}
		return hash_equals( self::hmac( $plain, $secret ), $given );
	}

	/**
	 * Query by order id.
	 *
	 * @param array  $settings Settings.
	 * @param string $order_id Bank order id.
	 * @return array|WP_Error
	 */
	public static function query( $settings, $order_id ) {
		return self::process(
			$settings,
			array(
				'version'         => '1.00',
				'txnCode'         => '1010',
				'requestDateTime' => self::now(),
				'randomNumber'    => self::random_number(),
				'terminal'        => self::terminal( $settings ),
				'order'           => array( 'orderId' => $order_id ),
			)
		);
	}

	/**
	 * Refund.
	 *
	 * @param array  $settings Settings.
	 * @param string $order_id Bank order id.
	 * @param string $amount Amount.
	 * @param string $currency Currency.
	 * @return array|WP_Error
	 */
	public static function refund( $settings, $order_id, $amount, $currency = 'TRY' ) {
		return self::process(
			$settings,
			array(
				'version'         => '1.00',
				'txnCode'         => '1002',
				'requestDateTime' => self::now(),
				'randomNumber'    => self::random_number(),
				'terminal'        => self::terminal( $settings ),
				'order'           => array( 'orderId' => $order_id ),
				'transaction'     => array(
					'amount'       => self::amount( $amount ),
					'currencyCode' => self::currency( $currency ),
				),
			)
		);
	}

	/**
	 * Void (same batch).
	 *
	 * @param array  $settings Settings.
	 * @param string $order_id Bank order id.
	 * @return array|WP_Error
	 */
	public static function void( $settings, $order_id ) {
		return self::process(
			$settings,
			array(
				'version'         => '1.00',
				'txnCode'         => '1003',
				'requestDateTime' => self::now(),
				'randomNumber'    => self::random_number(),
				'terminal'        => self::terminal( $settings ),
				'order'           => array( 'orderId' => $order_id ),
			)
		);
	}

	/**
	 * Approved hosting/API response?
	 *
	 * @param array $res Response.
	 * @return bool
	 */
	public static function ok( $res ) {
		return 'VPS-0000' === self::code( $res );
	}

	/**
	 * Query list has successful sale.
	 *
	 * @param array $res Query.
	 * @return bool
	 */
	public static function query_approved( $res ) {
		foreach ( ( $res['txnDetailList'] ?? array() ) as $row ) {
			$code   = $row['responseCode'] ?? '';
			$status = $row['txnStatus'] ?? '';
			$type   = (string) ( $row['txnCode'] ?? '' );
			if ( 'VPS-0000' === $code && 'N' === $status && ! in_array( $type, array( '1002', '1003' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Response code.
	 *
	 * @param array $res Response.
	 * @return string
	 */
	public static function code( $res ) {
		return (string) ( $res['responseCode'] ?? $res['errorCode'] ?? '' );
	}

	/**
	 * Error text.
	 *
	 * @param array $res Response.
	 * @return string
	 */
	public static function error_message( $res ) {
		$msg = $res['responseMessage'] ?? $res['errorMessage'] ?? $res['hostMessage'] ?? '';
		$code = self::code( $res );
		if ( $code && $msg ) {
			return $code . ': ' . $msg;
		}
		return $msg ? (string) $msg : __( 'Akbank işlemi başarısız.', 'hub-entegrasyon' );
	}

	/**
	 * Amount 2 decimals.
	 *
	 * @param float|string $amount Amount.
	 * @return string
	 */
	public static function amount( $amount ) {
		return number_format( (float) $amount, 2, '.', '' );
	}

	/**
	 * Numeric currency.
	 *
	 * @param string $currency WC currency.
	 * @return int
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => 949,
			'TL'  => 949,
			'EUR' => 978,
			'USD' => 840,
		);
		return $map[ strtoupper( (string) $currency ) ] ?? 949;
	}

	/**
	 * HMAC-SHA512 Base64.
	 *
	 * @param string $plain Plain.
	 * @param string $secret Secret.
	 * @return string
	 */
	public static function hmac( $plain, $secret ) {
		return base64_encode( hash_hmac( 'sha512', $plain, $secret, true ) );
	}

	/**
	 * 128 hex random.
	 *
	 * @return string
	 */
	public static function random_number() {
		return strtoupper( bin2hex( random_bytes( 64 ) ) );
	}

	/**
	 * Request timestamp.
	 *
	 * @return string
	 */
	public static function now() {
		$dt = DateTime::createFromFormat( 'U.u', sprintf( '%.3F', microtime( true ) ) );
		if ( ! $dt ) {
			return gmdate( 'Y-m-d\TH:i:s.000' );
		}
		$dt->setTimezone( wp_timezone() );
		return $dt->format( 'Y-m-d\TH:i:s.v' );
	}

	/**
	 * Terminal block.
	 *
	 * @param array $settings Settings.
	 * @return array
	 */
	protected static function terminal( $settings ) {
		return array(
			'merchantSafeId' => $settings['merchant_safe_id'],
			'terminalSafeId' => $settings['terminal_safe_id'],
		);
	}

	/**
	 * JSON Payment API.
	 *
	 * @param array $settings Settings.
	 * @param array $payload Payload.
	 * @return array|WP_Error
	 */
	protected static function process( $settings, $payload ) {
		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( ! $json ) {
			return new WP_Error( 'hub_ak', __( 'JSON oluşturulamadı.', 'hub-entegrasyon' ) );
		}

		$response = wp_remote_post(
			self::api_url( $settings ),
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
					'auth-hash'    => self::hmac( $json, $settings['secret_key'] ),
				),
				'body'    => $json,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $code ) {
			return new WP_Error(
				'hub_ak',
				__( 'Akbank 401 — güvenlik anahtarı veya hash hatalı. Güvenli işyeri / terminal numarası ile güvenlik anahtarının aynı işyerine ait olduğundan emin olun.', 'hub-entegrasyon' ),
				array( 'status' => 401 )
			);
		}

		$json_res = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json_res ) ) {
			return new WP_Error( 'hub_ak', __( 'Akbank JSON yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		return $json_res;
	}
}
