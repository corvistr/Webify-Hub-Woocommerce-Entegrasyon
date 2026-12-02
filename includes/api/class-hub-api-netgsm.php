<?php
/**
 * Netgsm SMS, OTP SMS and WhatsApp OTP.
 *
 * REST v2: https://www.netgsm.com.tr/dokuman/#api-dokumani
 * Basic auth is the API sub-user (abonelik no + şifre).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Netgsm
 */
class Hub_API_Netgsm {

	const SEND    = 'https://api.netgsm.com.tr/sms/rest/v2/send';
	const OTP     = 'https://api.netgsm.com.tr/sms/rest/v2/otp';
	const HEADERS = 'https://api.netgsm.com.tr/sms/rest/v2/msgheader';
	const WA_OTP  = 'https://api.netgsm.com.tr/whatsapp/rest/v2/otp';

	/**
	 * List sender titles. Confirms the API user.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['username'] ) || empty( $settings['password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Abone numarası ve API şifresi gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$data = self::call( $settings, 'GET', self::HEADERS, null );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$list = isset( $data['msgheaders'] ) && is_array( $data['msgheaders'] ) ? $data['msgheaders'] : array();
		$title = isset( $settings['msgheader'] ) ? trim( (string) $settings['msgheader'] ) : '';
		if ( '' !== $title && ! in_array( $title, $list, true ) ) {
			return new WP_Error(
				'hub_netgsm',
				__( 'Gönderici adı hesapta tanımlı değil. Netgsm başlık listesinden birini yazın.', 'hub-entegrasyon' ),
				array( 'status' => 400 )
			);
		}
		$note = $list ? implode( ', ', $list ) : __( 'başlık yok', 'hub-entegrasyon' );
		return array(
			'message' => sprintf(
				/* translators: %s: sender titles */
				__( 'Netgsm bağlantısı tamam. Başlıklar: %s', 'hub-entegrasyon' ),
				$note
			),
		);
	}

	/**
	 * Informational or commercial SMS. One or many recipients, each with its own text.
	 *
	 * @param array              $settings Settings.
	 * @param array<int,array{no:string,msg:string}> $messages Recipients.
	 * @param string             $referans Client reference.
	 * @return array|WP_Error jobid.
	 */
	public static function send( $settings, $messages, $referans = '' ) {
		$header = isset( $settings['msgheader'] ) ? trim( (string) $settings['msgheader'] ) : '';
		if ( strlen( $header ) < 3 || strlen( $header ) > 11 ) {
			return new WP_Error( 'hub_netgsm', __( 'Gönderici adı 3 ile 11 karakter olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$rows = array();
		foreach ( $messages as $row ) {
			$no  = self::sms_no( isset( $row['no'] ) ? $row['no'] : '' );
			$msg = isset( $row['msg'] ) ? (string) $row['msg'] : '';
			if ( '' === $no || '' === $msg ) {
				continue;
			}
			$rows[] = array(
				'msg' => $msg,
				'no'  => $no,
			);
		}
		if ( ! $rows ) {
			return new WP_Error( 'hub_netgsm', __( 'Alıcı numara veya mesaj metni eksik.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$encoding = isset( $settings['encoding'] ) ? (string) $settings['encoding'] : 'TR';
		if ( ! in_array( $encoding, array( 'TR', 'UTF-8', 'UNICODE' ), true ) ) {
			$encoding = 'TR';
		}
		$limit = 'UNICODE' === $encoding ? 391 : ( 'TR' === $encoding ? 883 : 912 );
		foreach ( $rows as $row ) {
			if ( self::len( $row['msg'] ) > $limit ) {
				return new WP_Error( 'hub_netgsm', __( 'Mesaj, seçilen kodlamanın karakter sınırını aşıyor.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
			}
		}
		$filter = isset( $settings['iysfilter'] ) ? (string) $settings['iysfilter'] : '0';
		if ( ! in_array( $filter, array( '0', '11', '12' ), true ) ) {
			$filter = '0';
		}
		$body = array(
			'msgheader' => $header,
			'messages'  => $rows,
			'encoding'  => $encoding,
			'iysfilter' => $filter,
			'appname'   => 'Hub',
		);
		if ( '' !== $referans ) {
			$body['referansID'] = $referans;
		}
		$data = self::call( $settings, 'POST', self::SEND, $body );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array( 'jobid' => isset( $data['jobid'] ) ? (string) $data['jobid'] : '' );
	}

	/**
	 * OTP SMS. No Turkish letters, no schedule, domestic mobile only.
	 *
	 * @param array  $settings Settings.
	 * @param string $phone Phone.
	 * @param string $code Digits, up to 6.
	 * @return array|WP_Error
	 */
	public static function send_otp( $settings, $phone, $code ) {
		$header = isset( $settings['msgheader'] ) ? trim( (string) $settings['msgheader'] ) : '';
		$no     = self::sms_no( $phone );
		$code   = preg_replace( '/\D+/', '', (string) $code );
		if ( strlen( $header ) < 3 || '' === $no || '' === $code || strlen( $code ) > 6 ) {
			return new WP_Error( 'hub_netgsm', __( 'OTP için gönderici adı, yurt içi numara ve en fazla 6 haneli kod gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$data = self::call(
			$settings,
			'POST',
			self::OTP,
			array(
				'msgheader' => $header,
				'msg'       => 'Kod: ' . $code,
				'no'        => $no,
				'appname'   => 'Hub',
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array( 'jobid' => isset( $data['jobid'] ) ? (string) $data['jobid'] : '' );
	}

	/**
	 * WhatsApp OTP. Body is only E.164 `to` and a numeric `code` (max 6).
	 *
	 * @param array  $settings Settings.
	 * @param string $phone Phone.
	 * @param string $code Digits.
	 * @return array|WP_Error
	 */
	public static function send_whatsapp( $settings, $phone, $code ) {
		$to   = self::wa_to( $phone );
		$code = preg_replace( '/\D+/', '', (string) $code );
		if ( '' === $to || '' === $code || strlen( $code ) > 6 ) {
			return new WP_Error( 'hub_netgsm', __( 'WhatsApp için E.164 numara ve en fazla 6 haneli kod gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$data = self::call(
			$settings,
			'POST',
			self::WA_OTP,
			array(
				'to'   => $to,
				'code' => $code,
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array( 'jobid' => isset( $data['jobid'] ) ? (string) $data['jobid'] : '' );
	}

	/**
	 * Optional OTP on a newly paid order. Order texts go through Hub_SMS.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @return void
	 */
	public static function maybe_verify( $order, $settings ) {
		if ( ! $order instanceof WC_Order || $order->get_meta( '_hub_netgsm_code' ) ) {
			return;
		}
		$phone = $order->get_billing_phone();
		if ( '' === $phone ) {
			$phone = $order->get_shipping_phone();
		}
		if ( '' === $phone ) {
			return;
		}
		$channel = isset( $settings['verify_channel'] ) ? (string) $settings['verify_channel'] : 'off';
		if ( ! in_array( $channel, array( 'sms', 'whatsapp', 'both' ), true ) ) {
			return;
		}
		$code = (string) wp_rand( 100000, 999999 );
		$ok   = false;
		if ( 'whatsapp' !== $channel ) {
			$otp = self::send_otp( $settings, $phone, $code );
			if ( is_wp_error( $otp ) ) {
				Hub_Logger::add( 'netgsm', 'error', sprintf( __( 'Sipariş #%1$s OTP SMS: %2$s', 'hub-entegrasyon' ), $order->get_id(), $otp->get_error_message() ) );
			} else {
				$ok = true;
			}
		}
		if ( 'sms' !== $channel ) {
			$wa = self::send_whatsapp( $settings, $phone, $code );
			if ( is_wp_error( $wa ) ) {
				Hub_Logger::add( 'netgsm', 'error', sprintf( __( 'Sipariş #%1$s WhatsApp: %2$s', 'hub-entegrasyon' ), $order->get_id(), $wa->get_error_message() ) );
			} else {
				$ok = true;
				$order->update_meta_data( '_hub_netgsm_wa', $wa['jobid'] );
			}
		}
		if ( $ok ) {
			$order->update_meta_data( '_hub_netgsm_code', $code );
			$order->save();
			$order->add_order_note( __( 'Netgsm doğrulama kodu gönderildi.', 'hub-entegrasyon' ) );
		}
	}

	/**
	 * Domestic SMS number: 5xxxxxxxxx. Abroad keeps the 00 prefix.
	 *
	 * @param string $raw Raw phone.
	 * @return string
	 */
	public static function sms_no( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( 0 === strpos( $digits, '00' ) ) {
			return $digits;
		}
		if ( 0 === strpos( $digits, '90' ) && strlen( $digits ) >= 12 ) {
			return substr( $digits, -10 );
		}
		if ( 0 === strpos( $digits, '0' ) && 11 === strlen( $digits ) ) {
			return substr( $digits, 1 );
		}
		return $digits;
	}

	/**
	 * E.164 for WhatsApp.
	 *
	 * @param string $raw Raw phone.
	 * @return string
	 */
	public static function wa_to( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( 10 === strlen( $digits ) && '5' === substr( $digits, 0, 1 ) ) {
			return '+90' . $digits;
		}
		if ( 11 === strlen( $digits ) && '0' === substr( $digits, 0, 1 ) ) {
			return '+90' . substr( $digits, 1 );
		}
		if ( strlen( $digits ) >= 8 ) {
			return '+' . $digits;
		}
		return '';
	}

	/**
	 * Character length.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	protected static function len( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * HTTP call. Success codes 00, 01 and 02.
	 *
	 * @param array       $settings Settings.
	 * @param string      $method Method.
	 * @param string      $url URL.
	 * @param array|null  $body JSON body.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $method, $url, $body ) {
		$user = isset( $settings['username'] ) ? (string) $settings['username'] : '';
		$pass = isset( $settings['password'] ) ? (string) $settings['password'] : '';
		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'Authorization' => 'Basic ' . base64_encode( $user . ':' . $pass ),
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$raw  = wp_remote_retrieve_body( $res );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'hub_netgsm', __( 'Netgsm cevabı okunamadı.', 'hub-entegrasyon' ), array( 'status' => 502 ) );
		}
		$code = isset( $data['code'] ) ? (string) $data['code'] : '';
		if ( ! in_array( $code, array( '00', '01', '02' ), true ) ) {
			return new WP_Error( 'hub_netgsm', self::reason( $code, isset( $data['description'] ) ? (string) $data['description'] : '' ), array( 'status' => 400 ) );
		}
		return $data;
	}

	/**
	 * Human text for a Netgsm code.
	 *
	 * @param string $code Code.
	 * @param string $desc API description.
	 * @return string
	 */
	protected static function reason( $code, $desc ) {
		$map = array(
			'20'  => __( 'Mesaj metni veya boyu hatalı.', 'hub-entegrasyon' ),
			'30'  => __( 'Kullanıcı adı, şifre veya API izni geçersiz. IP sınırı da bu kodu döndürür.', 'hub-entegrasyon' ),
			'40'  => __( 'Gönderici adı sistemde yok.', 'hub-entegrasyon' ),
			'41'  => __( 'Gönderici adını kontrol edin.', 'hub-entegrasyon' ),
			'50'  => __( 'İYS kontrollü gönderim bu hesapta kapalı veya numara hatalı.', 'hub-entegrasyon' ),
			'51'  => __( 'İYS marka bilgisi yok veya numara hatalı.', 'hub-entegrasyon' ),
			'52'  => __( 'Gönderilen numarayı kontrol edin.', 'hub-entegrasyon' ),
			'60'  => __( 'Hesapta OTP SMS veya WhatsApp OTP paketi yok.', 'hub-entegrasyon' ),
			'70'  => __( 'Eksik veya hatalı parametre.', 'hub-entegrasyon' ),
			'80'  => __( 'Gönderim sınırı aşıldı veya WhatsApp şablonu bulunamadı.', 'hub-entegrasyon' ),
			'85'  => __( 'Aynı numaraya kısa sürede çok fazla görev açıldı.', 'hub-entegrasyon' ),
			'100' => __( 'Netgsm sistem hatası.', 'hub-entegrasyon' ),
		);
		$text = isset( $map[ $code ] ) ? $map[ $code ] : __( 'Netgsm isteği reddedildi.', 'hub-entegrasyon' );
		if ( '' !== $code ) {
			$text .= ' (' . $code . ')';
		}
		return $text;
	}
}
