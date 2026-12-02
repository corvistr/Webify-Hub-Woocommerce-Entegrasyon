<?php
/**
 * Tosla 3D Host.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Tosla
 */
class Hub_API_Tosla {

	const API_TEST  = 'https://prepentegrasyon.tosla.com/api/Payment';
	const API_LIVE  = 'https://entegrasyon.tosla.com/api/Payment';
	const HOST_TEST = 'https://prepentegrasyon.tosla.com/api/Payment/threeDSecure';
	const HOST_LIVE = 'https://entegrasyon.tosla.com/api/Payment/threeDSecure';

	/**
	 * Credentials present.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['merchant_id'] ) || empty( $settings['api_user'] ) || empty( $settings['api_password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Üye işyeri numarası, API kullanıcısı ve API şifresi gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		return array( 'message' => __( 'Tosla kimlik bilgileri kayıtlı. Ödeme checkout’ta doğrulanır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Open 3D session and return redirect URL.
	 *
	 * @param array  $settings Settings.
	 * @param string $oid Order id.
	 * @param float  $amount Amount.
	 * @param string $currency Currency.
	 * @param string $callback Callback.
	 * @return array|WP_Error
	 */
	public static function start( $settings, $oid, $amount, $currency, $callback ) {
		$body = self::signed(
			$settings,
			array(
				'callbackUrl'      => $callback,
				'orderId'          => $oid,
				'amount'           => self::kurus( $amount ),
				'currency'         => self::currency( $currency ),
				'installmentCount' => 0,
			)
		);
		$res  = self::post( self::api( $settings ) . '/threeDPayment', $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( (int) ( $res['Code'] ?? -1 ) !== 0 || empty( $res['ThreeDSessionId'] ) ) {
			return new WP_Error( 'hub_tosla', $res['Message'] ?? __( 'Tosla oturumu açılamadı.', 'hub-entegrasyon' ) );
		}
		return array(
			'url' => self::host( $settings ) . '/' . $res['ThreeDSessionId'],
		);
	}

	/**
	 * Callback hash.
	 *
	 * @param array $data Posted.
	 * @param array $settings Settings.
	 * @return bool
	 */
	public static function verify( $data, $settings ) {
		if ( empty( $data['Hash'] ) || empty( $data['HashParameters'] ) || '' === (string) $settings['api_password'] ) {
			return false;
		}
		// The browser names the signed fields, so the decisive ones must be there in bank order.
		$names = explode( ',', (string) $data['HashParameters'] );
		if ( array_slice( $names, 0, 5 ) !== array( 'ClientId', 'ApiUser', 'OrderId', 'MdStatus', 'BankResponseCode' )
			|| ! in_array( 'RequestStatus', $names, true )
			|| count( $names ) !== count( array_unique( $names ) ) ) {
			return false;
		}
		$data['ClientId'] = $settings['merchant_id'];
		$data['ApiUser']  = $settings['api_user'];
		$plain            = (string) $settings['api_password'];
		foreach ( $names as $key ) {
			$plain .= isset( $data[ $key ] ) ? (string) $data[ $key ] : '';
		}
		$calc = base64_encode( hash( 'sha512', $plain, true ) );
		return hash_equals( $calc, str_replace( ' ', '+', (string) $data['Hash'] ) );
	}

	/**
	 * Callback approved.
	 *
	 * @param array $data Posted.
	 * @return bool
	 */
	public static function approved( $data ) {
		$md = (string) ( $data['MdStatus'] ?? '' );
		return '1' === (string) ( $data['RequestStatus'] ?? '' )
			&& '00' === (string) ( $data['BankResponseCode'] ?? '' )
			&& in_array( $md, array( '1', '2', '3', '4' ), true );
	}

	/**
	 * Void then refund.
	 *
	 * @param array  $settings Settings.
	 * @param string $oid Order id.
	 * @param float  $amount Amount.
	 * @param bool   $full Full.
	 * @return array|WP_Error
	 */
	public static function refund( $settings, $oid, $amount, $full ) {
		if ( $full ) {
			$void = self::post( self::api( $settings ) . '/void', self::signed( $settings, array( 'orderId' => $oid ) ) );
			if ( ! is_wp_error( $void ) && (int) ( $void['Code'] ?? -1 ) === 0 ) {
				return $void;
			}
		}
		$res = self::post(
			self::api( $settings ) . '/refund',
			self::signed(
				$settings,
				array(
					'orderId' => $oid,
					'amount'  => self::kurus( $amount ),
				)
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( (int) ( $res['Code'] ?? -1 ) !== 0 ) {
			return new WP_Error( 'hub_tosla', $res['Message'] ?? __( 'Tosla iade reddedildi.', 'hub-entegrasyon' ) );
		}
		return $res;
	}

	/**
	 * Add account fields and hash.
	 *
	 * @param array $settings Settings.
	 * @param array $extra Extra.
	 * @return array
	 */
	protected static function signed( $settings, $extra ) {
		$rnd  = wp_generate_password( 16, false );
		$span = ( new DateTime( 'now', new DateTimeZone( 'Europe/Istanbul' ) ) )->format( 'YmdHis' );
		$body = array_merge(
			array(
				'clientId' => $settings['merchant_id'],
				'apiUser'  => $settings['api_user'],
				'rnd'      => $rnd,
				'timeSpan' => $span,
			),
			$extra
		);
		$plain = $settings['api_password'] . $body['clientId'] . $body['apiUser'] . $body['rnd'] . $body['timeSpan'];
		$body['hash'] = base64_encode( hash( 'sha512', $plain, true ) );
		return $body;
	}

	/**
	 * JSON POST.
	 *
	 * @param string $url URL.
	 * @param array  $body Body.
	 * @return array|WP_Error
	 */
	protected static function post( $url, $body ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 45,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'hub_tosla', __( 'Tosla yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		return $json;
	}

	/**
	 * API base.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function api( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' ) ? self::API_LIVE : self::API_TEST;
	}

	/**
	 * Host page.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function host( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' ) ? self::HOST_LIVE : self::HOST_TEST;
	}

	/**
	 * Kuruş.
	 *
	 * @param float|string $amount Amount.
	 * @return int
	 */
	public static function kurus( $amount ) {
		return (int) round( (float) $amount * 100 );
	}

	/**
	 * Numeric currency.
	 *
	 * @param string $currency Currency.
	 * @return int
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => 949,
			'TL'  => 949,
			'USD' => 840,
			'EUR' => 978,
		);
		return $map[ strtoupper( $currency ) ] ?? 949;
	}
}
