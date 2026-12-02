<?php
/**
 * Kuveyt Türk KTPay client (kt-payment-module ile aynı uçlar).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Kuveytturk
 */
class Hub_API_Kuveytturk {

	const ONUS_TEST        = 'https://boatest.kuveytturk.com.tr/boa.virtualpos.services/KTPay/IsOnusCard';
	const ONUS_LIVE        = 'https://sanalpos.kuveytturk.com.tr/ServiceGateWay/KTPay/IsOnusCard';
	const INST_TEST        = 'https://boatest.kuveytturk.com.tr/boa.virtualpos.services/KTPay/GetMerchantInstallmentDefinition';
	const INST_LIVE        = 'https://sanalpos.kuveytturk.com.tr/ServiceGateWay/KTPay/GetMerchantInstallmentDefinition';
	const TD_TEST          = 'https://boatest.kuveytturk.com.tr/boa.virtualpos.services/KTPay/Payment';
	const TD_LIVE          = 'https://sanalpos.kuveytturk.com.tr/ServiceGateWay/KTPay/Payment';
	const NTD_TEST         = 'https://boatest.kuveytturk.com.tr/boa.virtualpos.services/Home/Non3DPayGate';
	const NTD_LIVE         = 'https://sanalpos.kuveytturk.com.tr/ServiceGateWay/Home/Non3DPayGate';
	const PROVISION_TEST   = 'https://boatest.kuveytturk.com.tr/boa.virtualpos.services/KTPay/Provision';
	const PROVISION_LIVE   = 'https://sanalpos.kuveytturk.com.tr/ServiceGateWay/KTPay/Provision';
	const RATES_OPTION     = 'hub_kuveytturk_rates';
	const INSTALL_OPTION   = 'hub_kuveytturk_installments';

	/**
	 * Test credentials + optional installment sync.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['merchant_id'] ) || empty( $settings['customer_id'] ) || empty( $settings['api_username'] ) || empty( $settings['api_password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Üye işyeri, müşteri no, kullanıcı ve şifre gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}

		$sync = self::sync_installments( $settings );
		if ( is_wp_error( $sync ) ) {
			return array(
				'message' => sprintf( __( 'Kimlik bilgileri kayıtlı. Taksit tanımı alınamadı: %s', 'hub-entegrasyon' ), $sync->get_error_message() ),
			);
		}

		$count = is_array( $sync ) ? count( $sync ) : 0;
		return array(
			'message' => $count
				? sprintf( __( 'Kuveyt Türk bağlantısı hazır. %d taksit tanımı alındı.', 'hub-entegrasyon' ), $count )
				: __( 'Kuveyt Türk kimlik bilgileri kayıtlı.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * Fetch installment definition from bank.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function sync_installments( $settings ) {
		$res = self::post_json(
			self::is_live( $settings ) ? self::INST_LIVE : self::INST_TEST,
			array( 'merchantId' => (int) $settings['merchant_id'] )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['success'] ) || empty( $res['value'] ) || ! is_array( $res['value'] ) ) {
			return new WP_Error( 'hub_kt', __( 'Taksit tanımı dönmedi.', 'hub-entegrasyon' ) );
		}

		$counts = array_values( $res['value'] );
		$rates  = self::init_rates( $counts );
		$stored = get_option( self::RATES_OPTION, array() );
		if ( is_array( $stored ) && $stored ) {
			foreach ( $rates as $i => $row ) {
				if ( isset( $stored[ $i ] ) ) {
					$rates[ $i ] = $stored[ $i ];
				}
			}
		}
		update_option( self::INSTALL_OPTION, $counts, false );
		update_option( self::RATES_OPTION, $rates, false );
		return $counts;
	}

	/**
	 * Whether card is on-us (taksit için).
	 *
	 * @param array  $settings Settings.
	 * @param string $card Card number.
	 * @return bool
	 */
	public static function is_onus( $settings, $card ) {
		$res = self::post_json(
			self::is_live( $settings ) ? self::ONUS_LIVE : self::ONUS_TEST,
			array( 'cardNumber' => $card )
		);
		if ( is_wp_error( $res ) ) {
			return false;
		}
		return ! empty( $res['success'] ) && ! empty( $res['value'] );
	}

	/**
	 * Send 3D payment, return HTML or error.
	 *
	 * @param array $params Payment params.
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function pay_3d( $params, $settings ) {
		$body = self::build_3d_body( $params );
		$url  = self::is_live( $settings ) ? self::TD_LIVE : self::TD_TEST;
		$raw  = self::post_raw( $url, $body, true );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		return array( 'html' => $raw );
	}

	/**
	 * Non-3D sale.
	 *
	 * @param array $params Payment params.
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function pay_non3d( $params, $settings ) {
		$xml = self::build_non3d_xml( $params );
		$url = self::is_live( $settings ) ? self::NTD_LIVE : self::NTD_TEST;
		$raw = self::post_raw( $url, $xml, false );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		libxml_use_internal_errors( true );
		$doc = simplexml_load_string( $raw );
		if ( ! $doc ) {
			return new WP_Error( 'hub_kt', __( 'Banka XML yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		$code = (string) $doc->ResponseCode;
		$msg  = (string) $doc->ResponseMessage;
		if ( '00' !== $code ) {
			return new WP_Error( 'hub_kt', $msg ? $msg : __( 'Ödeme reddedildi.', 'hub-entegrasyon' ) );
		}
		return array(
			'code'    => $code,
			'message' => $msg,
		);
	}

	/**
	 * 3D provision after ACS.
	 *
	 * @param array $params Callback params.
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function provision( $params, $settings ) {
		$amount = self::amount_kurus( $params['amount'] );
		$hash   = self::hash_data( $params['merchant_id'] . $params['merchant_order_id'] . $amount . $params['api_user_name'], $params['api_user_password'] );
		$body   = wp_json_encode(
			array(
				'language'        => 1,
				'merchantId'      => $params['merchant_id'],
				'customerId'      => $params['customer_id'],
				'username'        => $params['api_user_name'],
				'hashData'        => $hash,
				'amount'          => $amount,
				'orderId'         => $params['order_id'],
				'merchantOrderId' => $params['merchant_order_id'],
				'successUrl'      => $params['success_url'] ?? '',
				'failUrl'         => $params['fail_url'] ?? '',
				'md'              => $params['md'],
			)
		);
		$url = self::is_live( $settings ) ? self::PROVISION_LIVE : self::PROVISION_TEST;
		$res = self::post_json_raw( $url, $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ( $res['ResponseCode'] ?? '' ) !== '00' ) {
			return new WP_Error( 'hub_kt', $res['ResponseMessage'] ?? __( 'Provizyon başarısız.', 'hub-entegrasyon' ) );
		}
		return $res;
	}

	/**
	 * Currency numeric code.
	 *
	 * @param string $currency WC currency.
	 * @return string
	 */
	public static function currency_code( $currency ) {
		$map = array(
			'TRY' => '0949',
			'TL'  => '0949',
			'USD' => '0840',
			'EUR' => '0978',
		);
		return $map[ $currency ] ?? '0949';
	}

	/**
	 * Amount in kuruş string.
	 *
	 * @param float|string $amount Amount.
	 * @return string
	 */
	public static function amount_kurus( $amount ) {
		$n = (float) $amount * 100;
		return (string) (int) round( $n );
	}

	/**
	 * Hash (KTPay).
	 *
	 * @param string $value Value.
	 * @param string $password Password.
	 * @return string
	 */
	public static function hash_data( $value, $password ) {
		$hash_password = base64_encode( hash( 'sha1', $password, true ) );
		$input         = hash_hmac( 'sha512', $value . $hash_password, $hash_password, true );
		return base64_encode( $input );
	}

	/**
	 * Price table for receipt.
	 *
	 * @param float $price Order total.
	 * @return array
	 */
	public static function price_table( $price ) {
		$counts = get_option( self::INSTALL_OPTION, array() );
		$rates  = get_option( self::RATES_OPTION, array() );
		if ( ! is_array( $counts ) || count( $counts ) < 2 ) {
			return array();
		}
		$table = array();
		for ( $i = 1; $i <= count( $counts ); $i++ ) {
			$pct   = isset( $rates[ $i ]['value'] ) ? (float) $rates[ $i ]['value'] : 0;
			$total = number_format( ( ( 100 + $pct ) * $price ) / 100, 2, '.', '' );
			$table[ $i ] = array(
				'active'  => ! empty( $rates[ $i ]['active'] ) || 1 === $i,
				'total'   => $total,
				'monthly' => number_format( (float) $total / $i, 2, '.', '' ),
				'rate'    => $pct,
			);
		}
		if ( isset( $table[1] ) ) {
			$table[1]['active'] = 1;
		}
		return $table;
	}

	/**
	 * Total with installment rate.
	 *
	 * @param float $price Base.
	 * @param int   $installment Count.
	 * @return string
	 */
	public static function total_with_rate( $price, $installment ) {
		$rates = get_option( self::RATES_OPTION, array() );
		$pct   = isset( $rates[ $installment ]['value'] ) ? (float) $rates[ $installment ]['value'] : 0;
		return number_format( ( ( 100 + $pct ) * $price ) / 100, 2, '.', '' );
	}

	/**
	 * Live?
	 *
	 * @param array $settings Settings.
	 * @return bool
	 */
	public static function is_live( $settings ) {
		$env = $settings['environment'] ?? 'test';
		return in_array( $env, array( 'live', 'PROD' ), true );
	}

	/**
	 * Init zero rates.
	 *
	 * @param array $counts Counts.
	 * @return array
	 */
	protected static function init_rates( $counts ) {
		$out = array();
		for ( $i = 1; $i <= count( $counts ); $i++ ) {
			$out[ $i ] = array(
				'value'  => 0.0,
				'active' => 1 === $i ? 1 : 0,
			);
		}
		return $out;
	}

	/**
	 * 3D JSON body.
	 *
	 * @param array $p Params.
	 * @return string
	 */
	protected static function build_3d_body( $p ) {
		$amount = self::amount_kurus( $p['amount'] );
		$hash   = self::hash_data( $p['merchant_id'] . $p['merchant_order_id'] . $amount . $p['success_url'] . $p['fail_url'] . $p['api_user_name'], $p['api_user_password'] );
		$phone  = preg_replace( '/\D+/', '', (string) $p['phone_number'] );
		$phone  = substr( $phone, -10 );

		$customer = array(
			'ipAddress' => $p['customer_ip'],
		);
		if ( $p['customer_mail'] ) {
			$customer['email'] = $p['customer_mail'];
		}
		if ( $phone ) {
			$customer['phoneNumber'] = array(
				'cc'         => '90',
				'subscriber' => $phone,
			);
		}

		return wp_json_encode(
			array(
				'paymentType'      => 1,
				'language'         => 1,
				'merchantOrderId'  => $p['merchant_order_id'],
				'successUrl'       => $p['success_url'],
				'failUrl'          => $p['fail_url'],
				'merchantId'       => (int) $p['merchant_id'],
				'customerId'       => (int) $p['customer_id'],
				'username'         => $p['api_user_name'],
				'hashData'         => $hash,
				'amount'           => $amount,
				'currency'         => $p['currency_code'],
				'installmentCount' => (int) $p['installment_count'],
				'customer'         => $customer,
				'card'             => array(
					'cardNumber'     => $p['card_number'],
					'cardHolderName' => $p['card_holder_name'],
					'expireMonth'    => $p['card_expire_month'],
					'expireYear'     => $p['card_expire_year'],
					'securityCode'   => $p['card_cvv'],
				),
			)
		);
	}

	/**
	 * Non-3D XML.
	 *
	 * @param array $p Params.
	 * @return string
	 */
	protected static function build_non3d_xml( $p ) {
		$amount = self::amount_kurus( $p['amount'] );
		$hash   = self::hash_data( $p['merchant_id'] . $p['merchant_order_id'] . $amount . $p['success_url'] . $p['fail_url'] . $p['api_user_name'], $p['api_user_password'] );
		$inst   = (int) $p['installment_count'] > 1 ? (int) $p['installment_count'] : 1;

		return '<KuveytTurkVPosMessage xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xmlns:xsd="http://www.w3.org/2001/XMLSchema">'
			. '<HashData>' . esc_html( $hash ) . '</HashData>'
			. '<MerchantId>' . esc_html( $p['merchant_id'] ) . '</MerchantId>'
			. '<CustomerId>' . esc_html( $p['customer_id'] ) . '</CustomerId>'
			. '<UserName>' . esc_html( $p['api_user_name'] ) . '</UserName>'
			. '<CardNumber>' . esc_html( $p['card_number'] ) . '</CardNumber>'
			. '<CardExpireDateYear>' . esc_html( $p['card_expire_year'] ) . '</CardExpireDateYear>'
			. '<CardExpireDateMonth>' . esc_html( $p['card_expire_month'] ) . '</CardExpireDateMonth>'
			. '<CardCVV2>' . esc_html( $p['card_cvv'] ) . '</CardCVV2>'
			. '<CardHolderName>' . esc_html( $p['card_holder_name'] ) . '</CardHolderName>'
			. '<BatchID>0</BatchID><TransactionType>Sale</TransactionType>'
			. '<InstallmentCount>' . $inst . '</InstallmentCount>'
			. '<InstallmentMaturityCommisionFlag>0</InstallmentMaturityCommisionFlag>'
			. '<Amount>' . $amount . '</Amount><DisplayAmount>' . $amount . '</DisplayAmount>'
			. '<CurrencyCode>' . esc_html( $p['currency_code'] ) . '</CurrencyCode>'
			. '<MerchantOrderId>' . esc_html( $p['merchant_order_id'] ) . '</MerchantOrderId>'
			. '<TransactionSecurity>1</TransactionSecurity><TransactionSide>Sale</TransactionSide>'
			. '</KuveytTurkVPosMessage>';
	}

	/**
	 * JSON POST decode.
	 *
	 * @param string $url URL.
	 * @param array  $body Body.
	 * @return array|WP_Error
	 */
	protected static function post_json( $url, $body ) {
		return self::post_json_raw( $url, wp_json_encode( $body ) );
	}

	/**
	 * JSON POST with raw string.
	 *
	 * @param string $url URL.
	 * @param string $body Body.
	 * @return array|WP_Error
	 */
	protected static function post_json_raw( $url, $body ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type' => 'application/json',
					'User-Agent'   => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : 'HubEntegrasyon',
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$json = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'hub_kt', __( 'Banka JSON yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		return $json;
	}

	/**
	 * Raw POST.
	 *
	 * @param string $url URL.
	 * @param string $body Body.
	 * @param bool   $json JSON content-type.
	 * @return string|WP_Error
	 */
	protected static function post_raw( $url, $body, $json ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 60,
				'headers' => array(
					'Content-Type' => $json ? 'application/json' : 'text/plain',
					'User-Agent'   => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : 'HubEntegrasyon',
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return wp_remote_retrieve_body( $response );
	}
}
