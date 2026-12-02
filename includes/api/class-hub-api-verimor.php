<?php
/**
 * Verimor SMS and WhatsApp.
 *
 * SMS: https://sms.verimor.com.tr/v2/send.json
 * WhatsApp: https://wapi.verimor.com.tr/v1/messages/utility
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Verimor
 */
class Hub_API_Verimor {

	const SMS  = 'https://sms.verimor.com.tr';
	const WA   = 'https://wapi.verimor.com.tr';

	/**
	 * List approved sender titles.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['username'] ) || empty( $settings['password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Kullanıcı adı ve API şifresi gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$url = add_query_arg(
			array(
				'username' => (string) $settings['username'],
				'password' => (string) $settings['password'],
			),
			self::SMS . '/v2/headers'
		);
		$res = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = trim( (string) wp_remote_retrieve_body( $res ) );
		if ( $code >= 400 ) {
			return new WP_Error( 'hub_verimor', '' !== $body ? $body : __( 'Verimor kimliği reddedildi.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$list = json_decode( $body, true );
		if ( ! is_array( $list ) ) {
			return new WP_Error( 'hub_verimor', __( 'Başlık listesi okunamadı.', 'hub-entegrasyon' ), array( 'status' => 502 ) );
		}
		$title = isset( $settings['source_addr'] ) ? trim( (string) $settings['source_addr'] ) : '';
		if ( '' !== $title && ! in_array( $title, $list, true ) ) {
			return new WP_Error( 'hub_verimor', __( 'Gönderici adı hesapta yok.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$note = $list ? implode( ', ', $list ) : __( 'başlık yok', 'hub-entegrasyon' );
		return array(
			'message' => sprintf(
				/* translators: %s: titles */
				__( 'Verimor bağlantısı tamam. Başlıklar: %s', 'hub-entegrasyon' ),
				$note
			),
		);
	}

	/**
	 * One SMS. Success body is the campaign id as plain text.
	 *
	 * @param array  $settings Settings.
	 * @param string $phone Phone.
	 * @param string $message Message.
	 * @param string $ref custom_id, max 50.
	 * @return string|WP_Error
	 */
	public static function send( $settings, $phone, $message, $ref = '' ) {
		$header = isset( $settings['source_addr'] ) ? trim( (string) $settings['source_addr'] ) : '';
		$dest   = self::dest( $phone );
		if ( '' === $header || '' === $dest || '' === trim( $message ) ) {
			return new WP_Error( 'hub_verimor', __( 'Başlık, numara veya metin eksik.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$body = array(
			'username'    => (string) $settings['username'],
			'password'    => (string) $settings['password'],
			'source_addr' => $header,
			'datacoding'  => self::coding( $message ),
			'messages'    => array(
				array(
					'dest' => $dest,
					'msg'  => $message,
				),
			),
		);
		if ( 'ticari' === ( $settings['commercial'] ?? 'bilgi' ) ) {
			$body['is_commercial']      = true;
			$body['iys_recipient_type'] = 'BIREYSEL';
		}
		if ( '' !== $ref ) {
			$body['custom_id'] = substr( $ref, 0, 50 );
		}
		$res = wp_remote_post(
			self::SMS . '/v2/send.json',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$raw  = trim( (string) wp_remote_retrieve_body( $res ) );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 400 || '' === $raw ) {
			return new WP_Error( 'hub_verimor', '' !== $raw ? $raw : __( 'Verimor SMS reddedildi.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		return $raw;
	}

	/**
	 * Same text to many numbers. One campaign per call.
	 *
	 * @param array              $settings Settings.
	 * @param array<int,string>  $phones Phones.
	 * @param string             $message Message.
	 * @return string|WP_Error
	 */
	public static function send_many( $settings, $phones, $message ) {
		$header = isset( $settings['source_addr'] ) ? trim( (string) $settings['source_addr'] ) : '';
		$rows   = array();
		foreach ( $phones as $phone ) {
			$dest = self::dest( $phone );
			if ( '' !== $dest ) {
				$rows[] = array(
					'dest' => $dest,
					'msg'  => $message,
				);
			}
		}
		if ( '' === $header || ! $rows || '' === trim( $message ) ) {
			return new WP_Error( 'hub_verimor', __( 'Başlık, numara veya metin eksik.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$body = array(
			'username'    => (string) $settings['username'],
			'password'    => (string) $settings['password'],
			'source_addr' => $header,
			'datacoding'  => self::coding( $message ),
			'messages'    => $rows,
		);
		if ( 'ticari' === ( $settings['commercial'] ?? 'bilgi' ) ) {
			$body['is_commercial']      = true;
			$body['iys_recipient_type'] = 'BIREYSEL';
		}
		$res = wp_remote_post(
			self::SMS . '/v2/send.json',
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$raw  = trim( (string) wp_remote_retrieve_body( $res ) );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 400 || '' === $raw ) {
			return new WP_Error( 'hub_verimor', '' !== $raw ? $raw : __( 'Verimor SMS reddedildi.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		return $raw;
	}

	/**
	 * Approved UTILITY template. 202 is success.
	 *
	 * @param array        $settings Settings.
	 * @param string       $phone Phone.
	 * @param string       $template Template name.
	 * @param array<int,string> $params Body parameters.
	 * @return string|WP_Error Message id.
	 */
	public static function send_utility( $settings, $phone, $template, $params ) {
		if ( empty( $settings['wa_key'] ) ) {
			return new WP_Error( 'hub_verimor', __( 'WhatsApp API anahtarı yok.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$to = self::dest( $phone );
		if ( '' === $to || '' === $template ) {
			return new WP_Error( 'hub_verimor', __( 'WhatsApp numarası veya şablon adı eksik.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$res = wp_remote_post(
			self::WA . '/v1/messages/utility',
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type' => 'application/json',
					'x-api-key'    => (string) $settings['wa_key'],
				),
				'body'    => wp_json_encode(
					array(
						'to'            => $to,
						'template_name' => $template,
						'language'      => 'tr',
						'parameters'    => array_values( array_map( 'strval', $params ) ),
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 202 !== $code ) {
			$msg = __( 'Verimor WhatsApp reddedildi.', 'hub-entegrasyon' );
			if ( is_array( $data ) && isset( $data['detail'] ) && is_string( $data['detail'] ) ) {
				$msg = $data['detail'];
			}
			return new WP_Error( 'hub_verimor', $msg, array( 'status' => 400 ) );
		}
		return is_array( $data ) && isset( $data['id'] ) ? (string) $data['id'] : 'ok';
	}

	/**
	 * 905xxxxxxxxx.
	 *
	 * @param string $raw Raw phone.
	 * @return string
	 */
	public static function dest( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( 10 === strlen( $digits ) ) {
			return '90' . $digits;
		}
		if ( 11 === strlen( $digits ) && '0' === substr( $digits, 0, 1 ) ) {
			return '90' . substr( $digits, 1 );
		}
		return $digits;
	}

	/**
	 * 1 when the text needs the Turkish shift table.
	 *
	 * @param string $message Message.
	 * @return int
	 */
	protected static function coding( $message ) {
		return preg_match( '/[ŞşĞğçıİ]/u', $message ) ? 1 : 0;
	}
}
