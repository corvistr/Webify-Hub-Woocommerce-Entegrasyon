<?php
/**
 * Craftgate hosted checkout.
 *
 * The card is entered on the Craftgate page. The return is accepted only after
 * the payment is read back from Craftgate.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_API_Craftgate {

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function base( $settings ) {
		return 'live' === $settings['environment'] ? 'https://api.craftgate.io' : 'https://sandbox-api.craftgate.io';
	}

	/**
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$result = self::request( $settings, 'GET', '/payment-reporting/v1/payments?page=0&size=1' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 || isset( $result['body']['errors'] ) ) {
			return new WP_Error( 'hub_craftgate', self::message( $result ) );
		}
		return true;
	}

	/**
	 * Open the hosted checkout.
	 *
	 * @param array $settings Settings.
	 * @param array $sale     amount, currency, conversation, callback, name.
	 * @return array|WP_Error
	 */
	public static function start( $settings, $sale ) {
		$request = array(
			'price'          => (float) $sale['amount'],
			'paidPrice'      => (float) $sale['amount'],
			'currency'       => $sale['currency'],
			'paymentGroup'   => 'PRODUCT',
			'conversationId' => $sale['conversation'],
			'callbackUrl'    => $sale['callback'],
			'installment'    => 1,
			'items'          => array(
				array(
					'externalId' => $sale['conversation'],
					'name'       => $sale['name'],
					'price'      => (float) $sale['amount'],
				),
			),
		);
		$result = self::request( $settings, 'POST', '/payment/v1/checkout-payments/init', $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$data = isset( $result['body']['data'] ) && is_array( $result['body']['data'] ) ? $result['body']['data'] : array();
		if ( $result['code'] < 200 || $result['code'] >= 300 || empty( $data['token'] ) || empty( $data['pageUrl'] ) ) {
			return new WP_Error( 'hub_craftgate', self::message( $result ) );
		}
		return array(
			'token' => (string) $data['token'],
			'url'   => (string) $data['pageUrl'],
		);
	}

	/**
	 * Read the checkout result from Craftgate.
	 *
	 * @param array  $settings     Settings.
	 * @param string $token        Checkout token.
	 * @param string $conversation Stored conversation id.
	 * @param string $amount       Stored amount.
	 * @return array|WP_Error
	 */
	public static function finish( $settings, $token, $conversation, $amount ) {
		$result = self::request( $settings, 'GET', '/payment/v1/checkout-payments/' . rawurlencode( $token ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$data = isset( $result['body']['data'] ) && is_array( $result['body']['data'] ) ? $result['body']['data'] : array();
		if ( $result['code'] < 200 || $result['code'] >= 300 || ! $data ) {
			return new WP_Error( 'hub_craftgate', self::message( $result ) );
		}
		$got = isset( $data['conversationId'] ) ? (string) $data['conversationId'] : '';
		if ( $got !== $conversation ) {
			return new WP_Error( 'hub_craftgate', __( 'Sipariş numarası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		$status = isset( $data['paymentStatus'] ) ? (string) $data['paymentStatus'] : '';
		if ( 'SUCCESS' !== $status ) {
			$err = '';
			if ( isset( $data['paymentError']['errorDescription'] ) ) {
				$err = (string) $data['paymentError']['errorDescription'];
			}
			return new WP_Error( 'hub_craftgate', $err ? $err : __( 'Ödeme onaylanmadı.', 'hub-entegrasyon' ) );
		}
		if ( isset( $data['paidPrice'] ) && abs( (float) $data['paidPrice'] - (float) $amount ) > 0.02 ) {
			return new WP_Error( 'hub_craftgate', __( 'Tutar uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		$payment_id = isset( $data['paymentId'] ) ? (string) $data['paymentId'] : '';
		$tx_id      = self::transaction_id( $settings, $data, $payment_id );
		return array(
			'payment_id'     => $payment_id,
			'transaction_id' => $tx_id,
		);
	}

	/**
	 * Full refund through the payment, partial refund through the transaction.
	 *
	 * @param array  $settings Settings.
	 * @param string $payment_id Payment id.
	 * @param string $tx_id      Transaction id.
	 * @param string $amount     Amount.
	 * @param bool   $full       Full refund.
	 * @return true|WP_Error
	 */
	public static function refund( $settings, $payment_id, $tx_id, $amount, $full ) {
		if ( $full ) {
			$request = array(
				'paymentId'             => (int) $payment_id,
				'conversationId'        => 'RF' . gmdate( 'YmdHis' ) . wp_rand( 100, 999 ),
				'refundDestinationType' => 'PROVIDER',
			);
			$path = '/payment/v1/refunds';
		} else {
			if ( '' === $tx_id ) {
				return new WP_Error( 'hub_craftgate', __( 'Kısmi iade için işlem numarası yok.', 'hub-entegrasyon' ) );
			}
			$request = array(
				'paymentTransactionId'  => (int) $tx_id,
				'conversationId'        => 'RF' . gmdate( 'YmdHis' ) . wp_rand( 100, 999 ),
				'refundPrice'           => (float) $amount,
				'refundDestinationType' => 'PROVIDER',
			);
			$path = '/payment/v1/refund-transactions';
		}
		$result = self::request( $settings, 'POST', $path, $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 || isset( $result['body']['errors'] ) ) {
			return new WP_Error( 'hub_craftgate', self::message( $result ) );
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
			return new WP_Error( 'hub_craftgate', __( 'Bu para birimi desteklenmiyor.', 'hub-entegrasyon' ) );
		}
		return $map[ $code ];
	}

	/**
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function conversation( $order_id ) {
		return 'WC' . (int) $order_id . 'T' . gmdate( 'ymdHis' ) . wp_rand( 100, 999 );
	}

	/**
	 * @param array  $settings   Settings.
	 * @param array  $data       Checkout data.
	 * @param string $payment_id Payment id.
	 * @return string
	 */
	protected static function transaction_id( $settings, $data, $payment_id ) {
		if ( ! empty( $data['paymentTransactions'][0]['id'] ) ) {
			return (string) $data['paymentTransactions'][0]['id'];
		}
		if ( '' === $payment_id ) {
			return '';
		}
		$result = self::request( $settings, 'GET', '/payment/v1/card-payments/' . rawurlencode( $payment_id ) );
		if ( is_wp_error( $result ) || empty( $result['body']['data']['paymentTransactions'][0]['id'] ) ) {
			return '';
		}
		return (string) $result['body']['data']['paymentTransactions'][0]['id'];
	}

	/**
	 * @param array       $settings Settings.
	 * @param string      $method   HTTP method.
	 * @param string      $path     Path.
	 * @param array|null  $request  JSON body.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $path, $request = null ) {
		if ( '' === $settings['api_key'] || '' === $settings['secret_key'] ) {
			return new WP_Error( 'hub_craftgate', __( 'API anahtarı ve gizli anahtar gerekli.', 'hub-entegrasyon' ) );
		}
		$rnd  = self::rnd();
		$body = null === $request ? '' : json_encode( $request );
		$sign = base64_encode( hash( 'sha256', self::base( $settings ) . $path . $settings['api_key'] . $settings['secret_key'] . $rnd . $body, true ) );
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Accept'         => 'application/json',
				'Content-Type'   => 'application/json',
				'x-api-key'      => $settings['api_key'],
				'x-rnd-key'      => $rnd,
				'x-auth-version' => 'v1',
				'x-signature'    => $sign,
			),
		);
		if ( '' !== $body ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( self::base( $settings ) . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$parsed = json_decode( wp_remote_retrieve_body( $response ), true );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => is_array( $parsed ) ? $parsed : array(),
		);
	}

	/**
	 * @return string
	 */
	protected static function rnd() {
		return sprintf(
			'%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0x0fff ) | 0x4000,
			wp_rand( 0, 0x3fff ) | 0x8000,
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff ),
			wp_rand( 0, 0xffff )
		);
	}

	/**
	 * @param array $result Result.
	 * @return string
	 */
	protected static function message( $result ) {
		$body = isset( $result['body'] ) && is_array( $result['body'] ) ? $result['body'] : array();
		if ( isset( $body['errors']['errorDescription'] ) && is_string( $body['errors']['errorDescription'] ) ) {
			return $body['errors']['errorDescription'];
		}
		if ( isset( $body['errors'][0]['errorDescription'] ) ) {
			return (string) $body['errors'][0]['errorDescription'];
		}
		return __( 'Craftgate isteği kabul edilmedi.', 'hub-entegrasyon' );
	}
}
