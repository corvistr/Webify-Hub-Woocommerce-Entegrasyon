<?php
/**
 * Moka United ortak ödeme sayfası.
 *
 * Kart Moka sayfasında alınır. Sonuç, CodeForHash sonuna T veya F eklenerek doğrulanır.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_API_Moka {

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function base( $settings ) {
		return 'live' === $settings['environment'] ? 'https://service.mokaunited.com' : 'https://service.refmokaunited.com';
	}

	/**
	 * Ask the cancel service with an unknown order. A missing payment means the account was accepted.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$result = self::post(
			$settings,
			'/PaymentDealer/DoVoid',
			array(
				'VirtualPosOrderId' => 'HUBTEST',
				'ClientIP'          => '127.0.0.1',
				'VoidRefundReason'  => 2,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$code = isset( $result['ResultCode'] ) ? (string) $result['ResultCode'] : '';
		if ( false !== strpos( $code, 'InvalidAccount' ) || false !== strpos( $code, 'InvalidRequest' ) ) {
			return new WP_Error( 'hub_moka', $code ? $code : __( 'Bayi bilgisi kabul edilmedi.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * Open the hosted payment page.
	 *
	 * @param array $settings Settings.
	 * @param array $sale     amount, currency, oid, redirect, buyer.
	 * @return array|WP_Error
	 */
	public static function start( $settings, $sale ) {
		$body = array(
			'Amount'              => (float) $sale['amount'],
			'Currency'            => $sale['currency'],
			'InstallmentNumber'   => 1,
			'OtherTrxCode'        => $sale['oid'],
			'ClientWebPosTypeId'  => 1,
			'IsThreeD'            => 1,
			'IsPoolPayment'       => 0,
			'IsPreAuth'           => 0,
			'IsTokenized'         => 0,
			'Language'            => 'tr',
			'Description'         => $sale['description'],
			'ReturnHash'          => 1,
			'RedirectUrl'         => $sale['redirect'],
			'RedirectType'        => 0,
		);
		if ( $sale['buyer'] ) {
			$body['BuyerInformation'] = $sale['buyer'];
		}
		$result = self::post( $settings, '/PaymentDealer/CreateWebPosRequest', $body, 'WebPosRequest' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! isset( $result['ResultCode'] ) || 'Success' !== $result['ResultCode'] || empty( $result['Data']['Url'] ) || empty( $result['Data']['CodeForHash'] ) ) {
			$code = isset( $result['ResultCode'] ) ? (string) $result['ResultCode'] : '';
			$msg  = isset( $result['ResultMessage'] ) ? (string) $result['ResultMessage'] : '';
			return new WP_Error( 'hub_moka', $msg ? $msg : ( $code ? $code : __( 'Ödeme sayfası açılamadı.', 'hub-entegrasyon' ) ) );
		}
		return array(
			'url'  => (string) $result['Data']['Url'],
			'code' => strtoupper( (string) $result['Data']['CodeForHash'] ),
		);
	}

	/**
	 * Accept the return only when the hash matches the stored code plus T.
	 *
	 * @param array  $posted POST.
	 * @param string $code   Stored CodeForHash.
	 * @param string $oid    Stored order code.
	 * @return true|WP_Error
	 */
	public static function finish( $posted, $code, $oid ) {
		$hash = isset( $posted['hashValue'] ) ? strtolower( (string) $posted['hashValue'] ) : '';
		$got  = isset( $posted['OtherTrxCode'] ) ? (string) $posted['OtherTrxCode'] : '';
		$code = strtoupper( $code );
		if ( '' === $code ) {
			return new WP_Error( 'hub_moka', __( 'Ödeme oturumu bulunamadı.', 'hub-entegrasyon' ) );
		}
		$ok   = hash( 'sha256', $code . 'T' );
		$fail = hash( 'sha256', $code . 'F' );
		if ( '' === $hash || ! hash_equals( $ok, $hash ) ) {
			if ( '' !== $hash && hash_equals( $fail, $hash ) ) {
				$msg = isset( $posted['resultMessage'] ) ? (string) $posted['resultMessage'] : '';
				return new WP_Error( 'hub_moka_declined', $msg ? $msg : __( 'Ödeme onaylanmadı.', 'hub-entegrasyon' ) );
			}
			return new WP_Error( 'hub_moka', __( 'Ödeme dönüş imzası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		if ( $got !== $oid ) {
			return new WP_Error( 'hub_moka', __( 'Sipariş numarası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * Same-day cancel before 22:00, otherwise a refund request.
	 *
	 * @param array  $settings Settings.
	 * @param string $trx      VirtualPosOrderId.
	 * @param string $amount   Amount.
	 * @param string $ip       Client IP.
	 * @param bool   $void     Void instead of refund.
	 * @return true|WP_Error
	 */
	public static function refund( $settings, $trx, $amount, $ip, $void ) {
		if ( $void ) {
			$body = array(
				'VirtualPosOrderId' => $trx,
				'ClientIP'          => $ip ? $ip : '127.0.0.1',
				'VoidRefundReason'  => 2,
			);
			$path = '/PaymentDealer/DoVoid';
		} else {
			$body = array(
				'VirtualPosOrderId' => $trx,
				'Amount'            => (float) $amount,
			);
			$path = '/PaymentDealer/DoCreateRefundRequest';
		}
		$result = self::post( $settings, $path, $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! isset( $result['ResultCode'] ) || 'Success' !== $result['ResultCode'] ) {
			$code = isset( $result['ResultCode'] ) ? (string) $result['ResultCode'] : '';
			$msg  = isset( $result['ResultMessage'] ) ? (string) $result['ResultMessage'] : '';
			return new WP_Error( 'hub_moka', $msg ? $msg : ( $code ? $code : __( 'İptal veya iade reddedildi.', 'hub-entegrasyon' ) ) );
		}
		if ( isset( $result['Data']['IsSuccessful'] ) && ! $result['Data']['IsSuccessful'] ) {
			$msg = isset( $result['Data']['ResultMessage'] ) ? (string) $result['Data']['ResultMessage'] : '';
			return new WP_Error( 'hub_moka', $msg ? $msg : __( 'İptal veya iade reddedildi.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * @param string $currency WooCommerce currency.
	 * @return string|WP_Error
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => 'TL',
			'TL'  => 'TL',
			'USD' => 'USD',
			'EUR' => 'EUR',
			'GBP' => 'GBP',
		);
		$code = strtoupper( (string) $currency );
		if ( ! isset( $map[ $code ] ) ) {
			return new WP_Error( 'hub_moka', __( 'Bu para birimi desteklenmiyor.', 'hub-entegrasyon' ) );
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
	 * @param array  $settings Settings.
	 * @param string $path     Path.
	 * @param array  $request  Request body.
	 * @param string $name     Request node name.
	 * @return array|WP_Error
	 */
	protected static function post( $settings, $path, $request, $name = 'PaymentDealerRequest' ) {
		if ( '' === $settings['dealer_code'] || '' === $settings['username'] || '' === $settings['password'] ) {
			return new WP_Error( 'hub_moka', __( 'Bayi kodu, kullanıcı adı ve şifre gerekli.', 'hub-entegrasyon' ) );
		}
		$check = hash( 'sha256', $settings['dealer_code'] . 'MK' . $settings['username'] . 'PD' . $settings['password'] );
		$body  = array(
			'PaymentDealerAuthentication' => array(
				'DealerCode' => $settings['dealer_code'],
				'Username'   => $settings['username'],
				'Password'   => $settings['password'],
				'CheckKey'   => $check,
			),
			$name                         => $request,
		);
		$response = wp_remote_post(
			self::base( $settings ) . $path,
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$parsed = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $parsed ) ) {
			return new WP_Error( 'hub_moka', __( 'Moka yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		return $parsed;
	}
}
