<?php
/**
 * Brevo transactional email API.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Brevo
 */
class Hub_API_Brevo {

	const SEND    = 'https://api.brevo.com/v3/smtp/email';
	const ACCOUNT = 'https://api.brevo.com/v3/account';

	/**
	 * Avoid sending the same mail twice if a hook calls wp_mail again.
	 *
	 * @var bool
	 */
	protected static $busy = false;

	/**
	 * Confirm the API key. No message is sent.
	 *
	 * @param array<string,mixed> $settings Card settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$from = isset( $settings['from_email'] ) ? sanitize_email( (string) $settings['from_email'] ) : '';
		if ( ! is_email( $from ) ) {
			return new WP_Error( 'hub_brevo', __( 'Gönderen e-posta eksik.', 'hub-entegrasyon' ) );
		}
		$response = self::request( 'GET', self::ACCOUNT, $settings, null );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return true;
	}

	/**
	 * Route WordPress mail through Brevo when the card routes mail.
	 *
	 * @param mixed               $short Previous short-circuit.
	 * @param array<string,mixed> $atts wp_mail arguments.
	 * @return mixed
	 */
	public static function pre_mail( $short, $atts ) {
		if ( null !== $short || self::$busy || ! Hub_Settings::is_enabled( 'brevo' ) ) {
			return $short;
		}
		$settings = Hub_Settings::get( 'brevo' );
		if ( 'yes' !== ( $settings['route_mail'] ?? 'no' ) ) {
			return $short;
		}
		$people = self::parse_to( isset( $atts['to'] ) ? $atts['to'] : '' );
		if ( ! $people ) {
			return $short;
		}
		$headers = isset( $atts['headers'] ) ? $atts['headers'] : '';
		$message = isset( $atts['message'] ) ? (string) $atts['message'] : '';
		$subject = isset( $atts['subject'] ) ? (string) $atts['subject'] : '';
		$type    = apply_filters( 'wp_mail_content_type', Hub_Mail_Kit::content_type( $headers ) );
		$html    = is_string( $type ) && false !== stripos( $type, 'text/html' );
		$files   = isset( $atts['attachments'] ) ? $atts['attachments'] : array();
		$reply   = self::header_email( $headers, 'reply-to' );
		if ( '' === $reply ) {
			$reply = self::header_email( $headers, 'from' );
		}
		self::$busy = true;
		$result     = self::deliver( $settings, $people, $subject, $message, $html, $files, $reply, false );
		foreach ( is_wp_error( $result ) ? array() : Hub_Mail_Kit::copies( $headers ) as $copy ) {
			$extra = self::deliver( $settings, self::parse_to( $copy ), $subject, $message, $html, $files, $reply, false );
			if ( is_wp_error( $extra ) ) {
				Hub_Logger::add( 'brevo', 'error', $extra->get_error_message() );
			}
		}
		self::$busy = false;
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'brevo', 'error', $result->get_error_message() );
			return $short;
		}
		return true;
	}

	/**
	 * One shared WooCommerce coupon, then one message version per address.
	 *
	 * @param string $subject Subject.
	 * @param string $message Body. {kupon} and {ad} are replaced.
	 * @param int    $days Audience window.
	 * @param string $coupon_type none|percent|fixed.
	 * @param float  $amount Discount.
	 * @param int    $expire_days Coupon life. 0 means no expiry.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function campaign( $subject, $message, $days, $coupon_type, $amount, $expire_days ) {
		if ( ! Hub_Settings::is_enabled( 'brevo' ) ) {
			return new WP_Error( 'hub_brevo', __( 'Brevo kartını açın.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$subject = trim( wp_strip_all_tags( (string) $subject ) );
		$message = trim( (string) $message );
		$subject_len = function_exists( 'mb_strlen' ) ? mb_strlen( $subject, 'UTF-8' ) : strlen( $subject );
		if ( $subject_len < 2 || $subject_len > 200 ) {
			return new WP_Error( 'hub_brevo', __( 'Konu 2 ile 200 karakter arasında olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $message, 'UTF-8' ) : strlen( $message );
		if ( $len < 2 || $len > 20000 ) {
			return new WP_Error( 'hub_brevo', __( 'Metin 2 ile 20.000 karakter arasında olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-mailjet.php';
		$people = Hub_API_Mailjet::addresses( $days );
		if ( ! $people ) {
			return new WP_Error( 'hub_brevo', __( 'Bu aralıkta e-posta yok.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$code = '';
		if ( 'percent' === $coupon_type || 'fixed' === $coupon_type ) {
			$code = self::make_coupon( $coupon_type, $amount, $expire_days );
			if ( is_wp_error( $code ) ) {
				return $code;
			}
		}
		$settings = Hub_Settings::get( 'brevo' );
		$html     = false !== strpos( $message, '<' );
		$subject  = str_replace( array( '{kupon}', '{ad}' ), array( '{{params.kupon}}', '{{params.ad}}' ), $subject );
		$message  = str_replace( array( '{kupon}', '{ad}' ), array( '{{params.kupon}}', '{{params.ad}}' ), $message );
		$sent     = 0;
		foreach ( array_chunk( $people, 500 ) as $chunk ) {
			$rows = array();
			foreach ( $chunk as $person ) {
				$rows[] = array(
					'email' => $person['email'],
					'name'  => $person['name'],
					'kupon' => $code,
					'ad'    => $html ? esc_html( $person['name'] ) : $person['name'],
				);
			}
			$result = self::deliver( $settings, $rows, $subject, $message, $html, array(), '', true );
			if ( is_wp_error( $result ) ) {
				$extra = $code ? ' ' . sprintf( __( 'Kupon: %s', 'hub-entegrasyon' ), $code ) : '';
				if ( $sent > 0 ) {
					return array(
						'message' => sprintf(
							__( '%1$d adrese gitti, sonra durdu: %2$s', 'hub-entegrasyon' ),
							$sent,
							$result->get_error_message()
						) . $extra,
					);
				}
				return new WP_Error( 'hub_brevo', $result->get_error_message() . $extra, array( 'status' => 502 ) );
			}
			$sent += count( $chunk );
		}
		Hub_Logger::add(
			'brevo',
			'info',
			sprintf( __( 'Pazarlama maili %d adrese gitti.', 'hub-entegrasyon' ), $sent )
		);
		$text = sprintf( __( '%d adrese gitti.', 'hub-entegrasyon' ), $sent );
		if ( $code ) {
			$text .= ' ' . sprintf( __( 'Kupon: %s', 'hub-entegrasyon' ), $code );
		}
		return array( 'message' => $text );
	}

	/**
	 * @param string $type percent|fixed.
	 * @param float  $amount Amount.
	 * @param int    $days Expiry. 0 means none.
	 * @return string|WP_Error Coupon code.
	 */
	protected static function make_coupon( $type, $amount, $days ) {
		if ( ! class_exists( 'WC_Coupon' ) ) {
			return new WP_Error( 'hub_brevo', __( 'WooCommerce kuponu açılamadı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$amount = (float) $amount;
		if ( $amount <= 0 ) {
			return new WP_Error( 'hub_brevo', __( 'İndirim sıfırdan büyük olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		if ( 'percent' === $type && $amount > 100 ) {
			return new WP_Error( 'hub_brevo', __( 'Yüzde 100’ü geçemez.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$code   = 'HUB' . strtoupper( wp_generate_password( 6, false, false ) );
		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'percent' === $type ? 'percent' : 'fixed_cart' );
		$coupon->set_amount( $amount );
		$coupon->set_individual_use( true );
		$days = absint( $days );
		if ( $days > 0 ) {
			$coupon->set_date_expires( time() + ( $days * DAY_IN_SECONDS ) );
		}
		$coupon->save();
		return $code;
	}

	/**
	 * @param array<string,mixed>            $settings Settings.
	 * @param array<int,array<string,mixed>> $people Recipients.
	 * @param string                         $subject Subject.
	 * @param string                         $message Body.
	 * @param bool                           $html HTML body.
	 * @param mixed                          $files Attachment paths.
	 * @param string                         $reply Reply-To email.
	 * @param bool                           $campaign Marketing batch.
	 * @return true|WP_Error
	 */
	protected static function deliver( $settings, $people, $subject, $message, $html, $files, $reply, $campaign ) {
		$from_email = isset( $settings['from_email'] ) ? sanitize_email( (string) $settings['from_email'] ) : '';
		$from_name  = isset( $settings['from_name'] ) ? trim( (string) $settings['from_name'] ) : '';
		if ( '' === $from_name ) {
			$from_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		if ( ! is_email( $from_email ) ) {
			return new WP_Error( 'hub_brevo', __( 'Gönderen e-posta eksik.', 'hub-entegrasyon' ) );
		}
		if ( '' === trim( $subject ) || '' === trim( $message ) ) {
			return new WP_Error( 'hub_brevo', __( 'Konu veya metin boş.', 'hub-entegrasyon' ) );
		}
		$sender = array( 'email' => $from_email );
		if ( '' !== $from_name ) {
			$sender['name'] = $from_name;
		}
		$body = array(
			'sender'  => $sender,
			'subject' => $subject,
		);
		if ( $html ) {
			$body['htmlContent'] = $message;
		} else {
			$body['textContent'] = $message;
		}
		$reply = sanitize_email( $reply );
		if ( is_email( $reply ) && strtolower( $reply ) !== strtolower( $from_email ) ) {
			$body['replyTo'] = array( 'email' => $reply );
		}
		$attachments = self::files( $files );
		if ( $attachments ) {
			$body['attachment'] = $attachments;
		}
		$versions = array();
		foreach ( $people as $person ) {
			$email = isset( $person['email'] ) ? sanitize_email( (string) $person['email'] ) : '';
			if ( ! is_email( $email ) ) {
				continue;
			}
			$to = array( 'email' => $email );
			if ( isset( $person['name'] ) && '' !== $person['name'] ) {
				$to['name'] = (string) $person['name'];
			}
			$version = array(
				'to' => array( $to ),
			);
			if ( $campaign ) {
				$version['params'] = array(
					'kupon' => isset( $person['kupon'] ) ? (string) $person['kupon'] : '',
					'ad'    => isset( $person['ad'] ) ? (string) $person['ad'] : '',
				);
			}
			$versions[] = $version;
		}
		if ( ! $versions ) {
			return new WP_Error( 'hub_brevo', __( 'Alıcı yok.', 'hub-entegrasyon' ) );
		}
		if ( 1 === count( $versions ) && ! $campaign ) {
			$body['to'] = $versions[0]['to'];
		} else {
			$body['messageVersions'] = $versions;
		}
		if ( $campaign ) {
			$body['tags'] = array( 'Hub' );
		}
		return self::request( 'POST', self::SEND, $settings, $body );
	}

	/**
	 * @param string               $method GET or POST.
	 * @param string               $url URL.
	 * @param array<string,mixed>  $settings Settings.
	 * @param array<string,mixed>|null $body JSON body.
	 * @return true|WP_Error
	 */
	protected static function request( $method, $url, $settings, $body ) {
		$key = isset( $settings['api_key'] ) ? trim( (string) $settings['api_key'] ) : '';
		if ( '' === $key ) {
			return new WP_Error( 'hub_brevo', __( 'Brevo anahtarı eksik.', 'hub-entegrasyon' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'api-key'      => $key,
				'accept'       => 'application/json',
				'Content-Type' => 'application/json',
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
		if ( ( 'GET' === $method && 200 === $code ) || ( 'POST' === $method && 201 === $code ) ) {
			return true;
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$text = '';
		if ( is_array( $json ) && isset( $json['message'] ) ) {
			$text = (string) $json['message'];
		}
		if ( '' === $text && 401 === $code ) {
			$text = __( 'Brevo anahtarı reddedildi.', 'hub-entegrasyon' );
		}
		if ( '' === $text ) {
			$text = sprintf( __( 'Brevo %d döndü.', 'hub-entegrasyon' ), $code );
		}
		return new WP_Error( 'hub_brevo', $text );
	}

	/**
	 * @param mixed $to wp_mail to.
	 * @return array<int,array{email:string,name:string}>
	 */
	protected static function parse_to( $to ) {
		$raw = is_array( $to ) ? $to : explode( ',', (string) $to );
		$out = array();
		foreach ( $raw as $item ) {
			$item = trim( (string) $item );
			$name = '';
			if ( preg_match( '/(.*)<([^>]+)>/', $item, $match ) ) {
				$name  = trim( $match[1], " \t\"'" );
				$email = sanitize_email( $match[2] );
			} else {
				$email = sanitize_email( $item );
			}
			if ( is_email( $email ) ) {
				$out[] = array(
					'email' => $email,
					'name'  => $name,
				);
			}
		}
		return $out;
	}

	/**
	 * @param mixed  $headers Headers.
	 * @param string $which from|reply-to.
	 * @return string
	 */
	protected static function header_email( $headers, $which ) {
		$lines = is_array( $headers ) ? $headers : preg_split( "/\r\n|\n|\r/", (string) $headers );
		if ( ! is_array( $lines ) ) {
			return '';
		}
		$prefix = $which . ':';
		foreach ( $lines as $line ) {
			$line = trim( (string) $line );
			if ( 0 !== stripos( $line, $prefix ) ) {
				continue;
			}
			$value = trim( substr( $line, strlen( $prefix ) ) );
			if ( preg_match( '/<([^>]+)>/', $value, $match ) ) {
				return sanitize_email( $match[1] );
			}
			return sanitize_email( $value );
		}
		return '';
	}

	/**
	 * @param mixed $files Paths.
	 * @return array<int,array{name:string,content:string}>
	 */
	protected static function files( $files ) {
		$allowed = array( 'pdf', 'txt', 'html', 'htm', 'jpg', 'jpeg', 'png', 'gif', 'csv', 'zip', 'xml', 'doc', 'docx', 'xls', 'xlsx' );
		if ( ! is_array( $files ) ) {
			$files = array( $files );
		}
		$out = array();
		foreach ( $files as $path ) {
			if ( ! is_string( $path ) || ! is_readable( $path ) ) {
				continue;
			}
			$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, $allowed, true ) ) {
				continue;
			}
			$size = filesize( $path );
			if ( false === $size || $size > 4 * 1024 * 1024 || count( $out ) >= 5 ) {
				continue;
			}
			$raw = file_get_contents( $path );
			if ( false === $raw ) {
				continue;
			}
			$out[] = array(
				'name'    => basename( $path ),
				'content' => base64_encode( $raw ),
			);
		}
		return $out;
	}
}
