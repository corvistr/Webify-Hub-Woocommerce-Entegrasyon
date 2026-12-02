<?php
/**
 * Webify OTP — password login second-step verification via SMS and/or e-mail.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Otp
 */
class Hub_Otp {

	const COOKIE = 'hub_otp_token';
	const TTL    = 300;

	const COOLDOWN  = 60;
	const MAX_TRIES = 5;
	const MAX_CODES = 8; // Per user and hour.

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'otp' ) ) {
			return;
		}
		add_filter( 'authenticate', array( __CLASS__, 'authenticate' ), 99, 3 );
		add_action( 'login_init', array( __CLASS__, 'maybe_reset' ) );
		add_action( 'init', array( __CLASS__, 'maybe_reset_front' ), 1 );
		add_action( 'login_form', array( __CLASS__, 'login_fields' ) );
		add_action( 'woocommerce_login_form', array( __CLASS__, 'login_fields' ) );
		add_filter( 'login_errors', array( __CLASS__, 'login_errors' ) );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ) );
		add_action( 'wp_ajax_nopriv_hub_otp_resend', array( __CLASS__, 'ajax_resend' ) );
		add_action( 'wp_ajax_hub_otp_resend', array( __CLASS__, 'ajax_resend' ) );
		add_action( 'wp_ajax_nopriv_hub_otp_verify', array( __CLASS__, 'ajax_verify' ) );
		add_action( 'wp_ajax_hub_otp_verify', array( __CLASS__, 'ajax_verify' ) );
	}

	/**
	 * Cancel OTP step and return to password login.
	 */
	public static function maybe_reset() {
		if ( empty( $_GET['hub_otp_reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		self::clear_cookie();
		wp_safe_redirect( wp_login_url() );
		exit;
	}

	/**
	 * Clear OTP cookie on front (WooCommerce my-account).
	 */
	public static function maybe_reset_front() {
		if ( is_admin() || empty( $_GET['hub_otp_reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( false !== strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), 'wp-login.php' ) ) {
			return;
		}
		self::clear_cookie();
		$target = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
		wp_safe_redirect( remove_query_arg( 'hub_otp_reset', $target ) );
		exit;
	}

	/**
	 * @return true|WP_Error|array<string,string>
	 */
	public static function test() {
		$s     = Hub_Settings::get( 'otp' );
		$sms   = 'yes' === ( $s['via_sms'] ?? 'no' );
		$mail  = 'yes' === ( $s['via_email'] ?? 'no' );
		$parts = array();
		if ( $sms ) {
			if ( empty( Hub_SMS::providers() ) ) {
				return new WP_Error( 'hub_otp', __( 'SMS kanalı açık ama aktif SMS sağlayıcısı yok.', 'hub-entegrasyon' ) );
			}
			$parts[] = 'SMS';
		}
		if ( $mail ) {
			$parts[] = 'E-posta';
		}
		if ( empty( $parts ) ) {
			return new WP_Error( 'hub_otp', __( 'SMS veya e-posta kanallarından en az birini açın.', 'hub-entegrasyon' ) );
		}
		return array(
			'message' => sprintf( __( 'OTP aktif. Kanallar: %s', 'hub-entegrasyon' ), implode( ' + ', $parts ) ),
		);
	}

	/**
	 * After password auth succeeds, require OTP unless already verified.
	 *
	 * @param WP_User|WP_Error|null $user User.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public static function authenticate( $user, $username, $password ) {
		unset( $username, $password );
		if ( ! $user instanceof WP_User ) {
			return $user;
		}
		if ( self::skip_user( $user ) ) {
			return $user;
		}

		// OTP completion is AJAX-only; keep password login from finishing here.
		$issued = self::issue( $user );
		if ( is_wp_error( $issued ) ) {
			return $issued;
		}

		self::set_cookie( $issued['token'] );

		$error = new WP_Error( 'hub_otp_required', '' );
		$error->add_data(
			array(
				'token' => $issued['token'],
				'hint'  => $issued['hint'],
			),
			'hub_otp_required'
		);
		return $error;
	}

	/**
	 * Hide the generic WP error when OTP step starts.
	 *
	 * @param string $errors Error HTML.
	 * @return string
	 */
	public static function login_errors( $errors ) {
		if ( '' !== self::current_token() ) {
			return '';
		}
		return $errors;
	}

	/**
	 * OTP panel on WP and WooCommerce login forms.
	 */
	public static function login_fields() {
		$token  = self::current_token();
		$active = '' !== $token;
		$data   = self::read( $token );
		$dest   = ( $data && ! empty( $data['dest'] ) ) ? (string) $data['dest'] : self::hint_where( self::current_hint( $token ) );
		$settings = Hub_Settings::get( 'otp' );
		$ttl      = isset( $settings['ttl'] ) ? absint( $settings['ttl'] ) : 5;
		$ttl      = max( 1, min( 30, $ttl ) );
		$brand  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$reset = add_query_arg( 'hub_otp_reset', '1', wp_login_url() );
		if ( function_exists( 'is_account_page' ) && is_account_page() && function_exists( 'wc_get_page_permalink' ) ) {
			$reset = add_query_arg( 'hub_otp_reset', '1', wc_get_page_permalink( 'myaccount' ) );
		}

		/* translators: %s: masked email or phone */
		$desc = sprintf( __( '%s adresine gönderilen 6 haneli kodu girin.', 'hub-entegrasyon' ), $dest );
		/* translators: %d: minutes */
		$ttl_text = sprintf( __( 'Kod yaklaşık %d dakika geçerlidir.', 'hub-entegrasyon' ), $ttl );

		echo '<div class="hub-otp" id="hub-otp"' . ( $active ? ' data-active="1"' : ' hidden' ) . ' data-ttl="' . esc_attr( (string) $ttl ) . '">';
		echo '<div class="hub-otp__panel" data-view="verify">';
		echo '<div class="hub-otp__notch" aria-hidden="true"></div>';
		echo '<div class="hub-otp__badge" aria-hidden="true">';
		echo '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 3l7 3v5.5c0 4.4-2.9 8.4-7 9.5-4.1-1.1-7-5.1-7-9.5V6l7-3z" stroke="#fff" stroke-width="1.8" stroke-linejoin="round"/><path d="M9.2 12.1l1.9 1.9 3.7-3.8" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		echo '</div>';
		echo '<p class="hub-otp__brand">' . esc_html( $brand ) . '</p>';
		echo '<h2 class="hub-otp__title">' . esc_html__( 'Giriş doğrulama', 'hub-entegrasyon' ) . '</h2>';
		echo '<p class="hub-otp__desc">' . esc_html( $desc ) . '</p>';

		echo '<div class="hub-otp__stage" id="hub-otp-stage">';
		echo '<div class="hub-otp__orbit" id="hub-otp-orbit" role="group" aria-label="' . esc_attr__( 'Doğrulama kodu', 'hub-entegrasyon' ) . '">';
		for ( $i = 0; $i < 6; $i++ ) {
			echo '<div class="hub-otp__cell">';
			echo '<input type="text" class="hub-otp__digit" inputmode="numeric" autocomplete="' . ( 0 === $i ? 'one-time-code' : 'off' ) . '" maxlength="1" data-i="' . esc_attr( (string) $i ) . '" aria-label="' . esc_attr( sprintf( /* translators: %d: digit index */ __( 'Kod hanesi %d', 'hub-entegrasyon' ), $i + 1 ) ) . '" />';
			echo '</div>';
		}
		echo '</div>';
		echo '<div class="hub-otp__result" id="hub-otp-result" aria-hidden="true">';
		echo '<svg class="hub-otp__ico hub-otp__ico--ok" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M5.5 12.5l4.2 4.2L18.5 8" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		echo '<svg class="hub-otp__ico hub-otp__ico--fail" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17" stroke="#fff" stroke-width="2.6" stroke-linecap="round"/></svg>';
		echo '</div>';
		echo '</div>';

		echo '<input type="hidden" name="hub_otp_code" id="hub_otp_code" value="" />';
		echo '<input type="hidden" name="hub_otp_token" id="hub_otp_token" value="' . esc_attr( $token ) . '" />';

		echo '<label class="hub-otp__remember"><input type="checkbox" id="hub-otp-remember" value="1" checked /> <span>' . esc_html__( 'Bu cihazı 14 gün hatırla', 'hub-entegrasyon' ) . '</span></label>';

		echo '<p class="hub-otp__error" id="hub-otp-error" hidden></p>';

		echo '<button type="button" class="hub-otp__submit" id="hub-otp-submit">' . esc_html__( 'Doğrula ve devam et', 'hub-entegrasyon' ) . '</button>';

		echo '<p class="hub-otp__resend" id="hub-otp-resend-wrap">';
		echo '<span class="hub-otp__resend-wait" id="hub-otp-resend-wait"></span>';
		echo '<button type="button" class="hub-otp__resend-btn" id="hub-otp-resend" hidden>' . esc_html__( 'Kodu yeniden gönder', 'hub-entegrasyon' ) . '</button>';
		echo '</p>';

		echo '<p class="hub-otp__ttl">' . esc_html( $ttl_text ) . '</p>';
		echo '<a class="hub-otp__switch" href="' . esc_url( $reset ) . '">' . esc_html__( 'Farklı hesapla giriş yap', 'hub-entegrasyon' ) . '</a>';
		echo '</div>';

		echo '<div class="hub-otp__panel hub-otp__success" data-view="success" hidden>';
		echo '<div class="hub-otp__ok" aria-hidden="true">';
		echo '<svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M5.5 12.5l4.2 4.2L18.5 8" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';
		echo '</div>';
		echo '<p class="hub-otp__title">' . esc_html__( 'Başarıyla doğrulandı', 'hub-entegrasyon' ) . '</p>';
		echo '<p class="hub-otp__desc">' . esc_html__( 'Yönlendiriliyorsunuz…', 'hub-entegrasyon' ) . '</p>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Assets on wp-login.php.
	 */
	public static function assets() {
		wp_enqueue_style( 'hub-otp', HUB_URL . 'public/css/otp.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-otp', HUB_URL . 'public/js/otp.js', array(), HUB_VERSION, true );
		$redirect = '';
		if ( isset( $_REQUEST['redirect_to'] ) ) {
			$redirect = esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) );
		}
		if ( '' === $redirect && function_exists( 'wc_get_page_permalink' ) ) {
			$redirect = wc_get_page_permalink( 'myaccount' );
		}
		if ( '' === $redirect ) {
			$redirect = admin_url();
		}
		wp_localize_script(
			'hub-otp',
			'hubOtp',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'hub_otp' ),
				'redirect' => $redirect,
				'cooldown' => 60,
				'i18n'     => array(
					'resend'      => __( 'Kodu yeniden gönder', 'hub-entegrasyon' ),
					'resendWait'  => __( 'Kod gelmedi mi? %s sonra tekrar gönder', 'hub-entegrasyon' ),
					'sending'     => __( 'Gönderiliyor…', 'hub-entegrasyon' ),
					'sent'        => __( 'Kod gönderildi', 'hub-entegrasyon' ),
					'verifying'   => __( 'Doğrulanıyor…', 'hub-entegrasyon' ),
					'submit'      => __( 'Doğrula ve devam et', 'hub-entegrasyon' ),
					'needCode'    => __( '6 haneli kodu girin.', 'hub-entegrasyon' ),
				),
			)
		);
	}

	/**
	 * Assets on my-account login.
	 */
	public static function front_assets() {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		self::assets();
	}

	/**
	 * Resend OTP for the pending token.
	 */
	public static function ajax_resend() {
		check_ajax_referer( 'hub_otp', 'nonce' );
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$data  = self::read( $token );
		if ( ! $data ) {
			wp_send_json_error( __( 'Oturum süresi doldu. Kullanıcı adı ve şifre ile yeniden giriş yapın.', 'hub-entegrasyon' ) );
		}
		$user = get_user_by( 'id', (int) $data['user_id'] );
		if ( ! $user ) {
			wp_send_json_error( __( 'Kullanıcı bulunamadı.', 'hub-entegrasyon' ) );
		}
		$wait = self::COOLDOWN - ( time() - (int) ( $data['sent'] ?? 0 ) );
		if ( $wait > 0 ) {
			wp_send_json_error( sprintf( /* translators: %d: seconds */ __( 'Yeni kod için %d saniye bekleyin.', 'hub-entegrasyon' ), $wait ) );
		}
		$issued = self::issue( $user, $token, (int) ( $data['tries'] ?? 0 ) );
		if ( is_wp_error( $issued ) ) {
			wp_send_json_error( $issued->get_error_message() );
		}
		self::set_cookie( $issued['token'] );
		wp_send_json_success(
			array(
				'message' => sprintf( __( 'Kod tekrar gönderildi (%s).', 'hub-entegrasyon' ), $issued['hint'] ),
				'token'   => $issued['token'],
				'hint'    => $issued['hint'],
			)
		);
	}

	/**
	 * Complete login after OTP digits are entered.
	 */
	public static function ajax_verify() {
		check_ajax_referer( 'hub_otp', 'nonce' );
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$code  = isset( $_POST['code'] ) ? preg_replace( '/\D+/', '', (string) wp_unslash( $_POST['code'] ) ) : '';
		$data  = self::read( $token );
		if ( ! $data ) {
			wp_send_json_error( __( 'Oturum süresi doldu. Tekrar giriş yapın.', 'hub-entegrasyon' ) );
		}
		$check = self::verify( $token, $code, (int) $data['user_id'] );
		if ( is_wp_error( $check ) ) {
			wp_send_json_error( $check->get_error_message() );
		}
		$user = get_user_by( 'id', (int) $data['user_id'] );
		if ( ! $user ) {
			wp_send_json_error( __( 'Kullanıcı bulunamadı.', 'hub-entegrasyon' ) );
		}
		wp_set_current_user( $user->ID );
		$remember = ! empty( $_POST['remember'] );
		wp_set_auth_cookie( $user->ID, $remember );
		do_action( 'wp_login', $user->user_login, $user );
		self::clear_cookie();

		$redirect = isset( $_POST['redirect'] ) ? esc_url_raw( wp_unslash( $_POST['redirect'] ) ) : '';
		$fallback = user_can( $user, 'manage_options' ) ? admin_url() : ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' ) );
		$redirect = wp_validate_redirect( $redirect, $fallback );
		wp_send_json_success(
			array(
				'message'  => __( 'Başarıyla doğrulandı', 'hub-entegrasyon' ),
				'redirect' => $redirect,
			)
		);
	}

	/* ───────── Core ───────── */

	/**
	 * @param WP_User    $user User.
	 * @param string     $reuse_token Optional existing token.
	 * @param int        $tries Wrong attempts so far, kept on resend.
	 * @return array{token:string,hint:string}|WP_Error
	 */
	private static function issue( $user, $reuse_token = '', $tries = 0 ) {
		$settings = Hub_Settings::get( 'otp' );
		$via_sms  = 'yes' === ( $settings['via_sms'] ?? 'no' );
		$via_mail = 'yes' === ( $settings['via_email'] ?? 'no' );
		if ( ! $via_sms && ! $via_mail ) {
			return new WP_Error( 'hub_otp', __( 'OTP kanalları kapalı. Yönetici SMS veya e-posta kanalını açmalı.', 'hub-entegrasyon' ) );
		}

		if ( $tries >= self::MAX_TRIES ) {
			return new WP_Error( 'hub_otp', __( 'Çok fazla hatalı deneme. Tekrar giriş yapın.', 'hub-entegrasyon' ) );
		}
		$rate_key = 'hub_otp_rate_' . (int) $user->ID;
		$rate     = get_transient( $rate_key );
		$rate     = is_array( $rate ) && (int) $rate['until'] > time() ? $rate : array( 'count' => 0, 'until' => time() + HOUR_IN_SECONDS );
		if ( (int) $rate['count'] >= self::MAX_CODES ) {
			return new WP_Error( 'hub_otp', __( 'Çok fazla doğrulama kodu istendi. Bir saat sonra tekrar deneyin.', 'hub-entegrasyon' ) );
		}
		++$rate['count'];
		set_transient( $rate_key, $rate, max( 1, (int) $rate['until'] - time() ) );

		$code  = (string) random_int( 100000, 999999 );
		$ttl   = isset( $settings['ttl'] ) ? absint( $settings['ttl'] ) : 5;
		$ttl   = max( 1, min( 30, $ttl ) ) * MINUTE_IN_SECONDS;
		$token = '' !== $reuse_token ? $reuse_token : wp_generate_password( 32, false, false );
		$hints = array();
		$dests = array();
		$ok    = false;
		$errs  = array();

		if ( $via_sms ) {
			$phone = self::user_phone( $user );
			if ( '' === $phone ) {
				$errs[] = __( 'Kullanıcıda telefon numarası yok (billing_phone).', 'hub-entegrasyon' );
			} else {
				$sent = self::send_sms( $phone, $code );
				if ( is_wp_error( $sent ) ) {
					$errs[] = $sent->get_error_message();
					Hub_Logger::add( 'otp', 'error', sprintf( __( 'OTP SMS: %s', 'hub-entegrasyon' ), $sent->get_error_message() ) );
				} else {
					$ok      = true;
					$hints[] = __( 'SMS', 'hub-entegrasyon' );
					$dests[] = self::mask_phone( $phone );
				}
			}
		}

		if ( $via_mail ) {
			$email = (string) $user->user_email;
			if ( '' === $email || ! is_email( $email ) ) {
				$errs[] = __( 'Kullanıcıda geçerli e-posta yok.', 'hub-entegrasyon' );
			} else {
				$sent = self::send_mail( $email, $code, $user );
				if ( is_wp_error( $sent ) ) {
					$errs[] = $sent->get_error_message();
					Hub_Logger::add( 'otp', 'error', sprintf( __( 'OTP e-posta: %s', 'hub-entegrasyon' ), $sent->get_error_message() ) );
				} else {
					$ok      = true;
					$hints[] = __( 'E-posta', 'hub-entegrasyon' );
					$dests[] = self::mask_email( $email );
				}
			}
		}

		if ( ! $ok ) {
			return new WP_Error( 'hub_otp', implode( ' ', $errs ) );
		}

		$dest = implode( ' / ', $dests );

		set_transient(
			self::key( $token ),
			array(
				'user_id' => (int) $user->ID,
				'code'    => $code,
				'tries'   => (int) $tries,
				'sent'    => time(),
				'until'   => time() + $ttl,
				'hint'    => implode( ' + ', $hints ),
				'dest'    => $dest,
			),
			$ttl
		);

		return array(
			'token' => $token,
			'hint'  => implode( ' + ', $hints ),
			'dest'  => $dest,
		);
	}

	/**
	 * @param string $token Token.
	 * @param string $code Code.
	 * @param int    $user_id User ID.
	 * @return true|WP_Error
	 */
	private static function verify( $token, $code, $user_id ) {
		// One check at a time, otherwise parallel requests slip past the attempt counter.
		$lock = 'hub_otp_lock_' . md5( $token );
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( time() - (int) get_option( $lock ) > 30 ) {
				delete_option( $lock );
			}
			return new WP_Error( 'hub_otp_bad', __( 'Önceki deneme sürüyor. Birkaç saniye sonra tekrar deneyin.', 'hub-entegrasyon' ) );
		}
		$result = self::compare( $token, $code, $user_id );
		delete_option( $lock );
		return $result;
	}

	/**
	 * @param string $token Token.
	 * @param string $code Code.
	 * @param int    $user_id User ID.
	 * @return true|WP_Error
	 */
	private static function compare( $token, $code, $user_id ) {
		$data = self::read( $token );
		if ( ! $data || (int) $data['user_id'] !== (int) $user_id ) {
			return new WP_Error( 'hub_otp_bad', __( 'Doğrulama oturumu geçersiz. Tekrar giriş yapın.', 'hub-entegrasyon' ) );
		}
		$tries = isset( $data['tries'] ) ? (int) $data['tries'] : 0;
		if ( $tries >= self::MAX_TRIES ) {
			delete_transient( self::key( $token ) );
			return new WP_Error( 'hub_otp_bad', __( 'Çok fazla hatalı deneme. Tekrar giriş yapın.', 'hub-entegrasyon' ) );
		}
		if ( ! hash_equals( (string) $data['code'], (string) $code ) ) {
			$data['tries'] = $tries + 1;
			set_transient( self::key( $token ), $data, max( 1, (int) ( $data['until'] ?? time() + self::TTL ) - time() ) );
			return new WP_Error( 'hub_otp_bad', __( 'Doğrulama kodu hatalı.', 'hub-entegrasyon' ) );
		}
		delete_transient( self::key( $token ) );
		return true;
	}

	/**
	 * @param string $phone Phone.
	 * @param string $code Code.
	 * @return string|WP_Error
	 */
	private static function send_sms( $phone, $code ) {
		if ( Hub_Settings::is_enabled( 'netgsm' ) ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-netgsm.php';
			$otp = Hub_API_Netgsm::send_otp( Hub_Settings::get( 'netgsm' ), $phone, $code );
			if ( ! is_wp_error( $otp ) ) {
				return isset( $otp['jobid'] ) ? (string) $otp['jobid'] : 'ok';
			}
		}
		require_once HUB_PATH . 'includes/class-hub-sms.php';
		$text = sprintf(
			/* translators: %s: otp code */
			__( 'Giris dogrulama kodunuz: %s', 'hub-entegrasyon' ),
			$code
		);
		return Hub_SMS::send_text( $phone, $text, 'otp' );
	}

	/**
	 * @param string  $email Email.
	 * @param string  $code Code.
	 * @param WP_User $user User.
	 * @return true|WP_Error
	 */
	private static function send_mail( $email, $code, $user ) {
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf( __( '[%s] Giriş doğrulama kodu', 'hub-entegrasyon' ), $site );
		$body    = sprintf(
			__( "Merhaba %1\$s,\n\nGiriş doğrulama kodunuz: %2\$s\n\nBu kod birkaç dakika içinde geçersiz olur. Bu işlemi siz yapmadıysanız şifrenizi değiştirin.\n", 'hub-entegrasyon' ),
			$user->display_name ? $user->display_name : $user->user_login,
			$code
		);
		$sent = wp_mail( $email, $subject, $body );
		if ( ! $sent ) {
			return new WP_Error( 'hub_otp_mail', __( 'E-posta gönderilemedi. SMTP / e-posta kanalını kontrol edin.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * @param WP_User $user User.
	 * @return string
	 */
	private static function user_phone( $user ) {
		$phone = (string) get_user_meta( $user->ID, 'billing_phone', true );
		if ( '' === $phone ) {
			$phone = (string) get_user_meta( $user->ID, 'phone', true );
		}
		return trim( $phone );
	}

	/**
	 * @param WP_User $user User.
	 * @return bool
	 */
	private static function skip_user( $user ) {
		$settings = Hub_Settings::get( 'otp' );
		if ( 'yes' === ( $settings['skip_admin'] ?? 'yes' ) && user_can( $user, 'manage_options' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @param string $email Email.
	 * @return string
	 */
	private static function mask_email( $email ) {
		$parts = explode( '@', (string) $email, 2 );
		if ( 2 !== count( $parts ) ) {
			return '***';
		}
		$local  = $parts[0];
		$domain = $parts[1];
		$keep   = min( 2, max( 1, strlen( $local ) ) );
		$stars  = max( 4, strlen( $local ) - $keep );
		return substr( $local, 0, $keep ) . str_repeat( '*', $stars ) . '@' . $domain;
	}

	/**
	 * @param string $phone Phone.
	 * @return string
	 */
	private static function mask_phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( ! is_string( $digits ) || strlen( $digits ) < 4 ) {
			return '***';
		}
		return str_repeat( '*', max( 0, strlen( $digits ) - 4 ) ) . substr( $digits, -4 );
	}

	/**
	 * @param string $token Token.
	 * @return string
	 */
	private static function current_hint( $token ) {
		$data = self::read( $token );
		if ( $data && ! empty( $data['hint'] ) ) {
			return (string) $data['hint'];
		}
		return __( 'SMS / E-posta', 'hub-entegrasyon' );
	}

	/**
	 * Human destination label for subtitle.
	 *
	 * @param string $hint Hint from issue().
	 * @return string
	 */
	private static function hint_where( $hint ) {
		$hint = (string) $hint;
		$has_sms  = false !== strpos( $hint, 'SMS' );
		$has_mail = false !== strpos( $hint, 'posta' ) || false !== stripos( $hint, 'mail' );
		if ( $has_sms && $has_mail ) {
			return __( 'telefonunuza ve e-postanıza', 'hub-entegrasyon' );
		}
		if ( $has_mail ) {
			return __( 'e-postanıza', 'hub-entegrasyon' );
		}
		return __( 'telefonunuza', 'hub-entegrasyon' );
	}

	/**
	 * @param string $token Token.
	 * @return array|null
	 */
	private static function read( $token ) {
		if ( '' === $token ) {
			return null;
		}
		$data = get_transient( self::key( $token ) );
		if ( ! is_array( $data ) || ( isset( $data['until'] ) && (int) $data['until'] < time() ) ) {
			return null;
		}
		return $data;
	}

	/**
	 * @param string $token Token.
	 * @return string
	 */
	private static function key( $token ) {
		return 'hub_otp_' . md5( $token );
	}

	/**
	 * @return string
	 */
	private static function posted_token() {
		if ( isset( $_POST['hub_otp_token'] ) ) {
			return sanitize_text_field( wp_unslash( $_POST['hub_otp_token'] ) );
		}
		return self::current_token();
	}

	/**
	 * @return string
	 */
	private static function current_token() {
		if ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			return sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		}
		return '';
	}

	/**
	 * @param string $token Token.
	 */
	private static function set_cookie( $token ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie( self::COOKIE, $token, time() + max( 1, min( 30, absint( Hub_Settings::get( 'otp' )['ttl'] ?? 5 ) ) ) * MINUTE_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		$_COOKIE[ self::COOKIE ] = $token;
	}

	/**
	 * Clear OTP cookie.
	 */
	private static function clear_cookie() {
		if ( headers_sent() ) {
			return;
		}
		setcookie( self::COOKIE, '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		unset( $_COOKIE[ self::COOKIE ] );
	}
}
