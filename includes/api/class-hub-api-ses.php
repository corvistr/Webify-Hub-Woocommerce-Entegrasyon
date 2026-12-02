<?php
/**
 * Amazon SES API v2 email.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Ses
 */
class Hub_API_Ses {

	/**
	 * Avoid sending the same mail twice if a hook calls wp_mail again.
	 *
	 * @var bool
	 */
	protected static $busy = false;

	/**
	 * Read the account and the sender identity. No message is sent.
	 *
	 * @param array<string,mixed> $settings Card settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$from = isset( $settings['from_email'] ) ? sanitize_email( (string) $settings['from_email'] ) : '';
		if ( ! is_email( $from ) ) {
			return new WP_Error( 'hub_ses', __( 'Gönderen e-posta eksik.', 'hub-entegrasyon' ) );
		}
		$account = self::call( 'GET', '/v2/email/account', $settings, '' );
		if ( is_wp_error( $account ) ) {
			return $account;
		}
		if ( isset( $account['SendingEnabled'] ) && ! $account['SendingEnabled'] ) {
			return new WP_Error( 'hub_ses', __( 'Bu bölgede gönderim kapalı.', 'hub-entegrasyon' ) );
		}
		$identity = self::identity( $settings, $from );
		if ( is_wp_error( $identity ) ) {
			return $identity;
		}
		return true;
	}

	/**
	 * Route WordPress mail through SES when the card routes mail.
	 *
	 * @param mixed               $short Previous short-circuit.
	 * @param array<string,mixed> $atts wp_mail arguments.
	 * @return mixed
	 */
	public static function pre_mail( $short, $atts ) {
		if ( null !== $short || self::$busy || ! Hub_Settings::is_enabled( 'amazonses' ) ) {
			return $short;
		}
		$settings = Hub_Settings::get( 'amazonses' );
		if ( ! isset( $settings['route_mail'] ) || 'yes' !== $settings['route_mail'] ) {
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
				Hub_Logger::add( 'amazonses', 'error', $extra->get_error_message() );
			}
		}
		self::$busy = false;
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'amazonses', 'error', $result->get_error_message() );
			return $short;
		}
		return true;
	}

	/**
	 * One shared WooCommerce coupon, then one SES message per address.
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
		if ( ! Hub_Settings::is_enabled( 'amazonses' ) ) {
			return new WP_Error( 'hub_ses', __( 'Amazon SES kartını açın.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$subject     = trim( wp_strip_all_tags( (string) $subject ) );
		$message     = trim( (string) $message );
		$subject_len = function_exists( 'mb_strlen' ) ? mb_strlen( $subject, 'UTF-8' ) : strlen( $subject );
		if ( $subject_len < 2 || $subject_len > 200 ) {
			return new WP_Error( 'hub_ses', __( 'Konu 2 ile 200 karakter arasında olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $message, 'UTF-8' ) : strlen( $message );
		if ( $len < 2 || $len > 20000 ) {
			return new WP_Error( 'hub_ses', __( 'Metin 2 ile 20.000 karakter arasında olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-mailjet.php';
		$people = Hub_API_Mailjet::addresses( $days );
		if ( ! $people ) {
			return new WP_Error( 'hub_ses', __( 'Bu aralıkta e-posta yok.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$code = '';
		if ( 'percent' === $coupon_type || 'fixed' === $coupon_type ) {
			$code = self::make_coupon( $coupon_type, $amount, $expire_days );
			if ( is_wp_error( $code ) ) {
				return $code;
			}
		}
		$settings = Hub_Settings::get( 'amazonses' );
		$html     = false !== strpos( $message, '<' );
		$rows     = array();
		foreach ( $people as $person ) {
			$rows[] = array(
				'email' => $person['email'],
				'name'  => $person['name'],
				'kupon' => $code,
				'ad'    => $html ? esc_html( $person['name'] ) : $person['name'],
			);
		}
		$sent = 0;
		foreach ( $rows as $person ) {
			$result = self::deliver( $settings, array( $person ), $subject, $message, $html, array(), '', true );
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
				return new WP_Error( 'hub_ses', $result->get_error_message() . $extra, array( 'status' => 502 ) );
			}
			$sent++;
		}
		Hub_Logger::add(
			'amazonses',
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
			return new WP_Error( 'hub_ses', __( 'WooCommerce kuponu açılamadı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$amount = (float) $amount;
		if ( $amount <= 0 ) {
			return new WP_Error( 'hub_ses', __( 'İndirim sıfırdan büyük olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		if ( 'percent' === $type && $amount > 100 ) {
			return new WP_Error( 'hub_ses', __( 'Yüzde 100’ü geçemez.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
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
	 * @param bool                           $campaign Marketing send.
	 * @return true|WP_Error
	 */
	protected static function deliver( $settings, $people, $subject, $message, $html, $files, $reply, $campaign ) {
		$from_email = isset( $settings['from_email'] ) ? sanitize_email( (string) $settings['from_email'] ) : '';
		$from_name  = isset( $settings['from_name'] ) ? trim( (string) $settings['from_name'] ) : '';
		if ( '' === $from_name ) {
			$from_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		if ( ! is_email( $from_email ) ) {
			return new WP_Error( 'hub_ses', __( 'Gönderen e-posta eksik.', 'hub-entegrasyon' ) );
		}
		if ( '' === trim( $subject ) || '' === trim( $message ) ) {
			return new WP_Error( 'hub_ses', __( 'Konu veya metin boş.', 'hub-entegrasyon' ) );
		}
		$from = $from_email;
		if ( '' !== $from_name ) {
			$from = str_replace( array( '"', '<', '>' ), '', $from_name ) . ' <' . $from_email . '>';
		}
		$reply = sanitize_email( $reply );
		if ( is_email( $reply ) && strtolower( $reply ) === strtolower( $from_email ) ) {
			$reply = '';
		}
		$files = self::files( $files );
		$ok    = 0;
		$last  = null;
		foreach ( $people as $person ) {
			$email = isset( $person['email'] ) ? sanitize_email( (string) $person['email'] ) : '';
			if ( ! is_email( $email ) ) {
				continue;
			}
			$one_subject = $subject;
			$one_message = $message;
			if ( $campaign ) {
				$pair        = array(
					isset( $person['kupon'] ) ? (string) $person['kupon'] : '',
					isset( $person['ad'] ) ? (string) $person['ad'] : '',
				);
				$one_subject = str_replace( array( '{kupon}', '{ad}' ), $pair, $subject );
				$one_message = str_replace( array( '{kupon}', '{ad}' ), $pair, $message );
			}
			$result = self::send_one( $settings, $from, $email, $one_subject, $one_message, $html, $files, $reply, $campaign );
			if ( is_wp_error( $result ) ) {
				$last = $result;
				if ( $campaign ) {
					return $result;
				}
				continue;
			}
			$ok++;
		}
		if ( $ok < 1 ) {
			return $last ? $last : new WP_Error( 'hub_ses', __( 'Alıcı yok.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * @param array<string,mixed>        $settings Settings.
	 * @param string                     $from From address.
	 * @param string                     $email Recipient.
	 * @param string                     $subject Subject.
	 * @param string                     $message Body.
	 * @param bool                       $html HTML body.
	 * @param array<int,array<string,string>> $files Attachments.
	 * @param string                     $reply Reply-To.
	 * @param bool                       $campaign Marketing send.
	 * @return true|WP_Error
	 */
	protected static function send_one( $settings, $from, $email, $subject, $message, $html, $files, $reply, $campaign ) {
		$body = array(
			'FromEmailAddress' => $from,
			'Destination'      => array(
				'ToAddresses' => array( $email ),
			),
			'Content'          => array(
				'Simple' => array(
					'Subject' => array(
						'Data'    => $subject,
						'Charset' => 'UTF-8',
					),
					'Body'    => array(),
				),
			),
		);
		if ( $html ) {
			$body['Content']['Simple']['Body']['Html'] = array(
				'Data'    => $message,
				'Charset' => 'UTF-8',
			);
			$body['Content']['Simple']['Body']['Text'] = array(
				'Data'    => trim( wp_strip_all_tags( $message ) ),
				'Charset' => 'UTF-8',
			);
		} else {
			$body['Content']['Simple']['Body']['Text'] = array(
				'Data'    => $message,
				'Charset' => 'UTF-8',
			);
		}
		if ( $files ) {
			$body['Content']['Simple']['Attachments'] = $files;
		}
		if ( is_email( $reply ) ) {
			$body['ReplyToAddresses'] = array( $reply );
		}
		if ( $campaign ) {
			$body['EmailTags'] = array(
				array(
					'Name'  => 'Hub',
					'Value' => 'marketing',
				),
			);
		}
		$json = wp_json_encode( $body );
		if ( ! is_string( $json ) ) {
			return new WP_Error( 'hub_ses', __( 'Amazon SES isteği hazırlanamadı.', 'hub-entegrasyon' ) );
		}
		$sent = self::call( 'POST', '/v2/email/outbound-emails', $settings, $json );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		if ( empty( $sent['MessageId'] ) ) {
			return new WP_Error( 'hub_ses', __( 'Amazon SES ileti kimliği vermedi.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @param string              $email From address.
	 * @return true|WP_Error
	 */
	protected static function identity( $settings, $email ) {
		$found = self::call( 'GET', '/v2/email/identities/' . rawurlencode( $email ), $settings, '', true );
		if ( is_wp_error( $found ) && 'hub_ses_missing' === $found->get_error_code() ) {
			$domain = substr( strrchr( $email, '@' ), 1 );
			if ( is_string( $domain ) && '' !== $domain ) {
				$found = self::call( 'GET', '/v2/email/identities/' . rawurlencode( $domain ), $settings, '', true );
			}
		}
		if ( is_wp_error( $found ) ) {
			if ( 'hub_ses_missing' === $found->get_error_code() ) {
				return new WP_Error( 'hub_ses', __( 'Gönderen adres bu bölgede doğrulanmamış.', 'hub-entegrasyon' ) );
			}
			return $found;
		}
		if ( empty( $found['VerifiedForSendingStatus'] ) ) {
			return new WP_Error( 'hub_ses', __( 'Gönderen adres bu bölgede doğrulanmamış.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * @param string              $method GET or POST.
	 * @param string              $path Path.
	 * @param array<string,mixed> $settings Settings.
	 * @param string              $payload Raw body.
	 * @param bool                $missing_ok 404 becomes a distinct error.
	 * @return array<string,mixed>|WP_Error
	 */
	protected static function call( $method, $path, $settings, $payload, $missing_ok = false ) {
		$region = self::region( $settings );
		$access = isset( $settings['access_key'] ) ? trim( (string) $settings['access_key'] ) : '';
		$secret = isset( $settings['secret_key'] ) ? trim( (string) $settings['secret_key'] ) : '';
		if ( '' === $region ) {
			return new WP_Error( 'hub_ses', __( 'Amazon SES bölgesi geçersiz.', 'hub-entegrasyon' ) );
		}
		if ( '' === $access || '' === $secret ) {
			return new WP_Error( 'hub_ses', __( 'Amazon SES anahtarı eksik.', 'hub-entegrasyon' ) );
		}
		$host = 'email.' . $region . '.amazonaws.com';
		$hash = hash( 'sha256', $payload );
		$amz  = gmdate( 'Ymd\THis\Z' );
		$date = gmdate( 'Ymd' );
		$signed = array(
			'host'                 => $host,
			'x-amz-content-sha256' => $hash,
			'x-amz-date'           => $amz,
		);
		if ( 'POST' === $method ) {
			$signed['content-type'] = 'application/json';
		}
		ksort( $signed );
		$canonical = '';
		$names     = array();
		foreach ( $signed as $name => $value ) {
			$canonical .= $name . ':' . $value . "\n";
			$names[]    = $name;
		}
		$signed_headers    = implode( ';', $names );
		$scope             = $date . '/' . $region . '/ses/aws4_request';
		// AWS signs the path encoded once more than it is sent.
		$canonical_request = $method . "\n" . str_replace( '%2F', '/', rawurlencode( $path ) ) . "\n\n" . $canonical . $signed_headers . "\n" . $hash;
		$string_to_sign    = "AWS4-HMAC-SHA256\n" . $amz . "\n" . $scope . "\n" . hash( 'sha256', $canonical_request );
		$k_date            = hash_hmac( 'sha256', $date, 'AWS4' . $secret, true );
		$k_region          = hash_hmac( 'sha256', $region, $k_date, true );
		$k_service         = hash_hmac( 'sha256', 'ses', $k_region, true );
		$k_signing         = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature         = hash_hmac( 'sha256', $string_to_sign, $k_signing );
		$headers           = array(
			'Authorization'        => 'AWS4-HMAC-SHA256 Credential=' . $access . '/' . $scope . ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature,
			'x-amz-date'           => $amz,
			'x-amz-content-sha256' => $hash,
		);
		if ( 'POST' === $method ) {
			$headers['Content-Type'] = 'application/json';
		}
		$response = wp_remote_request(
			'https://' . $host . $path,
			array(
				'method'  => $method,
				'timeout' => 30,
				'headers' => $headers,
				'body'    => 'POST' === $method ? $payload : null,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) ) {
			$json = array();
		}
		if ( 200 === $code ) {
			return $json;
		}
		if ( $missing_ok && 404 === $code ) {
			return new WP_Error( 'hub_ses_missing', __( 'Kimlik yok.', 'hub-entegrasyon' ) );
		}
		$text = '';
		if ( isset( $json['message'] ) ) {
			$text = (string) $json['message'];
		} elseif ( isset( $json['Message'] ) ) {
			$text = (string) $json['Message'];
		}
		if ( '' === $text && ( 401 === $code || 403 === $code ) ) {
			$text = __( 'Amazon SES anahtarı reddedildi.', 'hub-entegrasyon' );
		}
		if ( '' === $text && 429 === $code ) {
			$text = __( 'Amazon SES istek sınırına takıldı.', 'hub-entegrasyon' );
		}
		if ( '' === $text ) {
			$text = sprintf( __( 'Amazon SES %d döndü.', 'hub-entegrasyon' ), $code );
		}
		return new WP_Error( 'hub_ses', $text );
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return string
	 */
	protected static function region( $settings ) {
		$region = isset( $settings['region'] ) ? (string) $settings['region'] : 'eu-central-1';
		$known  = array(
			'eu-central-1',
			'eu-west-1',
			'eu-west-2',
			'eu-west-3',
			'eu-north-1',
			'us-east-1',
			'us-east-2',
			'us-west-2',
			'ca-central-1',
			'me-south-1',
			'ap-south-1',
			'ap-southeast-1',
			'ap-southeast-2',
			'ap-northeast-1',
		);
		if ( ! in_array( $region, $known, true ) ) {
			return '';
		}
		return $region;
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
	 * @return array<int,array<string,string>>
	 */
	protected static function files( $files ) {
		if ( ! is_array( $files ) ) {
			$files = array( $files );
		}
		$out = array();
		foreach ( $files as $path ) {
			if ( ! is_string( $path ) || ! is_readable( $path ) ) {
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
			$type = 'application/octet-stream';
			if ( function_exists( 'wp_check_filetype' ) ) {
				$check = wp_check_filetype( $path );
				if ( is_array( $check ) && ! empty( $check['type'] ) ) {
					$type = (string) $check['type'];
				}
			}
			$out[] = array(
				'FileName'                => basename( $path ),
				'ContentType'             => $type,
				'ContentDisposition'      => 'ATTACHMENT',
				'ContentTransferEncoding' => 'BASE64',
				'RawContent'              => base64_encode( $raw ),
			);
		}
		return $out;
	}
}
