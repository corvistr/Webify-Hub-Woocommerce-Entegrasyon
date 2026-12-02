<?php
/**
 * Vakıf Katılım ortak ödeme sayfası.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Vakifkatilim
 */
class Hub_API_Vakifkatilim {

	const HOST_TEST = 'https://boatest.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage';
	const HOST_LIVE = 'https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/CommonPaymentPage/CommonPaymentPage';
	const API_TEST  = 'https://boatest.vakifkatilim.com.tr/VirtualPOS.Gateway/Home';
	const API_LIVE  = 'https://boa.vakifkatilim.com.tr/VirtualPOS.Gateway/Home';

	/**
	 * Credentials present.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		foreach ( array( 'merchant_id', 'customer_id', 'api_username', 'api_password' ) as $key ) {
			if ( empty( $settings[ $key ] ) ) {
				return new WP_Error( 'hub_cfg', __( 'Üye işyeri, müşteri numarası, API kullanıcısı ve şifre gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
			}
		}
		return array( 'message' => __( 'Vakıf Katılım kimlik bilgileri kayıtlı. Ödeme checkout’ta doğrulanır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Common payment fields.
	 *
	 * @param array  $settings Settings.
	 * @param string $oid Merchant order id.
	 * @param float  $amount Amount.
	 * @param string $currency Currency.
	 * @param string $ok Ok URL.
	 * @param string $fail Fail URL.
	 * @return array
	 */
	public static function fields( $settings, $oid, $amount, $currency, $ok, $fail ) {
		return array(
			'UserName'        => $settings['api_username'],
			'HashPassword'    => self::hash_password( $settings['api_password'] ),
			'MerchantId'      => $settings['merchant_id'],
			'MerchantOrderId' => $oid,
			'Amount'          => (string) self::kurus( $amount ),
			'FECCurrencyCode' => self::currency( $currency ),
			'OkUrl'           => $ok,
			'FailUrl'         => $fail,
			'PaymentType'     => '1',
		);
	}

	/**
	 * Host URL.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function host( $settings ) {
		return self::live( $settings ) ? self::HOST_LIVE : self::HOST_TEST;
	}

	/**
	 * Callback approved.
	 *
	 * @param array $posted Posted.
	 * @return bool
	 */
	public static function approved( $posted ) {
		$code = (string) ( $posted['ResponseCode'] ?? $posted['responsecode'] ?? '' );
		return '00' === $code;
	}

	/**
	 * Ask the bank whether this order was really paid. The browser answer is not signed.
	 *
	 * @param array  $settings Settings.
	 * @param string $oid      Merchant order id.
	 * @param float  $amount   Expected amount.
	 * @return bool|WP_Error True paid, false not paid, error when the bank could not be asked.
	 */
	public static function inquire( $settings, $oid, $amount ) {
		$pass  = self::hash_password( $settings['api_password'] );
		$plain = $settings['merchant_id'] . $oid . $settings['api_username'] . $pass;
		$base  = self::live( $settings ) ? self::API_LIVE : self::API_TEST;
		$last  = new WP_Error( 'hub_vk', __( 'Vakıf Katılım sipariş sorgusu yanıt vermedi.', 'hub-entegrasyon' ) );
		// Merchants are on either the SHA-1 or the HMAC-SHA512 signature.
		$hashes = array(
			base64_encode( sha1( $plain, true ) ),
			base64_encode( hash_hmac( 'sha512', $plain, $pass, true ) ),
		);
		foreach ( $hashes as $hash ) {
			$nodes = array(
				'MerchantId'      => $settings['merchant_id'],
				'CustomerId'      => $settings['customer_id'],
				'UserName'        => $settings['api_username'],
				'SubMerchantId'   => '0',
				'MerchantOrderId' => $oid,
				'HashData'        => $hash,
			);
			$xml   = '<?xml version="1.0" encoding="UTF-8"?><VPosMessageContract>';
			foreach ( $nodes as $tag => $value ) {
				$xml .= '<' . $tag . '>' . htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</' . $tag . '>';
			}
			$response = wp_remote_post(
				$base . '/SelectOrderByMerchantOrderId',
				array(
					'timeout' => 30,
					'headers' => array( 'Content-Type' => 'text/xml; charset=UTF-8' ),
					'body'    => $xml . '</VPosMessageContract>',
				)
			);
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$result = self::read_inquiry( wp_remote_retrieve_body( $response ), $oid, $amount );
			if ( ! is_wp_error( $result ) ) {
				return $result;
			}
			$last = $result;
		}
		return $last;
	}

	/**
	 * @param string $body   XML.
	 * @param string $oid    Merchant order id.
	 * @param float  $amount Expected amount.
	 * @return bool|WP_Error
	 */
	public static function read_inquiry( $body, $oid, $amount ) {
		libxml_use_internal_errors( true );
		$doc = simplexml_load_string( $body );
		if ( ! $doc ) {
			return new WP_Error( 'hub_vk', __( 'Vakıf Katılım XML yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		$code = (string) $doc->ResponseCode;
		if ( 'NonResult' === $code ) {
			return false;
		}
		if ( '00' !== $code ) {
			return new WP_Error( 'hub_vk', sanitize_text_field( $code . ' ' . (string) $doc->ResponseMessage ) );
		}
		if ( ! isset( $doc->VPosOrderData->OrderContract ) ) {
			return false;
		}
		foreach ( $doc->VPosOrderData->OrderContract as $row ) {
			$status = (string) ( '' !== (string) $row->LastOrderStatus ? $row->LastOrderStatus : $row->OrderStatus );
			if ( (string) $row->MerchantOrderId === (string) $oid
				&& '00' === (string) $row->ResponseCode
				&& '1' === $status
				&& abs( (float) $row->FirstAmount - (float) $amount ) < 0.009 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sale reversal then drawback.
	 *
	 * @param array  $settings Settings.
	 * @param string $merchant_oid Merchant order id.
	 * @param string $bank_oid Bank order id.
	 * @param float  $amount Amount.
	 * @param bool   $full Full.
	 * @return array|WP_Error
	 */
	public static function refund( $settings, $merchant_oid, $bank_oid, $amount, $full ) {
		if ( ! $bank_oid ) {
			return new WP_Error( 'hub_vk', __( 'İade için banka sipariş numarası yok.', 'hub-entegrasyon' ) );
		}
		$kurus = self::kurus( $amount );
		if ( $full ) {
			$void = self::call( $settings, 'SaleReversal', $merchant_oid, $bank_oid, $kurus );
			if ( ! is_wp_error( $void ) && self::ok( $void ) ) {
				return $void;
			}
		}
		$res = self::call( $settings, 'DrawBack', $merchant_oid, $bank_oid, $kurus );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! self::ok( $res ) ) {
			return new WP_Error( 'hub_vk', $res['message'] ? $res['message'] : __( 'Vakıf Katılım iade reddedildi.', 'hub-entegrasyon' ) );
		}
		return $res;
	}

	/**
	 * XML gateway call.
	 *
	 * @param array  $settings Settings.
	 * @param string $path Path.
	 * @param string $merchant_oid Merchant order id.
	 * @param string $bank_oid Bank order id.
	 * @param int    $kurus Amount.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $path, $merchant_oid, $bank_oid, $kurus ) {
		$hash_password = self::hash_password( $settings['api_password'] );
		$plain         = $settings['merchant_id'] . $merchant_oid . $kurus . $settings['api_username'] . $hash_password;
		$hash          = base64_encode( hash_hmac( 'sha512', $plain, $hash_password, true ) );
		$xml           = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<VPosMessage xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
			. '<HashData>' . esc_html( $hash ) . '</HashData>'
			. '<MerchantId>' . esc_html( $settings['merchant_id'] ) . '</MerchantId>'
			. '<CustomerId>' . esc_html( $settings['customer_id'] ) . '</CustomerId>'
			. '<UserName>' . esc_html( $settings['api_username'] ) . '</UserName>'
			. '<HashPassword>' . esc_html( $hash_password ) . '</HashPassword>'
			. '<MerchantOrderId>' . esc_html( $merchant_oid ) . '</MerchantOrderId>'
			. '<OrderId>' . esc_html( $bank_oid ) . '</OrderId>'
			. '<Amount>' . (int) $kurus . '</Amount>'
			. '</VPosMessage>';

		$base     = self::live( $settings ) ? self::API_LIVE : self::API_TEST;
		$response = wp_remote_post(
			$base . '/' . $path,
			array(
				'timeout' => 45,
				'headers' => array( 'Content-Type' => 'text/xml; charset=UTF-8' ),
				'body'    => $xml,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		libxml_use_internal_errors( true );
		$doc = simplexml_load_string( wp_remote_retrieve_body( $response ) );
		if ( ! $doc ) {
			return new WP_Error( 'hub_vk', __( 'Vakıf Katılım XML yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		return array(
			'code'    => (string) ( $doc->ResponseCode ?? '' ),
			'message' => (string) ( $doc->ResponseMessage ?? '' ),
		);
	}

	/**
	 * Success code.
	 *
	 * @param array $res Result.
	 * @return bool
	 */
	public static function ok( $res ) {
		return isset( $res['code'] ) && '00' === (string) $res['code'];
	}

	/**
	 * SHA1 password.
	 *
	 * @param string $password Password.
	 * @return string
	 */
	public static function hash_password( $password ) {
		return base64_encode( hash( 'sha1', $password, true ) );
	}

	/**
	 * Live?
	 *
	 * @param array $settings Settings.
	 * @return bool
	 */
	protected static function live( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' );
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
	 * Currency.
	 *
	 * @param string $currency Currency.
	 * @return string
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => '0949',
			'TL'  => '0949',
			'USD' => '0840',
			'EUR' => '0978',
		);
		return $map[ strtoupper( $currency ) ] ?? '0949';
	}
}
