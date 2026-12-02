<?php
/**
 * ZiraatPay (Payten) HTTP POST client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Ziraatpay
 */
class Hub_API_Ziraatpay {

	/**
	 * Environment host.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function host( $settings ) {
		$env = $settings['environment'] ?? 'test';
		$map = array(
			'test'         => 'https://test.ziraatpay.com.tr',
			'entegrasyon'  => 'https://entegrasyon.ziraatpay.com.tr',
			'live'         => 'https://vpos.ziraatpay.com.tr',
		);
		return $map[ $env ] ?? $map['test'];
	}

	/**
	 * API v2 endpoint.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function api_url( $settings ) {
		return self::host( $settings ) . '/ziraatpay/api/v2';
	}

	/**
	 * Direct POST 3D URL.
	 *
	 * @param array  $settings Settings.
	 * @param string $token Session token.
	 * @return string
	 */
	public static function sale3d_url( $settings, $token ) {
		return self::api_url( $settings ) . '/post/sale3d/' . rawurlencode( $token );
	}

	/**
	 * Hosted payment page.
	 *
	 * @param array  $settings Settings.
	 * @param string $token Session token.
	 * @return string
	 */
	public static function hpp_url( $settings, $token ) {
		return self::host( $settings ) . '/payment/' . rawurlencode( $token );
	}

	/**
	 * Credential smoke test.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['merchant'] ) || empty( $settings['merchant_user'] ) || empty( $settings['merchant_password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Üye işyeri, API kullanıcı ve şifre gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}

		$res = self::request(
			$settings,
			array(
				'ACTION'           => 'QUERYMERCHANTINFORMATION',
				'MERCHANT'         => $settings['merchant'],
				'MERCHANTUSER'     => $settings['merchant_user'],
				'MERCHANTPASSWORD' => $settings['merchant_password'],
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! self::ok( $res ) ) {
			$code = self::error_code( $res );
			if ( in_array( $code, array( 'ERR10020', 'ERR10015', 'ERR10047', 'ERR10053' ), true ) ) {
				return new WP_Error( 'hub_zp', self::error_message( $res ), array( 'status' => 400 ) );
			}
			return array(
				'message' => sprintf( __( 'Kimlik bilgileri alındı. Sorgu yetkisi: %s', 'hub-entegrasyon' ), self::error_message( $res ) ),
			);
		}

		return array(
			'message' => __( 'ZiraatPay bağlantısı doğrulandı.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * Create payment session.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $return_url Callback.
	 * @return array|WP_Error
	 */
	public static function session_token( $settings, $order, $return_url ) {
		$payment_id = (string) $order->get_meta( '_hub_zp_payment_id' );
		if ( ! $payment_id ) {
			$payment_id = 'WC-' . $order->get_id();
			$order->update_meta_data( '_hub_zp_payment_id', $payment_id );
			$order->save();
		}

		$customer = $order->get_user_id() ? 'user-' . $order->get_user_id() : 'guest-' . $order->get_id();
		$ip       = class_exists( 'WC_Geolocation' ) ? WC_Geolocation::get_ip_address() : ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1' );
		$ua       = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : 'HubEntegrasyon';
		$name     = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		$phone    = preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );

		$params = array(
			'ACTION'             => 'SESSIONTOKEN',
			'SESSIONTYPE'        => 'PAYMENTSESSION',
			'MERCHANT'           => $settings['merchant'],
			'MERCHANTUSER'       => $settings['merchant_user'],
			'MERCHANTPASSWORD'   => $settings['merchant_password'],
			'MERCHANTPAYMENTID'  => $payment_id,
			'AMOUNT'             => self::amount( $order->get_total() ),
			'CURRENCY'           => $order->get_currency() ?: 'TRY',
			'RETURNURL'          => $return_url,
			'CUSTOMER'           => $customer,
			'CUSTOMERNAME'       => $name ? $name : ( $order->get_billing_email() ?: $customer ),
			'CUSTOMEREMAIL'      => $order->get_billing_email(),
			'CUSTOMERPHONE'      => $phone,
			'CUSTOMERIP'         => $ip,
			'CUSTOMERUSERAGENT'  => $ua,
			'LANGUAGE'           => 'tr',
			'SESSIONEXPIRY'      => '2h',
			'BILLTOADDRESSLINE'  => $order->get_billing_address_1(),
			'BILLTOCITY'         => $order->get_billing_city(),
			'BILLTOPOSTALCODE'   => $order->get_billing_postcode(),
			'BILLTOCOUNTRY'      => self::country3( $order->get_billing_country() ),
			'BILLTOPHONE'        => $phone,
			'SHIPTOADDRESSLINE'  => $order->get_shipping_address_1() ?: $order->get_billing_address_1(),
			'SHIPTOCITY'         => $order->get_shipping_city() ?: $order->get_billing_city(),
			'SHIPTOPOSTALCODE'   => $order->get_shipping_postcode() ?: $order->get_billing_postcode(),
			'SHIPTOCOUNTRY'      => self::country3( $order->get_shipping_country() ?: $order->get_billing_country() ),
			'SHIPTOPHONE'        => $phone,
		);

		$res = self::request( $settings, $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = self::code( $res );
		if ( '00' !== $code ) {
			// Aynı sipariş no ile kapanmış oturum — yeni id dene.
			if ( in_array( self::error_code( $res ), array( 'ERR10117', 'ERR10250', 'ERR10107' ), true ) ) {
				$payment_id = 'WC-' . $order->get_id() . '-' . wp_generate_password( 6, false, false );
				$order->update_meta_data( '_hub_zp_payment_id', $payment_id );
				$order->save();
				$params['MERCHANTPAYMENTID'] = $payment_id;
				$res = self::request( $settings, $params );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
			}
		}

		if ( ! self::ok( $res ) || empty( $res['sessionToken'] ) ) {
			return new WP_Error( 'hub_zp', self::error_message( $res ) );
		}

		$order->update_meta_data( '_hub_zp_session', $res['sessionToken'] );
		$order->update_meta_data( '_hub_zp_customer', $customer );
		$order->save();

		return array(
			'sessionToken'       => $res['sessionToken'],
			'merchantPaymentId'  => $payment_id,
			'customer'           => $customer,
		);
	}

	/**
	 * Installment options for BIN.
	 *
	 * @param array  $settings Settings.
	 * @param string $bin Card BIN.
	 * @return array
	 */
	public static function installments( $settings, $bin ) {
		$res = self::request(
			$settings,
			array(
				'ACTION'           => 'QUERYINSTALLMENT',
				'MERCHANT'         => $settings['merchant'],
				'MERCHANTUSER'     => $settings['merchant_user'],
				'MERCHANTPASSWORD' => $settings['merchant_password'],
				'BIN'              => substr( preg_replace( '/\D+/', '', $bin ), 0, 8 ),
			)
		);
		if ( is_wp_error( $res ) || ! self::ok( $res ) ) {
			return array( 1 );
		}

		$counts = array( 1 );
		$lists  = array();
		if ( ! empty( $res['paymentSystemList'] ) && is_array( $res['paymentSystemList'] ) ) {
			$lists = $res['paymentSystemList'];
		} elseif ( ! empty( $res['installmentPaymentSystem']['installmentList'] ) ) {
			$lists = array( $res['installmentPaymentSystem'] );
		}

		foreach ( $lists as $sys ) {
			foreach ( ( $sys['installmentList'] ?? array() ) as $row ) {
				$c = $row['count'] ?? '';
				if ( is_numeric( $c ) ) {
					$counts[] = (int) $c;
				}
			}
		}

		$counts = array_values( array_unique( array_filter( $counts ) ) );
		sort( $counts, SORT_NUMERIC );
		return $counts ? $counts : array( 1 );
	}

	/**
	 * Query transaction status.
	 *
	 * @param array  $settings Settings.
	 * @param string $payment_id Merchant payment id.
	 * @param string $pg_tran_id Bank transaction id.
	 * @return array|WP_Error
	 */
	public static function query_transaction( $settings, $payment_id = '', $pg_tran_id = '' ) {
		$params = array(
			'ACTION'           => 'QUERYTRANSACTION',
			'MERCHANT'         => $settings['merchant'],
			'MERCHANTUSER'     => $settings['merchant_user'],
			'MERCHANTPASSWORD' => $settings['merchant_password'],
		);
		if ( $pg_tran_id ) {
			$params['PGTRANID'] = $pg_tran_id;
		}
		if ( $payment_id ) {
			$params['MERCHANTPAYMENTID'] = $payment_id;
		}

		$res = self::request( $settings, $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! self::ok( $res ) ) {
			return new WP_Error( 'hub_zp', self::error_message( $res ) );
		}
		return $res;
	}

	/**
	 * Refund.
	 *
	 * @param array  $settings Settings.
	 * @param string $pg_tran_id Bank id.
	 * @param string $payment_id Merchant payment id.
	 * @param string $amount Amount.
	 * @param string $currency Currency.
	 * @return array|WP_Error
	 */
	public static function refund( $settings, $pg_tran_id, $payment_id, $amount, $currency = 'TRY' ) {
		$params = array(
			'ACTION'           => 'REFUND',
			'MERCHANT'         => $settings['merchant'],
			'MERCHANTUSER'     => $settings['merchant_user'],
			'MERCHANTPASSWORD' => $settings['merchant_password'],
			'AMOUNT'           => self::amount( $amount ),
			'CURRENCY'         => $currency ? $currency : 'TRY',
		);
		if ( $pg_tran_id ) {
			$params['PGTRANID'] = $pg_tran_id;
		}
		if ( $payment_id ) {
			$params['MERCHANTPAYMENTID'] = $payment_id;
		}

		$res = self::request( $settings, $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! self::ok( $res ) ) {
			return new WP_Error( 'hub_zp', self::error_message( $res ) );
		}
		return $res;
	}

	/**
	 * Verify callback hash.
	 *
	 * @param array  $posted Callback fields.
	 * @param string $secret Merchant secret.
	 * @return bool
	 */
	public static function verify_hash( $posted, $secret ) {
		if ( '' === (string) $secret ) {
			return false;
		}
		$p     = array_change_key_case( $posted, CASE_LOWER );
		$given = $p['sdsha512'] ?? '';
		if ( ! $given ) {
			return false;
		}
		$raw = implode(
			'|',
			array(
				$p['merchantpaymentid'] ?? '',
				$p['customerid'] ?? '',
				$p['sessiontoken'] ?? '',
				$p['responsecode'] ?? '',
				$p['random'] ?? '',
				$secret,
			)
		);
		return hash_equals( strtolower( hash( 'sha512', $raw ) ), strtolower( $given ) );
	}

	/**
	 * Approved?
	 *
	 * @param array $res Response.
	 * @return bool
	 */
	public static function ok( $res ) {
		return '00' === self::code( $res );
	}

	/**
	 * Response code.
	 *
	 * @param array $res Response.
	 * @return string
	 */
	public static function code( $res ) {
		return (string) ( $res['responseCode'] ?? $res['RESPONSECODE'] ?? '' );
	}

	/**
	 * Error code.
	 *
	 * @param array $res Response.
	 * @return string
	 */
	public static function error_code( $res ) {
		return (string) ( $res['errorCode'] ?? $res['ERRORCODE'] ?? '' );
	}

	/**
	 * Human error.
	 *
	 * @param array $res Response.
	 * @return string
	 */
	public static function error_message( $res ) {
		$msg = $res['errorMsg'] ?? $res['ERROR'] ?? $res['responseMsg'] ?? $res['RESPONSEMSG'] ?? '';
		$code = self::error_code( $res );
		if ( $code && $msg ) {
			return $code . ': ' . $msg;
		}
		return $msg ? (string) $msg : __( 'ZiraatPay işlemi başarısız.', 'hub-entegrasyon' );
	}

	/**
	 * Format amount.
	 *
	 * @param float|string $amount Amount.
	 * @return string
	 */
	public static function amount( $amount ) {
		return number_format( (float) $amount, 2, '.', '' );
	}

	/**
	 * ISO-3166-1 alpha-3.
	 *
	 * @param string $alpha2 WC country.
	 * @return string
	 */
	public static function country3( $alpha2 ) {
		$map = array(
			'TR' => 'TUR',
			'DE' => 'DEU',
			'US' => 'USA',
			'GB' => 'GBR',
			'FR' => 'FRA',
			'NL' => 'NLD',
			'AZ' => 'AZE',
		);
		$c = strtoupper( (string) $alpha2 );
		return $map[ $c ] ?? ( $c ? $c : 'TUR' );
	}

	/**
	 * Form POST to API.
	 *
	 * @param array $settings Settings.
	 * @param array $params Params.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $params ) {
		$response = wp_remote_post(
			self::api_url( $settings ),
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
					'Accept'       => 'application/json',
				),
				'body'    => array_filter(
					$params,
					static function ( $value ) {
						return null !== $value && '' !== $value;
					}
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'hub_zp', __( 'ZiraatPay JSON yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		return $json;
	}
}
