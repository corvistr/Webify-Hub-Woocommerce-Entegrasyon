<?php
/**
 * Custom SMTP transport for site mail.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Smtp
 */
class Hub_API_Smtp {

	/**
	 * Card is on and a host is saved.
	 *
	 * @return bool
	 */
	public static function active() {
		if ( ! Hub_Settings::is_enabled( 'smtp' ) ) {
			return false;
		}
		$settings = Hub_Settings::get( 'smtp' );
		return '' !== self::host( $settings );
	}

	/**
	 * Sign in to the server. If test_email is set, also send a short mail.
	 *
	 * @param array<string,mixed> $settings Card settings.
	 * @return array{message:string}|WP_Error
	 */
	public static function test( $settings ) {
		$host = self::host( $settings );
		if ( '' === $host ) {
			return new WP_Error( 'hub_smtp', __( 'SMTP sunucusu eksik.', 'hub-entegrasyon' ) );
		}
		$auth = ! isset( $settings['auth'] ) || 'yes' === $settings['auth'];
		$user = isset( $settings['username'] ) ? (string) $settings['username'] : '';
		$pass = isset( $settings['password'] ) ? (string) $settings['password'] : '';
		if ( $auth && ( '' === trim( $user ) || '' === $pass ) ) {
			return new WP_Error( 'hub_smtp', __( 'SMTP kullanıcı adı veya parola eksik.', 'hub-entegrasyon' ) );
		}
		$probe = self::probe( $host, self::port( $settings ), self::secure( $settings ), $auth, $user, $pass );
		if ( is_wp_error( $probe ) ) {
			return $probe;
		}

		$to = isset( $settings['test_email'] ) ? sanitize_email( (string) $settings['test_email'] ) : '';
		if ( '' === $to ) {
			return array(
				'message' => __( 'SMTP bağlantısı başarılı. Test maili için ayarlardaki test e-posta adresini yazın.', 'hub-entegrasyon' ),
			);
		}
		if ( ! is_email( $to ) ) {
			return new WP_Error( 'hub_smtp', __( 'Geçerli bir test e-posta adresi yazın.', 'hub-entegrasyon' ) );
		}

		$sent = self::send_test_mail( $settings, $to );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}

		return array(
			/* translators: %s: email address */
			'message' => sprintf( __( 'SMTP bağlantısı başarılı. Test maili %s adresine gönderildi.', 'hub-entegrasyon' ), $to ),
		);
	}

	/**
	 * Send one test message using the given SMTP settings (card need not be enabled).
	 *
	 * @param array<string,mixed> $settings Settings.
	 * @param string              $to       Recipient.
	 * @return true|WP_Error
	 */
	public static function send_test_mail( $settings, $to ) {
		$mail_error = null;
		$capture    = static function ( $error ) use ( &$mail_error ) {
			if ( is_wp_error( $error ) ) {
				$mail_error = $error;
			}
		};
		$configure = static function ( $phpmailer ) use ( $settings ) {
			self::apply( $phpmailer, $settings );
		};
		$from_email = static function ( $email ) use ( $settings ) {
			$from = self::from_email( $settings );
			return '' !== $from ? $from : $email;
		};
		$from_name = static function ( $name ) use ( $settings ) {
			$next = self::from_name( $settings );
			return '' !== $next ? $next : $name;
		};

		add_action( 'phpmailer_init', $configure, 99999 );
		add_action( 'wp_mail_failed', $capture, 99999 );
		add_filter( 'wp_mail_from', $from_email, 99999 );
		add_filter( 'wp_mail_from_name', $from_name, 99999 );

		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] WebifySMTP test maili', 'hub-entegrasyon' ),
			$site
		);
		$body = sprintf(
			/* translators: 1: site name, 2: host, 3: time */
			__( "Bu bir WebifySMTP test mesajıdır.\n\nSite: %1\$s\nSMTP: %2\$s\nZaman: %3\$s\n\nGördüyseniz ayarlar doğru çalışıyor.", 'hub-entegrasyon' ),
			$site,
			self::host( $settings ),
			wp_date( 'Y-m-d H:i:s' )
		);

		$ok = wp_mail( $to, $subject, $body );

		remove_action( 'phpmailer_init', $configure, 99999 );
		remove_action( 'wp_mail_failed', $capture, 99999 );
		remove_filter( 'wp_mail_from', $from_email, 99999 );
		remove_filter( 'wp_mail_from_name', $from_name, 99999 );

		if ( $ok ) {
			return true;
		}
		if ( $mail_error instanceof WP_Error ) {
			return new WP_Error( 'hub_smtp', $mail_error->get_error_message() );
		}
		return new WP_Error( 'hub_smtp', __( 'Test maili gönderilemedi. Gönderen adresini ve sunucu izinlerini kontrol edin.', 'hub-entegrasyon' ) );
	}

	/**
	 * Point PHPMailer at the saved server.
	 *
	 * @param object $phpmailer PHPMailer instance.
	 * @return void
	 */
	public static function mailer( $phpmailer ) {
		if ( ! self::active() || ! is_object( $phpmailer ) ) {
			return;
		}
		self::apply( $phpmailer, Hub_Settings::get( 'smtp' ) );
	}

	/**
	 * Apply SMTP settings to PHPMailer.
	 *
	 * @param object              $phpmailer PHPMailer.
	 * @param array<string,mixed> $settings  Settings.
	 * @return void
	 */
	protected static function apply( $phpmailer, $settings ) {
		if ( ! is_object( $phpmailer ) ) {
			return;
		}
		$secure = self::secure( $settings );
		$phpmailer->isSMTP();
		$phpmailer->Host        = self::host( $settings );
		$phpmailer->Port        = self::port( $settings );
		$phpmailer->SMTPAuth    = ! isset( $settings['auth'] ) || 'yes' === $settings['auth'];
		$phpmailer->Username    = isset( $settings['username'] ) ? (string) $settings['username'] : '';
		$phpmailer->Password    = isset( $settings['password'] ) ? (string) $settings['password'] : '';
		$phpmailer->Timeout     = 20;
		$phpmailer->CharSet     = 'UTF-8';
		$phpmailer->SMTPAutoTLS = 'tls' === $secure;
		if ( 'ssl' === $secure ) {
			$phpmailer->SMTPSecure = 'ssl';
		} elseif ( 'tls' === $secure ) {
			$phpmailer->SMTPSecure = 'tls';
		} else {
			$phpmailer->SMTPSecure = '';
		}
		$from = self::from_email( $settings );
		if ( '' !== $from && self::force( $settings ) ) {
			$phpmailer->From   = $from;
			$phpmailer->Sender = $from;
			$name              = self::from_name( $settings );
			if ( '' !== $name ) {
				$phpmailer->FromName = $name;
			}
		}
	}

	/**
	 * @param string $email Current from address.
	 * @return string
	 */
	public static function filter_from( $email ) {
		if ( ! self::active() ) {
			return $email;
		}
		$settings = Hub_Settings::get( 'smtp' );
		$from     = self::from_email( $settings );
		if ( '' === $from || ! self::force( $settings ) ) {
			return $email;
		}
		return $from;
	}

	/**
	 * @param string $name Current from name.
	 * @return string
	 */
	public static function filter_from_name( $name ) {
		if ( ! self::active() ) {
			return $name;
		}
		$settings = Hub_Settings::get( 'smtp' );
		$next     = self::from_name( $settings );
		if ( '' === $next || ! self::force( $settings ) ) {
			return $name;
		}
		return $next;
	}

	/**
	 * @param WP_Error $error Mail error.
	 * @return void
	 */
	public static function failed( $error ) {
		if ( ! self::active() || ! is_wp_error( $error ) ) {
			return;
		}
		Hub_Logger::add( 'smtp', 'error', $error->get_error_message() );
	}

	/**
	 * @param string $host Host.
	 * @param int    $port Port.
	 * @param string $secure none|ssl|tls.
	 * @param bool   $auth Authenticate.
	 * @param string $user Username.
	 * @param string $pass Password.
	 * @return true|WP_Error
	 */
	protected static function probe( $host, $port, $secure, $auth, $user, $pass ) {
		$errno   = 0;
		$errstr  = '';
		$scheme  = 'ssl' === $secure ? 'ssl' : 'tcp';
		$context = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'       => true,
					'verify_peer_name'  => true,
					'allow_self_signed' => false,
				),
			)
		);
		$socket  = stream_socket_client( $scheme . '://' . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context );
		if ( ! is_resource( $socket ) ) {
			$text = '' !== $errstr ? $errstr : __( 'SMTP sunucusuna bağlanılamadı.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_smtp', $text );
		}
		stream_set_timeout( $socket, 15 );
		$hello = self::read( $socket );
		if ( '220' !== $hello[0] ) {
			fclose( $socket );
			return new WP_Error( 'hub_smtp', self::reply( $hello[1] ) );
		}
		$ehlo = self::command( $socket, 'EHLO ' . self::hello_name() );
		if ( '250' !== $ehlo[0] ) {
			fclose( $socket );
			return new WP_Error( 'hub_smtp', self::reply( $ehlo[1] ) );
		}
		if ( 'tls' === $secure ) {
			$start = self::command( $socket, 'STARTTLS' );
			if ( '220' !== $start[0] ) {
				fclose( $socket );
				return new WP_Error( 'hub_smtp', self::reply( $start[1] ) );
			}
			$crypto = stream_socket_enable_crypto( $socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT );
			if ( true !== $crypto ) {
				fclose( $socket );
				return new WP_Error( 'hub_smtp', __( 'TLS görüşmesi tamamlanamadı.', 'hub-entegrasyon' ) );
			}
			$again = self::command( $socket, 'EHLO ' . self::hello_name() );
			if ( '250' !== $again[0] ) {
				fclose( $socket );
				return new WP_Error( 'hub_smtp', self::reply( $again[1] ) );
			}
		}
		if ( $auth ) {
			$login = self::command( $socket, 'AUTH LOGIN' );
			if ( '334' === $login[0] ) {
				$user_step = self::command( $socket, base64_encode( $user ) );
				if ( '334' !== $user_step[0] ) {
					fclose( $socket );
					return new WP_Error( 'hub_smtp', self::reply( $user_step[1] ) );
				}
				$pass_step = self::command( $socket, base64_encode( $pass ) );
				if ( '235' !== $pass_step[0] ) {
					fclose( $socket );
					return new WP_Error( 'hub_smtp', __( 'SMTP kullanıcı adı veya parola reddedildi.', 'hub-entegrasyon' ) );
				}
			} elseif ( in_array( $login[0], array( '500', '502', '504' ), true ) ) {
				$plain = self::command( $socket, 'AUTH PLAIN ' . base64_encode( "\0" . $user . "\0" . $pass ) );
				if ( '235' !== $plain[0] ) {
					fclose( $socket );
					return new WP_Error( 'hub_smtp', __( 'SMTP kullanıcı adı veya parola reddedildi.', 'hub-entegrasyon' ) );
				}
			} else {
				fclose( $socket );
				return new WP_Error( 'hub_smtp', self::reply( $login[1] ) );
			}
		}
		self::command( $socket, 'QUIT' );
		fclose( $socket );
		return true;
	}

	/**
	 * @param resource $socket Socket.
	 * @param string   $line Command.
	 * @return array{0:string,1:string}
	 */
	protected static function command( $socket, $line ) {
		fwrite( $socket, $line . "\r\n" );
		return self::read( $socket );
	}

	/**
	 * @param resource $socket Socket.
	 * @return array{0:string,1:string}
	 */
	protected static function read( $socket ) {
		$code = '';
		$text = '';
		while ( ! feof( $socket ) ) {
			$line = fgets( $socket, 515 );
			if ( ! is_string( $line ) || '' === $line ) {
				$meta = stream_get_meta_data( $socket );
				if ( ! empty( $meta['timed_out'] ) ) {
					break;
				}
				break;
			}
			$text .= $line;
			if ( strlen( $line ) >= 4 && ' ' === $line[3] ) {
				$code = substr( $line, 0, 3 );
				break;
			}
		}
		return array( $code, trim( $text ) );
	}

	/**
	 * @param string $text Server reply.
	 * @return string
	 */
	protected static function reply( $text ) {
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( '' === $text ) {
			return __( 'SMTP sunucusu yanıt vermedi.', 'hub-entegrasyon' );
		}
		if ( strlen( $text ) > 180 ) {
			$text = substr( $text, 0, 180 );
		}
		return $text;
	}

	/**
	 * @return string
	 */
	protected static function hello_name() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return 'localhost';
		}
		return $host;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return string
	 */
	protected static function host( $settings ) {
		$host = isset( $settings['host'] ) ? strtolower( trim( (string) $settings['host'] ) ) : '';
		$host = preg_replace( '#^[a-z]+://#', '', $host );
		$host = preg_replace( '#/.*$#', '', (string) $host );
		$host = preg_replace( '#:\d+$#', '', (string) $host );
		if ( ! is_string( $host ) || ! preg_match( '/^[a-z0-9.-]+$/', $host ) ) {
			return '';
		}
		return $host;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return int
	 */
	protected static function port( $settings ) {
		$port = isset( $settings['port'] ) ? absint( $settings['port'] ) : 0;
		if ( $port < 1 || $port > 65535 ) {
			$secure = self::secure( $settings );
			if ( 'ssl' === $secure ) {
				return 465;
			}
			if ( 'none' === $secure ) {
				return 25;
			}
			return 587;
		}
		return $port;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return string
	 */
	protected static function secure( $settings ) {
		$value = isset( $settings['encryption'] ) ? (string) $settings['encryption'] : 'tls';
		if ( ! in_array( $value, array( 'tls', 'ssl', 'none' ), true ) ) {
			return 'tls';
		}
		return $value;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return string
	 */
	protected static function from_email( $settings ) {
		$email = isset( $settings['from_email'] ) ? sanitize_email( (string) $settings['from_email'] ) : '';
		return is_email( $email ) ? $email : '';
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return string
	 */
	protected static function from_name( $settings ) {
		$name = isset( $settings['from_name'] ) ? trim( (string) $settings['from_name'] ) : '';
		if ( '' === $name ) {
			$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		return $name;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return bool
	 */
	protected static function force( $settings ) {
		return ! isset( $settings['force_from'] ) || 'yes' === $settings['force_from'];
	}
}
