<?php
/**
 * Mailjet Send API v3.1.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Mailjet
 */
class Hub_API_Mailjet {

	const SEND   = 'https://api.mailjet.com/v3.1/send';
	const SENDER = 'https://api.mailjet.com/v3/REST/sender';

	/**
	 * Avoid sending the same mail twice if a hook calls wp_mail again.
	 *
	 * @var bool
	 */
	protected static $busy = false;

	/**
	 * Confirm the keys and that the From address is an active Mailjet sender.
	 *
	 * @param array<string,mixed> $settings Card settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$auth = self::auth( $settings );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$from = isset( $settings['from_email'] ) ? sanitize_email( (string) $settings['from_email'] ) : '';
		if ( ! is_email( $from ) ) {
			return new WP_Error( 'hub_mailjet', __( 'Gönderen e-posta eksik.', 'hub-entegrasyon' ) );
		}
		$response = wp_remote_get(
			self::SENDER . '?Limit=100',
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => $auth ),
			)
		);
		$code = self::decode( $response );
		if ( is_wp_error( $code ) ) {
			return $code;
		}
		$rows = isset( $code['Data'] ) && is_array( $code['Data'] ) ? $code['Data'] : array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$email  = isset( $row['Email'] ) ? sanitize_email( (string) $row['Email'] ) : '';
			$status = isset( $row['Status'] ) ? strtolower( (string) $row['Status'] ) : '';
			if ( strtolower( $email ) === strtolower( $from ) && 'active' === $status ) {
				return true;
			}
		}
		return new WP_Error( 'hub_mailjet', __( 'Gönderen adres Mailjet’te onaylı değil.', 'hub-entegrasyon' ) );
	}

	/**
	 * Route WordPress mail through Mailjet when the card is on.
	 *
	 * @param mixed               $short Previous short-circuit.
	 * @param array<string,mixed> $atts wp_mail arguments.
	 * @return mixed
	 */
	public static function pre_mail( $short, $atts ) {
		if ( null !== $short || self::$busy || ! Hub_Settings::is_enabled( 'mailjet' ) ) {
			return $short;
		}
		$settings = Hub_Settings::get( 'mailjet' );
		if ( 'yes' !== ( $settings['route_mail'] ?? 'yes' ) ) {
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
		$result     = self::deliver( $settings, $people, $subject, $message, $html, $files, '', $reply );
		foreach ( is_wp_error( $result ) ? array() : Hub_Mail_Kit::copies( $headers ) as $copy ) {
			$extra = self::deliver( $settings, self::parse_to( $copy ), $subject, $message, $html, $files, '', $reply );
			if ( is_wp_error( $extra ) ) {
				Hub_Logger::add( 'mailjet', 'error', $extra->get_error_message() );
			}
		}
		self::$busy = false;
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'mailjet', 'error', $result->get_error_message() );
			return $short;
		}
		return true;
	}

	/**
	 * Unique billing emails from recent orders.
	 *
	 * @param int $days 0 means every order.
	 * @return array<int,array{email:string,name:string}>
	 */
	public static function addresses( $days ) {
		$seen  = array();
		$page  = 1;
		$days  = absint( $days );
		$after = $days > 0 ? '>' . ( time() - ( $days * DAY_IN_SECONDS ) ) : '';
		do {
			$args = array(
				'limit'  => 200,
				'page'   => $page,
				'status' => array( 'processing', 'completed', 'on-hold' ),
			);
			if ( '' !== $after ) {
				$args['date_created'] = $after;
			}
			$orders = function_exists( 'wc_get_orders' ) ? wc_get_orders( $args ) : array();
			if ( ! is_array( $orders ) ) {
				break;
			}
			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				$email = sanitize_email( (string) $order->get_billing_email() );
				if ( ! is_email( $email ) ) {
					continue;
				}
				$key = strtolower( $email );
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ] = array(
						'email' => $email,
						'name'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
					);
				}
			}
			++$page;
		} while ( 200 === count( $orders ) && $page <= 40 );
		return array_values( $seen );
	}

	/**
	 * One shared WooCommerce coupon, then one Mailjet message per address.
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
		if ( ! Hub_Settings::is_enabled( 'mailjet' ) ) {
			return new WP_Error( 'hub_mailjet', __( 'Mailjet kartını açın.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$subject = trim( wp_strip_all_tags( (string) $subject ) );
		$message = trim( (string) $message );
		$subject_len = function_exists( 'mb_strlen' ) ? mb_strlen( $subject, 'UTF-8' ) : strlen( $subject );
		if ( $subject_len < 2 || $subject_len > 200 ) {
			return new WP_Error( 'hub_mailjet', __( 'Konu 2 ile 200 karakter arasında olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $message, 'UTF-8' ) : strlen( $message );
		if ( $len < 2 || $len > 20000 ) {
			return new WP_Error( 'hub_mailjet', __( 'Metin 2 ile 20.000 karakter arasında olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$people = self::addresses( $days );
		if ( ! $people ) {
			return new WP_Error( 'hub_mailjet', __( 'Bu aralıkta e-posta yok.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$code = '';
		if ( 'percent' === $coupon_type || 'fixed' === $coupon_type ) {
			$code = self::make_coupon( $coupon_type, $amount, $expire_days );
			if ( is_wp_error( $code ) ) {
				return $code;
			}
		}
		$settings = Hub_Settings::get( 'mailjet' );
		$html     = false !== strpos( $message, '<' );
		$name     = 'Hub ' . gmdate( 'Y-m-d H:i' );
		$batch    = array();
		foreach ( $people as $person ) {
			$who     = $html ? esc_html( $person['name'] ) : $person['name'];
			$body    = str_replace(
				array( '{kupon}', '{ad}' ),
				array( $code, $who ),
				$message
			);
			$batch[] = array(
				'email' => $person['email'],
				'name'  => $person['name'],
				'body'  => $body,
			);
		}
		$sent = 0;
		foreach ( array_chunk( $batch, 50 ) as $chunk ) {
			$rows = array();
			foreach ( $chunk as $person ) {
				$rows[] = array(
					'email' => $person['email'],
					'name'  => $person['name'],
				);
			}
			$bodies = array();
			foreach ( $chunk as $person ) {
				$bodies[ strtolower( $person['email'] ) ] = $person['body'];
			}
			$result = self::deliver( $settings, $rows, $subject, '', $html, array(), $name, '', $bodies );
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
				return new WP_Error( 'hub_mailjet', $result->get_error_message() . $extra, array( 'status' => 502 ) );
			}
			$sent += count( $chunk );
		}
		Hub_Logger::add(
			'mailjet',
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
			return new WP_Error( 'hub_mailjet', __( 'WooCommerce kuponu açılamadı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$amount = (float) $amount;
		if ( $amount <= 0 ) {
			return new WP_Error( 'hub_mailjet', __( 'İndirim sıfırdan büyük olmalı.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		if ( 'percent' === $type && $amount > 100 ) {
			return new WP_Error( 'hub_mailjet', __( 'Yüzde 100’ü geçemez.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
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
	 * @param array<string,mixed>                  $settings Settings.
	 * @param array<int,array{email:string,name:string}> $people Recipients.
	 * @param string                               $subject Subject.
	 * @param string                               $message Shared body.
	 * @param bool                                 $html HTML body.
	 * @param mixed                                $files Attachment paths.
	 * @param string                               $campaign Custom campaign name.
	 * @param string                               $reply Reply-To email.
	 * @param array<string,string>                 $bodies Per-email body, keyed by lowercase email.
	 * @return true|WP_Error
	 */
	protected static function deliver( $settings, $people, $subject, $message, $html, $files, $campaign, $reply, $bodies = array() ) {
		$from_email = isset( $settings['from_email'] ) ? sanitize_email( (string) $settings['from_email'] ) : '';
		$from_name  = isset( $settings['from_name'] ) ? trim( (string) $settings['from_name'] ) : '';
		if ( '' === $from_name ) {
			$from_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		if ( ! is_email( $from_email ) ) {
			return new WP_Error( 'hub_mailjet', __( 'Gönderen e-posta eksik.', 'hub-entegrasyon' ) );
		}
		$reply = sanitize_email( $reply );
		if ( strtolower( $reply ) === strtolower( $from_email ) ) {
			$reply = '';
		}
		$attachments = self::files( $files );
		$messages    = array();
		foreach ( $people as $person ) {
			$email = sanitize_email( $person['email'] );
			if ( ! is_email( $email ) ) {
				continue;
			}
			$body = isset( $bodies[ strtolower( $email ) ] ) ? $bodies[ strtolower( $email ) ] : $message;
			$to   = array( 'Email' => $email );
			if ( '' !== $person['name'] ) {
				$to['Name'] = $person['name'];
			}
			$item = array(
				'From'    => array(
					'Email' => $from_email,
					'Name'  => $from_name,
				),
				'To'      => array( $to ),
				'Subject' => $subject,
			);
			if ( $html ) {
				$item['HTMLPart'] = $body;
				$item['TextPart'] = wp_strip_all_tags( $body );
			} else {
				$item['TextPart'] = $body;
			}
			if ( '' !== $campaign ) {
				$item['CustomCampaign']      = $campaign;
				$item['DeduplicateCampaign'] = true;
			}
			if ( is_email( $reply ) ) {
				$item['ReplyTo'] = array( 'Email' => $reply );
			}
			if ( $attachments ) {
				$item['Attachments'] = $attachments;
			}
			$messages[] = $item;
		}
		if ( ! $messages ) {
			return new WP_Error( 'hub_mailjet', __( 'Alıcı yok.', 'hub-entegrasyon' ) );
		}
		foreach ( array_chunk( $messages, 50 ) as $chunk ) {
			$sent = self::post_messages( $settings, $chunk );
			if ( is_wp_error( $sent ) ) {
				return $sent;
			}
		}
		return true;
	}

	/**
	 * @param array<string,mixed>        $settings Settings.
	 * @param array<int,array<string,mixed>> $messages Messages.
	 * @return true|WP_Error
	 */
	protected static function post_messages( $settings, $messages ) {
		$auth = self::auth( $settings );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$response = wp_remote_post(
			self::SEND,
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => $auth,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array( 'Messages' => array_values( $messages ) ) ),
			)
		);
		$data = self::decode( $response );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$rows = isset( $data['Messages'] ) && is_array( $data['Messages'] ) ? $data['Messages'] : array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$status = isset( $row['Status'] ) ? (string) $row['Status'] : '';
			if ( 'success' === $status ) {
				continue;
			}
			$text = '';
			if ( isset( $row['Errors'] ) && is_array( $row['Errors'] ) && isset( $row['Errors'][0]['ErrorMessage'] ) ) {
				$text = (string) $row['Errors'][0]['ErrorMessage'];
			}
			if ( '' === $text ) {
				$text = __( 'Mailjet iletiyi kabul etmedi.', 'hub-entegrasyon' );
			}
			return new WP_Error( 'hub_mailjet', $text );
		}
		if ( ! $rows ) {
			return new WP_Error( 'hub_mailjet', __( 'Mailjet boş yanıt verdi.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return string|WP_Error Basic header value.
	 */
	protected static function auth( $settings ) {
		$public  = isset( $settings['api_key'] ) ? trim( (string) $settings['api_key'] ) : '';
		$private = isset( $settings['api_secret'] ) ? trim( (string) $settings['api_secret'] ) : '';
		if ( '' === $public || '' === $private ) {
			return new WP_Error( 'hub_mailjet', __( 'Mailjet anahtarları eksik.', 'hub-entegrasyon' ) );
		}
		return 'Basic ' . base64_encode( $public . ':' . $private );
	}

	/**
	 * @param array|WP_Error $response HTTP response.
	 * @return array<string,mixed>|WP_Error
	 */
	protected static function decode( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$text = '';
			if ( is_array( $body ) && isset( $body['ErrorMessage'] ) ) {
				$text = (string) $body['ErrorMessage'];
			}
			if ( '' === $text && 401 === $code ) {
				$text = __( 'Mailjet anahtarları reddedildi.', 'hub-entegrasyon' );
			}
			if ( '' === $text ) {
				$text = sprintf( __( 'Mailjet %d döndü.', 'hub-entegrasyon' ), $code );
			}
			return new WP_Error( 'hub_mailjet', $text );
		}
		return is_array( $body ) ? $body : array();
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
			$type = function_exists( 'mime_content_type' ) ? mime_content_type( $path ) : 'application/octet-stream';
			if ( ! is_string( $type ) || '' === $type ) {
				$type = 'application/octet-stream';
			}
			$out[] = array(
				'ContentType'   => $type,
				'Filename'      => basename( $path ),
				'Base64Content' => base64_encode( $raw ),
			);
		}
		return $out;
	}
}
