<?php
/**
 * VatanSMS REST.
 *
 * https://www.vatansms.net/sms-api
 * Credentials live in the JSON body, not a header.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Vatansms
 */
class Hub_API_Vatansms {

	const SENDERS = 'https://api.vatansms.net/api/v1/senders';
	const SEND    = 'https://api.vatansms.net/api/v1/1toN';

	/**
	 * Confirm the API user and that the sender title exists.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['api_id'] ) || empty( $settings['api_key'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'API ID ve API anahtarı gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$data = self::post( $settings, self::SENDERS, array() );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$names  = self::names( $data );
		$sender = isset( $settings['sender'] ) ? trim( (string) $settings['sender'] ) : '';
		if ( '' !== $sender && $names && ! in_array( $sender, $names, true ) ) {
			return new WP_Error( 'hub_vatansms', __( 'Gönderici adı hesapta yok. VatanSMS başlıklarından birini yazın.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$note = $names ? implode( ', ', $names ) : __( 'liste boş', 'hub-entegrasyon' );
		return array(
			'message' => sprintf(
				/* translators: %s: sender titles */
				__( 'VatanSMS bağlantısı tamam. Başlıklar: %s', 'hub-entegrasyon' ),
				$note
			),
		);
	}

	/**
	 * One message, one number. 1-N endpoint.
	 *
	 * @param array  $settings Settings.
	 * @param string $phone Phone.
	 * @param string $message Message.
	 * @return string|WP_Error Report id.
	 */
	public static function send( $settings, $phone, $message ) {
		$sender = isset( $settings['sender'] ) ? trim( (string) $settings['sender'] ) : '';
		$no     = self::phone( $phone );
		if ( '' === $sender || '' === $no || '' === trim( $message ) ) {
			return new WP_Error( 'hub_vatansms', __( 'Gönderici adı, numara veya metin eksik.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$type = isset( $settings['message_type'] ) ? (string) $settings['message_type'] : 'turkce';
		if ( ! in_array( $type, array( 'normal', 'turkce' ), true ) ) {
			$type = 'turkce';
		}
		$content = isset( $settings['message_content_type'] ) ? (string) $settings['message_content_type'] : 'bilgi';
		if ( ! in_array( $content, array( 'bilgi', 'ticari' ), true ) ) {
			$content = 'bilgi';
		}
		$data = self::post(
			$settings,
			self::SEND,
			array(
				'sender'               => $sender,
				'message_type'         => $type,
				'message'              => $message,
				'message_content_type' => $content,
				'phones'               => array( $no ),
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( isset( $data['data']['id'] ) ) {
			return (string) $data['data']['id'];
		}
		if ( isset( $data['id'] ) ) {
			return (string) $data['id'];
		}
		return 'ok';
	}

	/**
	 * Same text to many numbers. 1-N.
	 *
	 * @param array         $settings Settings.
	 * @param array<int,string> $phones Phones.
	 * @param string        $message Message.
	 * @return string|WP_Error
	 */
	public static function send_many( $settings, $phones, $message ) {
		$sender = isset( $settings['sender'] ) ? trim( (string) $settings['sender'] ) : '';
		$nos    = array();
		foreach ( $phones as $phone ) {
			$no = self::phone( $phone );
			if ( '' !== $no ) {
				$nos[] = $no;
			}
		}
		if ( '' === $sender || ! $nos || '' === trim( $message ) ) {
			return new WP_Error( 'hub_vatansms', __( 'Gönderici adı, numara veya metin eksik.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$type = isset( $settings['message_type'] ) ? (string) $settings['message_type'] : 'turkce';
		if ( ! in_array( $type, array( 'normal', 'turkce' ), true ) ) {
			$type = 'turkce';
		}
		$content = isset( $settings['message_content_type'] ) ? (string) $settings['message_content_type'] : 'bilgi';
		if ( ! in_array( $content, array( 'bilgi', 'ticari' ), true ) ) {
			$content = 'bilgi';
		}
		$data = self::post(
			$settings,
			self::SEND,
			array(
				'sender'               => $sender,
				'message_type'         => $type,
				'message'              => $message,
				'message_content_type' => $content,
				'phones'               => $nos,
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( isset( $data['data']['id'] ) ) {
			return (string) $data['data']['id'];
		}
		if ( isset( $data['id'] ) ) {
			return (string) $data['id'];
		}
		return 'ok';
	}

	/**
	 * 5xxxxxxxxx.
	 *
	 * @param string $raw Raw phone.
	 * @return string
	 */
	public static function phone( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( 0 === strpos( $digits, '90' ) && strlen( $digits ) >= 12 ) {
			return substr( $digits, -10 );
		}
		if ( 0 === strpos( $digits, '0' ) && 11 === strlen( $digits ) ) {
			return substr( $digits, 1 );
		}
		return $digits;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $url URL.
	 * @param array  $extra Extra body fields.
	 * @return array|WP_Error
	 */
	protected static function post( $settings, $url, $extra ) {
		$body = array_merge(
			array(
				'api_id'  => (string) $settings['api_id'],
				'api_key' => (string) $settings['api_key'],
			),
			$extra
		);
		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$raw  = wp_remote_retrieve_body( $res );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'hub_vatansms', __( 'VatanSMS cevabı okunamadı.', 'hub-entegrasyon' ), array( 'status' => 502 ) );
		}
		$ok = true;
		if ( array_key_exists( 'status', $data ) ) {
			$ok = true === $data['status'] || 'success' === $data['status'] || 1 === $data['status'] || '1' === (string) $data['status'];
		}
		if ( ! $ok || wp_remote_retrieve_response_code( $res ) >= 400 ) {
			$msg = isset( $data['message'] ) ? (string) $data['message'] : __( 'VatanSMS isteği reddedildi.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_vatansms', $msg, array( 'status' => 400 ) );
		}
		return $data;
	}

	/**
	 * @param array $data Response.
	 * @return array<int,string>
	 */
	protected static function names( $data ) {
		$rows = array();
		if ( isset( $data['data'] ) && is_array( $data['data'] ) ) {
			$rows = $data['data'];
		} elseif ( isset( $data['senders'] ) && is_array( $data['senders'] ) ) {
			$rows = $data['senders'];
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( is_string( $row ) ) {
				$out[] = $row;
			} elseif ( is_array( $row ) ) {
				foreach ( array( 'sender', 'title', 'name' ) as $key ) {
					if ( ! empty( $row[ $key ] ) ) {
						$out[] = (string) $row[ $key ];
						break;
					}
				}
			}
		}
		return $out;
	}
}
