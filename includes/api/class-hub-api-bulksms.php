<?php
/**
 * BulkSMS JSON API v1.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Bulksms
 */
class Hub_API_Bulksms {

	const SEND    = 'https://api.bulksms.com/v1/messages';
	const PROFILE = 'https://api.bulksms.com/v1/profile';

	/**
	 * Read the account profile. No SMS is sent.
	 *
	 * @param array<string,mixed> $settings Card settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$response = self::request( 'GET', self::PROFILE, $settings, null );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return true;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @param string              $phone Phone.
	 * @param string              $text Message.
	 * @param string              $ref Client reference.
	 * @return string|WP_Error Message id.
	 */
	public static function send( $settings, $phone, $text, $ref = '' ) {
		$sent = self::send_many( $settings, array( $phone ), $text, $ref );
		return $sent;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @param array<int,string>   $phones Phones.
	 * @param string              $text Message.
	 * @param string              $ref Client reference.
	 * @return string|WP_Error
	 */
	public static function send_many( $settings, $phones, $text, $ref = '' ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return new WP_Error( 'hub_bulksms', __( 'SMS metni boş.', 'hub-entegrasyon' ) );
		}
		$rows = array();
		foreach ( $phones as $phone ) {
			$to = self::e164( $phone );
			if ( '' === $to ) {
				continue;
			}
			$item = array(
				'to'   => $to,
				'body' => $text,
			);
			$from = isset( $settings['from'] ) ? trim( (string) $settings['from'] ) : '';
			if ( '' !== $from ) {
				$item['from'] = $from;
			}
			if ( '' !== $ref ) {
				$clean = preg_replace( '/[^A-Za-z0-9_-]/', '', $ref );
				if ( is_string( $clean ) && '' !== $clean ) {
					$item['userSuppliedId'] = substr( $clean, 0, 40 );
				}
			}
			$rows[] = $item;
		}
		if ( ! $rows ) {
			return new WP_Error( 'hub_bulksms', __( 'Geçerli numara yok.', 'hub-entegrasyon' ) );
		}
		$first = '';
		foreach ( array_chunk( $rows, 100 ) as $chunk ) {
			$data = self::request( 'POST', self::SEND . '?auto-unicode=true', $settings, $chunk );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			if ( '' === $first && is_array( $data ) && isset( $data[0]['id'] ) ) {
				$first = (string) $data[0]['id'];
			}
		}
		return '' !== $first ? $first : 'ok';
	}

	/**
	 * @param string                    $method GET or POST.
	 * @param string                    $url URL.
	 * @param array<string,mixed>       $settings Settings.
	 * @param array<int,mixed>|null     $body JSON body.
	 * @return array<mixed>|true|WP_Error
	 */
	protected static function request( $method, $url, $settings, $body ) {
		$token  = isset( $settings['token_id'] ) ? trim( (string) $settings['token_id'] ) : '';
		$secret = isset( $settings['token_secret'] ) ? trim( (string) $settings['token_secret'] ) : '';
		if ( '' === $token || '' === $secret ) {
			return new WP_Error( 'hub_bulksms', __( 'BulkSMS token bilgisi eksik.', 'hub-entegrasyon' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $token . ':' . $secret ),
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ( 'GET' === $method && 200 === $code ) || ( 'POST' === $method && 201 === $code ) ) {
			return is_array( $json ) ? $json : true;
		}
		$text = '';
		if ( is_array( $json ) && isset( $json['detail'] ) ) {
			$text = (string) $json['detail'];
		} elseif ( is_array( $json ) && isset( $json['title'] ) ) {
			$text = (string) $json['title'];
		}
		if ( '' === $text && 401 === $code ) {
			$text = __( 'BulkSMS token reddedildi.', 'hub-entegrasyon' );
		}
		if ( '' === $text ) {
			$text = sprintf( __( 'BulkSMS %d döndü.', 'hub-entegrasyon' ), $code );
		}
		return new WP_Error( 'hub_bulksms', $text );
	}

	/**
	 * @param string $raw Phone.
	 * @return string E.164 or empty.
	 */
	protected static function e164( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return '';
		}
		if ( 10 === strlen( $digits ) && '5' === $digits[0] ) {
			return '+90' . $digits;
		}
		if ( 11 === strlen( $digits ) && '05' === substr( $digits, 0, 2 ) ) {
			return '+90' . substr( $digits, 1 );
		}
		if ( 12 === strlen( $digits ) && 0 === strpos( $digits, '90' ) ) {
			return '+' . $digits;
		}
		if ( strlen( $digits ) >= 8 && strlen( $digits ) <= 15 ) {
			return '+' . $digits;
		}
		return '';
	}
}
