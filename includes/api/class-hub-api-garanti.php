<?php
/**
 * Garanti Virtual POS — 3D_OOS_PAY.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Garanti
 */
class Hub_API_Garanti {

	const GATEWAY_TEST = 'https://sanalposprovtest.garantibbva.com.tr/servlet/gt3dengine';
	const GATEWAY_LIVE = 'https://sanalposprov.garanti.com.tr/servlet/gt3dengine';
	const XML_TEST     = 'https://sanalposprovtest.garantibbva.com.tr/VPServlet';
	const XML_LIVE     = 'https://sanalposprov.garanti.com.tr/VPServlet';

	/**
	 * Credentials present.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		foreach ( array( 'merchant_id', 'prov_user', 'prov_password', 'terminal_id', 'store_key' ) as $key ) {
			if ( empty( $settings[ $key ] ) ) {
				return new WP_Error( 'hub_cfg', __( 'Üye işyeri, provizyon kullanıcısı, şifre, terminal ve mağaza anahtarı gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
			}
		}
		return array( 'message' => __( 'Garanti kimlik bilgileri kayıtlı. Ödeme checkout’ta doğrulanır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Hosting form fields.
	 *
	 * @param array  $settings Settings.
	 * @param string $oid Order id.
	 * @param float  $amount Amount.
	 * @param string $currency Currency.
	 * @param string $ok Ok URL.
	 * @param string $fail Fail URL.
	 * @param string $ip IP.
	 * @param string $email Email.
	 * @return array
	 */
	public static function fields( $settings, $oid, $amount, $currency, $ok, $fail, $ip, $email ) {
		$fields = array(
			'secure3dsecuritylevel' => '3D_OOS_PAY',
			'mode'                  => self::mode( $settings ),
			'apiversion'            => '512',
			'terminalprovuserid'    => $settings['prov_user'],
			'terminaluserid'        => $settings['prov_user'],
			'terminalmerchantid'    => $settings['merchant_id'],
			'terminalid'            => $settings['terminal_id'],
			'txntype'               => 'sales',
			'txnamount'             => (string) self::kurus( $amount ),
			'txncurrencycode'       => self::currency( $currency ),
			'txninstallmentcount'   => '',
			'orderid'               => $oid,
			'successurl'            => $ok,
			'errorurl'              => $fail,
			'customeripaddress'     => $ip ? $ip : '127.0.0.1',
			'customeremailaddress'  => $email,
			'lang'                  => 'tr',
		);
		$fields['secure3dhash'] = self::hash3d( $settings, $fields );
		return $fields;
	}

	/**
	 * Gateway URL.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function gateway( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' ) ? self::GATEWAY_LIVE : self::GATEWAY_TEST;
	}

	/**
	 * 3D hash.
	 *
	 * @param array $settings Settings.
	 * @param array $fields Fields.
	 * @return string
	 */
	public static function hash3d( $settings, $fields ) {
		$security = self::security( $settings['prov_password'], $settings['terminal_id'] );
		$plain    = $fields['terminalid']
			. $fields['orderid']
			. $fields['txnamount']
			. $fields['txncurrencycode']
			. $fields['successurl']
			. $fields['errorurl']
			. $fields['txntype']
			. $fields['txninstallmentcount']
			. $settings['store_key']
			. $security;
		return strtoupper( hash( 'sha512', $plain ) );
	}

	/**
	 * Return hash.
	 *
	 * @param array  $posted Posted.
	 * @param string $store_key Store key.
	 * @return bool
	 */
	public static function verify( $posted, $store_key ) {
		$names = array_values( array_filter( explode( ':', strtolower( (string) ( $posted['hashparams'] ?? '' ) ) ), 'strlen' ) );
		if ( empty( $posted['hash'] ) || '' === (string) $store_key || count( $names ) !== count( array_unique( $names ) ) ) {
			return false;
		}
		// The browser names the signed fields, so the decisive ones must be among them.
		foreach ( array( 'procreturncode', 'response', 'mdstatus' ) as $must ) {
			if ( ! in_array( $must, $names, true ) ) {
				return false;
			}
		}
		if ( ! in_array( 'oid', $names, true ) && ! in_array( 'orderid', $names, true ) ) {
			return false;
		}
		$plain = '';
		foreach ( $names as $key ) {
			$plain .= isset( $posted[ $key ] ) ? (string) $posted[ $key ] : '';
		}
		$calc = strtoupper( hash( 'sha512', $plain . $store_key ) );
		return hash_equals( $calc, strtoupper( (string) $posted['hash'] ) );
	}

	/**
	 * Order number covered by the signature.
	 *
	 * @param array $posted Posted.
	 * @return string
	 */
	public static function signed_oid( $posted ) {
		$names = explode( ':', strtolower( (string) ( $posted['hashparams'] ?? '' ) ) );
		return (string) ( in_array( 'oid', $names, true ) ? ( $posted['oid'] ?? '' ) : ( $posted['orderid'] ?? '' ) );
	}

	/**
	 * Hosting result approved.
	 *
	 * @param array $posted Posted.
	 * @return bool
	 */
	public static function approved( $posted ) {
		$md   = (string) ( $posted['mdstatus'] ?? '' );
		$code = (string) ( $posted['procreturncode'] ?? '' );
		$resp = strtolower( (string) ( $posted['response'] ?? '' ) );
		return in_array( $md, array( '1', '2', '3', '4' ), true ) && '00' === $code && 'approved' === $resp;
	}

	/**
	 * Void (amount fixed 1 TL) then refund.
	 *
	 * @param array  $settings Settings.
	 * @param string $oid Order id.
	 * @param string $retref Retref.
	 * @param float  $amount Amount.
	 * @param string $currency Currency.
	 * @param string $ip IP.
	 * @param bool   $full Full.
	 * @return array|WP_Error
	 */
	public static function refund( $settings, $oid, $retref, $amount, $currency, $ip, $full ) {
		if ( ! $retref ) {
			return new WP_Error( 'hub_garanti', __( 'İade için banka referans numarası yok.', 'hub-entegrasyon' ) );
		}
		if ( $full ) {
			$void = self::xml( $settings, 'void', $oid, 100, self::currency( $currency ), $retref, $ip );
			if ( ! is_wp_error( $void ) && self::xml_ok( $void ) ) {
				return $void;
			}
		}
		$res = self::xml( $settings, 'refund', $oid, self::kurus( $amount ), self::currency( $currency ), $retref, $ip );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! self::xml_ok( $res ) ) {
			return new WP_Error( 'hub_garanti', $res['message'] ? $res['message'] : __( 'Garanti iade reddedildi.', 'hub-entegrasyon' ) );
		}
		return $res;
	}

	/**
	 * XML provision call.
	 *
	 * @param array  $settings Settings.
	 * @param string $type void|refund.
	 * @param string $oid Order id.
	 * @param int    $kurus Amount.
	 * @param string $currency Currency code.
	 * @param string $retref Retref.
	 * @param string $ip IP.
	 * @return array|WP_Error
	 */
	protected static function xml( $settings, $type, $oid, $kurus, $currency, $retref, $ip ) {
		$user     = ! empty( $settings['refund_user'] ) ? $settings['refund_user'] : $settings['prov_user'];
		$pass     = ! empty( $settings['refund_password'] ) ? $settings['refund_password'] : $settings['prov_password'];
		$terminal = $settings['terminal_id'];
		$security = self::security( $pass, $terminal );
		$hash     = strtoupper( hash( 'sha512', $oid . $terminal . $kurus . $currency . $security ) );
		$xml      = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<GVPSRequest>'
			. '<Mode>' . self::mode( $settings ) . '</Mode>'
			. '<Version>512</Version>'
			. '<Terminal><ProvUserID>' . esc_html( $user ) . '</ProvUserID>'
			. '<HashData>' . esc_html( $hash ) . '</HashData>'
			. '<UserID>' . esc_html( $user ) . '</UserID>'
			. '<ID>' . esc_html( $terminal ) . '</ID>'
			. '<MerchantID>' . esc_html( $settings['merchant_id'] ) . '</MerchantID></Terminal>'
			. '<Customer><IPAddress>' . esc_html( $ip ? $ip : '127.0.0.1' ) . '</IPAddress></Customer>'
			. '<Order><OrderID>' . esc_html( $oid ) . '</OrderID></Order>'
			. '<Transaction><Type>' . esc_html( $type ) . '</Type>'
			. '<Amount>' . (int) $kurus . '</Amount>'
			. '<CurrencyCode>' . esc_html( $currency ) . '</CurrencyCode>'
			. '<CardholderPresentCode>0</CardholderPresentCode><MotoInd>N</MotoInd>'
			. '<OriginalRetrefNum>' . esc_html( $retref ) . '</OriginalRetrefNum>'
			. '</Transaction></GVPSRequest>';

		$url      = 'live' === ( $settings['environment'] ?? 'test' ) ? self::XML_LIVE : self::XML_TEST;
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 45,
				'headers' => array( 'Content-Type' => 'application/xml' ),
				'body'    => $xml,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		libxml_use_internal_errors( true );
		$doc = simplexml_load_string( wp_remote_retrieve_body( $response ) );
		if ( ! $doc ) {
			return new WP_Error( 'hub_garanti', __( 'Garanti XML yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		$code = (string) ( $doc->Transaction->Response->ReasonCode ?? $doc->Transaction->Response->Code );
		$msg  = (string) ( $doc->Transaction->Response->Message ?? '' );
		return array(
			'code'    => $code,
			'message' => $msg,
		);
	}

	/**
	 * XML approved.
	 *
	 * @param array $res Result.
	 * @return bool
	 */
	public static function xml_ok( $res ) {
		return isset( $res['code'] ) && '00' === (string) $res['code'];
	}

	/**
	 * Hashed password.
	 *
	 * @param string $password Password.
	 * @param string $terminal Terminal.
	 * @return string
	 */
	protected static function security( $password, $terminal ) {
		return strtoupper( sha1( $password . str_pad( (string) $terminal, 9, '0', STR_PAD_LEFT ) ) );
	}

	/**
	 * TEST or PROD.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function mode( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' ) ? 'PROD' : 'TEST';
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
	 * Currency code.
	 *
	 * @param string $currency Currency.
	 * @return string
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => '949',
			'TL'  => '949',
			'USD' => '840',
			'EUR' => '978',
		);
		return $map[ strtoupper( $currency ) ] ?? '949';
	}
}
