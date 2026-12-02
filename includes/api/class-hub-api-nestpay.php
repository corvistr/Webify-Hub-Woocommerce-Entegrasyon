<?php
/**
 * NestPay 3D Pay Hosting used by İş Bankası, TEB, Türkiye Finans and Ziraat Bankası.
 *
 * The card is entered on the bank page. Each bank keeps its own address and credentials.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_API_Nestpay {

	/**
	 * Bank hosts. Test is the shared integration gate. Live is each bank's own gate.
	 *
	 * @param string $bank Bank id.
	 * @return array
	 */
	public static function profile( $bank ) {
		$test = array(
			'gate' => 'https://entegrasyon.asseco-see.com.tr/fim/est3Dgate',
			'api'  => 'https://entegrasyon.asseco-see.com.tr/fim/api',
		);
		$live = array(
			'isbank'        => array(
				'gate' => 'https://sanalpos.isbank.com.tr/fim/est3Dgate',
				'api'  => 'https://sanalpos.isbank.com.tr/fim/api',
			),
			'teb'           => array(
				'gate' => 'https://sanalpos.teb.com.tr/fim/est3Dgate',
				'api'  => 'https://sanalpos.teb.com.tr/fim/api',
			),
			'turkiyefinans' => array(
				'gate' => 'https://sanalpos.turkiyefinans.com.tr/fim/est3Dgate',
				'api'  => 'https://sanalpos.turkiyefinans.com.tr/fim/api',
			),
			'ziraatbank'    => array(
				'gate' => 'https://sanalpos2.ziraatbank.com.tr/fim/est3Dgate',
				'api'  => 'https://sanalpos2.ziraatbank.com.tr/fim/api',
			),
		);
		return isset( $live[ $bank ] ) ? array( 'test' => $test, 'live' => $live[ $bank ] ) : array();
	}

	/**
	 * Ask the API whether the user and password are accepted.
	 *
	 * @param array  $settings Settings.
	 * @param string $bank     Bank id.
	 * @return true|WP_Error
	 */
	public static function test( $settings, $bank ) {
		$xml = self::api(
			$settings,
			$bank,
			array(
				'Type'    => 'OrderInquiry',
				'OrderId' => 'HUBTEST',
				'Extra'   => array( 'ORDERSTATUS' => 'QUERY' ),
			)
		);
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$err = (string) $xml->ErrMsg;
		if ( false !== stripos( $err, 'sifre' ) || false !== stripos( $err, 'şifre' ) || false !== stripos( $err, 'kullanici' ) || false !== stripos( $err, 'kullanıcı' ) ) {
			return new WP_Error( 'hub_nestpay', $err ? $err : __( 'API kullanıcısı kabul edilmedi.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * Hosted payment fields. No card data.
	 *
	 * @param array  $settings Settings.
	 * @param string $bank     Bank id.
	 * @param array  $sale     oid, amount, currency, ok, fail.
	 * @return array|WP_Error
	 */
	public static function fields( $settings, $bank, $sale ) {
		$profile = self::profile( $bank );
		if ( ! $profile || '' === $settings['client_id'] || '' === $settings['store_key'] ) {
			return new WP_Error( 'hub_nestpay', __( 'Mağaza numarası ve mağaza anahtarı gerekli.', 'hub-entegrasyon' ) );
		}
		$env    = 'live' === $settings['environment'] ? 'live' : 'test';
		$params = array(
			'clientid'      => $settings['client_id'],
			'storetype'     => '3d_pay_hosting',
			'islemtipi'     => 'Auth',
			'amount'        => $sale['amount'],
			'currency'      => $sale['currency'],
			'oid'           => $sale['oid'],
			'okUrl'         => $sale['ok'],
			'failUrl'       => $sale['fail'],
			'lang'          => 'tr',
			'rnd'           => (string) wp_rand( 100000, 999999999 ),
			'hashAlgorithm' => 'ver3',
			'refreshtime'   => '5',
			'encoding'      => 'UTF-8',
		);
		$params['hash'] = self::hash( $params, $settings['store_key'] );
		return array(
			'action' => $profile[ $env ]['gate'],
			'fields' => $params,
		);
	}

	/**
	 * @param array $settings Settings.
	 * @param array $posted   POST.
	 * @return bool
	 */
	public static function signed( $settings, $posted ) {
		$hash = isset( $posted['HASH'] ) ? (string) $posted['HASH'] : ( isset( $posted['hash'] ) ? (string) $posted['hash'] : '' );
		return '' !== $hash && '' !== (string) $settings['store_key'] && hash_equals( self::hash( $posted, $settings['store_key'] ), $hash );
	}

	/**
	 * Accept the bank return only when the hash, order and approval match.
	 *
	 * @param array  $settings Settings.
	 * @param array  $posted   POST.
	 * @param string $oid      Stored order id.
	 * @param string $amount   Stored amount.
	 * @return true|WP_Error
	 */
	public static function finish( $settings, $posted, $oid, $amount ) {
		if ( ! self::signed( $settings, $posted ) ) {
			return new WP_Error( 'hub_nestpay', __( 'Banka dönüş imzası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		$got = isset( $posted['oid'] ) ? (string) $posted['oid'] : '';
		if ( $got !== $oid ) {
			return new WP_Error( 'hub_nestpay', __( 'Sipariş numarası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		$response = isset( $posted['Response'] ) ? strtolower( (string) $posted['Response'] ) : '';
		$code     = isset( $posted['ProcReturnCode'] ) ? (string) $posted['ProcReturnCode'] : '';
		$md       = isset( $posted['mdStatus'] ) ? (string) $posted['mdStatus'] : '';
		if ( 'approved' !== $response || '00' !== $code ) {
			$err = isset( $posted['ErrMsg'] ) ? (string) $posted['ErrMsg'] : ( isset( $posted['mdErrorMsg'] ) ? (string) $posted['mdErrorMsg'] : '' );
			return new WP_Error( 'hub_nestpay', $err ? $err : __( 'Ödeme onaylanmadı.', 'hub-entegrasyon' ) );
		}
		if ( '' !== $md && ! in_array( $md, array( '1', '2', '3', '4' ), true ) ) {
			return new WP_Error( 'hub_nestpay', __( '3D Secure doğrulaması tamamlanmadı.', 'hub-entegrasyon' ) );
		}
		if ( isset( $posted['amount'] ) && abs( (float) $posted['amount'] - (float) $amount ) > 0.001 ) {
			return new WP_Error( 'hub_nestpay', __( 'Tutar uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * Same-day full cancel, otherwise refund.
	 *
	 * @param array  $settings Settings.
	 * @param string $bank     Bank id.
	 * @param string $oid      Order id.
	 * @param string $amount   Amount.
	 * @param string $currency Currency code.
	 * @param bool   $void     Void instead of credit.
	 * @return true|WP_Error
	 */
	public static function refund( $settings, $bank, $oid, $amount, $currency, $void ) {
		$body = array(
			'Type'     => $void ? 'Void' : 'Credit',
			'OrderId'  => $oid,
			'Currency' => $currency,
		);
		if ( ! $void ) {
			$body['Total'] = $amount;
		}
		$xml = self::api( $settings, $bank, $body );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		if ( '00' !== (string) $xml->ProcReturnCode ) {
			$err = (string) $xml->ErrMsg;
			return new WP_Error( 'hub_nestpay', $err ? $err : __( 'İptal veya iade reddedildi.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * @param string $currency WooCommerce currency.
	 * @return string|WP_Error
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => '949',
			'TL'  => '949',
			'USD' => '840',
			'EUR' => '978',
		);
		$code = strtoupper( (string) $currency );
		if ( ! isset( $map[ $code ] ) ) {
			return new WP_Error( 'hub_nestpay', __( 'Bu para birimi desteklenmiyor.', 'hub-entegrasyon' ) );
		}
		return $map[ $code ];
	}

	/**
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function oid( $order_id ) {
		return substr( 'WC' . (int) $order_id . 'T' . gmdate( 'ymdHis' ) . wp_rand( 100, 999 ), 0, 64 );
	}

	/**
	 * SHA-512 ver3 hash. encoding and hash fields are left out.
	 *
	 * @param array  $params    Fields.
	 * @param string $store_key Store key.
	 * @return string
	 */
	public static function hash( $params, $store_key ) {
		$keys = array_keys( $params );
		natcasesort( $keys );
		$hashval = '';
		foreach ( $keys as $key ) {
			$lower = strtolower( (string) $key );
			if ( 'hash' === $lower || 'encoding' === $lower ) {
				continue;
			}
			$hashval .= self::escape( $params[ $key ] ) . '|';
		}
		$hashval .= self::escape( $store_key );
		return base64_encode( hash( 'sha512', $hashval, true ) );
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $bank     Bank id.
	 * @param array  $body     Request nodes.
	 * @return SimpleXMLElement|WP_Error
	 */
	protected static function api( $settings, $bank, $body ) {
		$profile = self::profile( $bank );
		if ( ! $profile || '' === $settings['client_id'] || '' === $settings['api_user'] || '' === $settings['api_password'] ) {
			return new WP_Error( 'hub_nestpay', __( 'Mağaza numarası, API kullanıcısı ve API şifresi gerekli.', 'hub-entegrasyon' ) );
		}
		$env   = 'live' === $settings['environment'] ? 'live' : 'test';
		$nodes = '';
		foreach ( $body as $tag => $value ) {
			if ( is_array( $value ) ) {
				$inner = '';
				foreach ( $value as $child => $child_value ) {
					$inner .= '<' . $child . '>' . self::xml( $child_value ) . '</' . $child . '>';
				}
				$nodes .= '<' . $tag . '>' . $inner . '</' . $tag . '>';
			} else {
				$nodes .= '<' . $tag . '>' . self::xml( $value ) . '</' . $tag . '>';
			}
		}
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<CC5Request>'
			. '<Name>' . self::xml( $settings['api_user'] ) . '</Name>'
			. '<Password>' . self::xml( $settings['api_password'] ) . '</Password>'
			. '<ClientId>' . self::xml( $settings['client_id'] ) . '</ClientId>'
			. $nodes
			. '</CC5Request>';
		$response = wp_remote_post(
			$profile[ $env ]['api'],
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'text/xml; charset=UTF-8' ),
				'body'    => $xml,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$parsed = simplexml_load_string( wp_remote_retrieve_body( $response ) );
		if ( ! $parsed ) {
			return new WP_Error( 'hub_nestpay', __( 'Banka yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		return $parsed;
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	protected static function escape( $value ) {
		return str_replace( array( '\\', '|' ), array( '\\\\', '\\|' ), (string) $value );
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	protected static function xml( $value ) {
		return htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
