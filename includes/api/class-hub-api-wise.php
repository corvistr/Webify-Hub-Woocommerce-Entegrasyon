<?php
/**
 * Wise receive-money flow.
 *
 * The customer pays the shop's Wise account details with an order reference.
 * A signed incoming-transfer webhook completes the order.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_API_Wise {

	const LIVE_KEY = "-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAvO8vXV+JksBzZAY6GhSO\nXdoTCfhXaaiZ+qAbtaDBiu2AGkGVpmEygFmWP4Li9m5+Ni85BhVvZOodM9epgW3F\nbA5Q1SexvAF1PPjX4JpMstak/QhAgl1qMSqEevL8cmUeTgcMuVWCJmlge9h7B1CS\nD4rtlimGZozG39rUBDg6Qt2K+P4wBfLblL0k4C4YUdLnpGYEDIth+i8XsRpFlogx\nCAFyH9+knYsDbR43UJ9shtc42Ybd40Afihj8KnYKXzchyQ42aC8aZ/h5hyZ28yVy\nOj3Vos0VdBIs/gAyJ/4yyQFCXYte64I7ssrlbGRaco4nKF3HmaNhxwyKyJafz19e\nHwIDAQAB\n-----END PUBLIC KEY-----";

	const TEST_KEY = "-----BEGIN PUBLIC KEY-----\nMIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAwpb91cEYuyJNQepZAVfP\nZIlPZfNUefH+n6w9SW3fykqKu938cR7WadQv87oF2VuT+fDt7kqeRziTmPSUhqPU\nys/V2Q1rlfJuXbE+Gga37t7zwd0egQ+KyOEHQOpcTwKmtZ81ieGHynAQzsn1We3j\nwt760MsCPJ7GMT141ByQM+yW1Bx+4SG3IGjXWyqOWrcXsxAvIXkpUD/jK/L958Cg\nnZEgz0BSEh0QxYLITnW1lLokSx/dTianWPFEhMC9BgijempgNXHNfcVirg1lPSyg\nz7KqoKUN0oHqWLr2U1A+7kqrl6O2nx3CKs1bj1hToT1+p4kcMoHXA7kA+VBLUpEs\nVwIDAQAB\n-----END PUBLIC KEY-----";

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function base( $settings ) {
		return 'live' === $settings['environment'] ? 'https://api.wise.com/2026Q3' : 'https://api.wise-sandbox.com/2026Q3';
	}

	/**
	 * Read the profile and subscribe the shop to incoming transfers.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$hook    = function_exists( 'WC' ) && WC() ? WC()->api_request_url( 'hub_wise' ) : home_url( '/?wc-api=hub_wise' );
		$profile = self::profile_id( $settings );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		$result = self::request(
			$settings,
			'POST',
			'/profiles/' . rawurlencode( (string) $profile ) . '/subscriptions',
			array(
				'name'       => 'Hub Entegrasyon gelen odeme',
				'trigger_on' => 'incoming-transfer#credited',
				'delivery'   => array(
					'version' => '2.0.0',
					'url'     => $hook,
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$code = isset( $result['code'] ) ? (int) $result['code'] : 0;
		if ( ( $code >= 200 && $code < 300 ) || 409 === $code ) {
			return true;
		}
		$body = isset( $result['body'] ) ? wp_json_encode( $result['body'] ) : '';
		if ( $code >= 400 && $code < 500 && false !== stripos( $body, 'exist' ) ) {
			return true;
		}
		$msg = self::message( $result );
		return new WP_Error( 'hub_wise', $msg ? $msg : __( 'Gelen ödeme bildirimi açılamadı.', 'hub-entegrasyon' ) );
	}

	/**
	 * Active account details for one currency, plus the payment reference.
	 *
	 * @param array  $settings Settings.
	 * @param string $currency Currency.
	 * @param string $ref      Payment reference.
	 * @return array|WP_Error
	 */
	public static function instructions( $settings, $currency, $ref ) {
		$profile = self::profile_id( $settings );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		$result = self::request( $settings, 'GET', '/profiles/' . rawurlencode( (string) $profile ) . '/account-details' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! isset( $result['code'] ) || $result['code'] < 200 || $result['code'] >= 300 || ! is_array( $result['body'] ) ) {
			$msg = self::message( $result );
			return new WP_Error( 'hub_wise', $msg ? $msg : __( 'Hesap bilgisi alınamadı.', 'hub-entegrasyon' ) );
		}
		$lines = self::lines( $result['body'], $currency );
		if ( ! $lines ) {
			return new WP_Error( 'hub_wise', __( 'Bu para birimi için aktif Wise hesap bilgisi yok.', 'hub-entegrasyon' ) );
		}
		return array(
			'ref'   => $ref,
			'lines' => $lines,
		);
	}

	/**
	 * Verify the Wise signature and read the incoming transfer.
	 *
	 * @param array  $settings Settings.
	 * @param string $raw      Raw body.
	 * @param string $sign     X-Signature-SHA256.
	 * @return array|WP_Error
	 */
	public static function incoming( $settings, $raw, $sign ) {
		$key = 'live' === $settings['environment'] ? self::LIVE_KEY : self::TEST_KEY;
		$ok  = openssl_verify( $raw, base64_decode( $sign ), $key, OPENSSL_ALGO_SHA256 );
		if ( 1 !== $ok ) {
			return new WP_Error( 'hub_wise', __( 'Wise imzası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		$event = json_decode( $raw, true );
		if ( ! is_array( $event ) ) {
			return new WP_Error( 'hub_wise', __( 'Wise bildirimi okunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! isset( $event['event_type'] ) || 'incoming-transfer#credited' !== $event['event_type'] ) {
			return array( 'skip' => true );
		}
		$id = isset( $event['data']['incoming_transfer_id'] ) ? (string) $event['data']['incoming_transfer_id'] : '';
		if ( '' === $id ) {
			return new WP_Error( 'hub_wise', __( 'Gelen transfer numarası yok.', 'hub-entegrasyon' ) );
		}
		$result = self::request( $settings, 'GET', '/incoming-transfers/' . rawurlencode( $id ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! isset( $result['code'] ) || 200 !== (int) $result['code'] || ! is_array( $result['body'] ) ) {
			$msg = self::message( $result );
			return new WP_Error( 'hub_wise', $msg ? $msg : __( 'Gelen transfer okunamadı.', 'hub-entegrasyon' ) );
		}
		$body = $result['body'];
		return array(
			'id'     => $id,
			'text'   => trim( ( isset( $body['unstructuredReference'] ) ? $body['unstructuredReference'] : '' ) . ' ' . ( isset( $body['endToEndId'] ) ? $body['endToEndId'] : '' ) ),
			'money'  => self::money( isset( $body['amounts'] ) ? $body['amounts'] : array() ),
		);
	}

	/**
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function reference( $order_id ) {
		return 'W' . (int) $order_id;
	}

	/**
	 * @param array $settings Settings.
	 * @return int|WP_Error
	 */
	protected static function profile_id( $settings ) {
		if ( '' === $settings['api_token'] ) {
			return new WP_Error( 'hub_wise', __( 'API token gerekli.', 'hub-entegrasyon' ) );
		}
		if ( '' !== $settings['profile_id'] && ctype_digit( (string) $settings['profile_id'] ) ) {
			return (int) $settings['profile_id'];
		}
		$result = self::request( $settings, 'GET', '/profiles' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! isset( $result['code'] ) || $result['code'] < 200 || $result['code'] >= 300 || ! is_array( $result['body'] ) ) {
			$msg = self::message( $result );
			return new WP_Error( 'hub_wise', $msg ? $msg : __( 'Wise profili okunamadı.', 'hub-entegrasyon' ) );
		}
		$list = isset( $result['body'][0] ) ? $result['body'] : array();
		$pick = 0;
		foreach ( $list as $profile ) {
			if ( ! is_array( $profile ) || empty( $profile['id'] ) ) {
				continue;
			}
			$type = isset( $profile['type'] ) ? strtolower( (string) $profile['type'] ) : '';
			if ( 'business' === $type ) {
				return (int) $profile['id'];
			}
			if ( ! $pick ) {
				$pick = (int) $profile['id'];
			}
		}
		if ( ! $pick ) {
			return new WP_Error( 'hub_wise', __( 'Wise profili bulunamadı.', 'hub-entegrasyon' ) );
		}
		return $pick;
	}

	/**
	 * @param array  $accounts Account details.
	 * @param string $currency Currency.
	 * @return array
	 */
	protected static function lines( $accounts, $currency ) {
		$accounts = isset( $accounts[0] ) ? $accounts : array();
		$chosen   = null;
		foreach ( $accounts as $account ) {
			if ( ! is_array( $account ) || ! empty( $account['deprecated'] ) ) {
				continue;
			}
			$code = isset( $account['currency']['code'] ) ? strtoupper( (string) $account['currency']['code'] ) : '';
			if ( $code !== strtoupper( $currency ) || ! isset( $account['status'] ) || 'ACTIVE' !== $account['status'] ) {
				continue;
			}
			$chosen = $account;
			if ( self::has_local( $account ) ) {
				break;
			}
		}
		if ( ! $chosen || empty( $chosen['receiveOptions'] ) || ! is_array( $chosen['receiveOptions'] ) ) {
			return array();
		}
		$option = null;
		foreach ( $chosen['receiveOptions'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$option = $item;
			if ( isset( $item['type'] ) && 'LOCAL' === $item['type'] ) {
				break;
			}
		}
		if ( ! $option || empty( $option['details'] ) || ! is_array( $option['details'] ) ) {
			return array();
		}
		$lines = array();
		foreach ( $option['details'] as $detail ) {
			if ( ! is_array( $detail ) ) {
				continue;
			}
			$label = isset( $detail['title'] ) ? (string) $detail['title'] : ( isset( $detail['type'] ) ? (string) $detail['type'] : '' );
			$value = '';
			foreach ( array( 'body', 'value', 'description' ) as $key ) {
				if ( ! empty( $detail[ $key ] ) && is_string( $detail[ $key ] ) ) {
					$value = $detail[ $key ];
					break;
				}
			}
			if ( '' !== $label && '' !== $value ) {
				$lines[] = array(
					'label' => $label,
					'value' => $value,
				);
			}
		}
		return $lines;
	}

	/**
	 * @param array $account Account.
	 * @return bool
	 */
	protected static function has_local( $account ) {
		if ( empty( $account['receiveOptions'] ) || ! is_array( $account['receiveOptions'] ) ) {
			return false;
		}
		foreach ( $account['receiveOptions'] as $item ) {
			if ( is_array( $item ) && isset( $item['type'] ) && 'LOCAL' === $item['type'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array $amounts Amounts object.
	 * @return array
	 */
	protected static function money( $amounts ) {
		$pairs = array();
		if ( ! is_array( $amounts ) ) {
			return $pairs;
		}
		foreach ( $amounts as $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			$currency = isset( $part['currency'] ) ? strtoupper( (string) $part['currency'] ) : '';
			$value    = null;
			if ( isset( $part['value'] ) && is_array( $part['value'] ) ) {
				$value    = isset( $part['value']['amount'] ) ? $part['value']['amount'] : ( isset( $part['value']['value'] ) ? $part['value']['value'] : null );
				$currency = isset( $part['value']['currency'] ) ? strtoupper( (string) $part['value']['currency'] ) : $currency;
			} elseif ( isset( $part['value'] ) ) {
				$value = $part['value'];
			} elseif ( isset( $part['amount'] ) ) {
				$value = $part['amount'];
			}
			if ( '' !== $currency && null !== $value && is_numeric( $value ) ) {
				$pairs[] = array(
					'currency' => $currency,
					'amount'   => (float) $value,
				);
			}
		}
		return $pairs;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $method   HTTP method.
	 * @param string $path     Path.
	 * @param array  $body     JSON body.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $path, $body = null ) {
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $settings['api_token'],
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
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
	 * @param array $result Result.
	 * @return string
	 */
	protected static function message( $result ) {
		if ( ! isset( $result['body'] ) || ! is_array( $result['body'] ) ) {
			return '';
		}
		if ( ! empty( $result['body']['message'] ) && is_string( $result['body']['message'] ) ) {
			return $result['body']['message'];
		}
		if ( ! empty( $result['body']['error'] ) && is_string( $result['body']['error'] ) ) {
			return $result['body']['error'];
		}
		return '';
	}
}
