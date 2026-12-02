<?php
/**
 * Webify Captcha — Cloudflare Turnstile, Google reCAPTCHA, hCaptcha.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Captcha
 */
class Hub_Captcha {

	/**
	 * Aynı istekte token bir kez doğrulanır (WP authenticate + WC login çift tetiklenmesin).
	 *
	 * @var bool
	 */
	protected static $verified_ok = false;

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'captcha' ) ) {
			return;
		}

		add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );

		// Render.
		add_action( 'login_form', array( __CLASS__, 'render_login' ) );
		add_action( 'register_form', array( __CLASS__, 'render_register' ) );
		add_action( 'lostpassword_form', array( __CLASS__, 'render_lostpassword' ) );
		add_action( 'resetpass_form', array( __CLASS__, 'render_resetpass' ) );
		add_action( 'comment_form_after_fields', array( __CLASS__, 'render_comment' ) );
		add_action( 'comment_form_logged_in_after', array( __CLASS__, 'render_comment' ) );
		add_action( 'woocommerce_login_form', array( __CLASS__, 'render_wc_login' ) );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'render_wc_register' ) );
		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'render_wc_checkout' ) );

		// Validate.
		add_filter( 'authenticate', array( __CLASS__, 'check_login' ), 30, 3 );
		add_filter( 'registration_errors', array( __CLASS__, 'check_register' ), 30, 3 );
		add_action( 'lostpassword_post', array( __CLASS__, 'check_lostpassword' ), 10, 1 );
		add_action( 'validate_password_reset', array( __CLASS__, 'check_resetpass' ), 10, 2 );
		add_filter( 'preprocess_comment', array( __CLASS__, 'check_comment' ) );
		add_filter( 'woocommerce_process_login_errors', array( __CLASS__, 'check_wc_login' ), 30, 3 );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'check_wc_register' ), 30, 3 );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'check_wc_checkout' ) );

		// Public helper for custom forms.
		add_action( 'hub_captcha_render', array( __CLASS__, 'render_for' ), 10, 1 );
		add_filter( 'hub_captcha_verify', array( __CLASS__, 'verify_filter' ), 10, 2 );
	}

	/**
	 * @return array{message:string}|WP_Error
	 */
	public static function test() {
		$s = Hub_Settings::get( 'captcha' );
		$provider = self::provider();
		if ( '' === $provider ) {
			return new WP_Error( 'hub_captcha', __( 'Sağlayıcı seçilmedi.', 'hub-entegrasyon' ) );
		}
		if ( '' === self::site_key() || '' === self::secret_key() ) {
			return new WP_Error( 'hub_captcha', __( 'Site key ve secret key gerekli.', 'hub-entegrasyon' ) );
		}
		$locs = self::active_locations();
		if ( empty( $locs ) ) {
			return new WP_Error( 'hub_captcha', __( 'Hiçbir kullanım yeri açılmamış.', 'hub-entegrasyon' ) );
		}
		$labels = self::location_labels();
		$names  = array();
		foreach ( $locs as $loc ) {
			$names[] = isset( $labels[ $loc ] ) ? $labels[ $loc ] : $loc;
		}
		return array(
			'message' => sprintf(
				/* translators: 1: provider, 2: locations */
				__( 'Sağlayıcı: %1$s. Aktif yerler: %2$s', 'hub-entegrasyon' ),
				self::provider_label( $provider ),
				implode( ', ', $names )
			),
		);
	}

	/* ——— Settings helpers ——— */

	/**
	 * @return string turnstile|recaptcha_v2|recaptcha_v3|hcaptcha|
	 */
	public static function provider() {
		$s = Hub_Settings::get( 'captcha' );
		$p = isset( $s['provider'] ) ? (string) $s['provider'] : 'turnstile';
		$ok = array( 'turnstile', 'recaptcha_v2', 'recaptcha_v3', 'hcaptcha' );
		return in_array( $p, $ok, true ) ? $p : '';
	}

	/**
	 * @param string $provider Provider.
	 * @return string
	 */
	public static function provider_label( $provider ) {
		$map = array(
			'turnstile'    => 'Cloudflare Turnstile',
			'recaptcha_v2' => 'Google reCAPTCHA v2',
			'recaptcha_v3' => 'Google reCAPTCHA v3',
			'hcaptcha'     => 'hCaptcha',
		);
		return isset( $map[ $provider ] ) ? $map[ $provider ] : $provider;
	}

	/**
	 * @return string
	 */
	public static function site_key() {
		$s = Hub_Settings::get( 'captcha' );
		return isset( $s['site_key'] ) ? trim( (string) $s['site_key'] ) : '';
	}

	/**
	 * @return string
	 */
	public static function secret_key() {
		$s = Hub_Settings::get( 'captcha' );
		return isset( $s['secret_key'] ) ? trim( (string) $s['secret_key'] ) : '';
	}

	/**
	 * @return float
	 */
	public static function v3_score() {
		$s = Hub_Settings::get( 'captcha' );
		$n = isset( $s['v3_score'] ) ? (float) $s['v3_score'] : 0.5;
		if ( $n < 0 ) {
			$n = 0;
		}
		if ( $n > 1 ) {
			$n = 1;
		}
		return $n;
	}

	/**
	 * @return array<string,string>
	 */
	public static function location_labels() {
		return array(
			'login'          => __( 'WP giriş', 'hub-entegrasyon' ),
			'register'       => __( 'WP kayıt', 'hub-entegrasyon' ),
			'lostpassword'   => __( 'Şifremi unuttum', 'hub-entegrasyon' ),
			'resetpass'      => __( 'Şifre sıfırlama', 'hub-entegrasyon' ),
			'comment'        => __( 'Yorum formu', 'hub-entegrasyon' ),
			'wc_login'       => __( 'WooCommerce giriş', 'hub-entegrasyon' ),
			'wc_register'    => __( 'WooCommerce kayıt', 'hub-entegrasyon' ),
			'wc_checkout'    => __( 'WooCommerce ödeme', 'hub-entegrasyon' ),
		);
	}

	/**
	 * @param string $loc Location key.
	 * @return bool
	 */
	public static function enabled_for( $loc ) {
		if ( ! Hub_Settings::is_enabled( 'captcha' ) ) {
			return false;
		}
		if ( '' === self::provider() || '' === self::site_key() || '' === self::secret_key() ) {
			return false;
		}
		$s   = Hub_Settings::get( 'captcha' );
		$key = 'loc_' . $loc;
		return 'yes' === ( $s[ $key ] ?? 'no' );
	}

	/**
	 * @return array<int,string>
	 */
	public static function active_locations() {
		$out = array();
		foreach ( array_keys( self::location_labels() ) as $loc ) {
			if ( self::enabled_for( $loc ) ) {
				$out[] = $loc;
			}
		}
		return $out;
	}

	/* ——— Assets ——— */

	public static function enqueue() {
		if ( is_admin() && ! self::is_login_screen() ) {
			return;
		}
		$need = false;
		foreach ( array_keys( self::location_labels() ) as $loc ) {
			if ( self::enabled_for( $loc ) && self::context_matches( $loc ) ) {
				$need = true;
				break;
			}
		}
		// Always load on login screen if any WP auth loc is on.
		if ( self::is_login_screen() ) {
			foreach ( array( 'login', 'register', 'lostpassword', 'resetpass' ) as $loc ) {
				if ( self::enabled_for( $loc ) ) {
					$need = true;
					break;
				}
			}
		}
		if ( ! $need && ! doing_action( 'hub_captcha_render' ) ) {
			// Still allow explicit render later via shortcode-like action — enqueue lightly if any loc on.
			if ( empty( self::active_locations() ) ) {
				return;
			}
			// Front pages: only if WC or comments likely.
			if ( ! is_singular() && ! ( function_exists( 'is_account_page' ) && is_account_page() ) && ! ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
				return;
			}
			$need = true;
		}
		if ( ! $need ) {
			return;
		}

		$provider = self::provider();
		$site_key = self::site_key();
		$handle   = 'hub-captcha';

		if ( 'turnstile' === $provider ) {
			wp_enqueue_script( $handle, 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true );
		} elseif ( 'hcaptcha' === $provider ) {
			wp_enqueue_script( $handle, 'https://js.hcaptcha.com/1/api.js', array(), null, true );
		} elseif ( 'recaptcha_v2' === $provider || 'recaptcha_v3' === $provider ) {
			$url = 'https://www.google.com/recaptcha/api.js';
			if ( 'recaptcha_v3' === $provider ) {
				$url = add_query_arg( 'render', rawurlencode( $site_key ), $url );
			}
			wp_enqueue_script( $handle, $url, array(), null, true );
		}

		wp_enqueue_style( 'hub-captcha', HUB_URL . 'public/css/captcha.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-captcha-boot', HUB_URL . 'public/js/captcha.js', array( $handle ), HUB_VERSION, true );
		wp_localize_script(
			'hub-captcha-boot',
			'hubCaptcha',
			array(
				'provider' => $provider,
				'siteKey'  => $site_key,
				'v3Score'  => self::v3_score(),
				'action'   => 'hub_form',
			)
		);
	}

	/**
	 * @return bool
	 */
	protected static function is_login_screen() {
		return isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'];
	}

	/**
	 * Rough front context check.
	 *
	 * @param string $loc Location.
	 * @return bool
	 */
	protected static function context_matches( $loc ) {
		if ( self::is_login_screen() ) {
			return in_array( $loc, array( 'login', 'register', 'lostpassword', 'resetpass' ), true );
		}
		if ( in_array( $loc, array( 'wc_login', 'wc_register' ), true ) ) {
			return function_exists( 'is_account_page' ) && is_account_page();
		}
		if ( 'wc_checkout' === $loc ) {
			return function_exists( 'is_checkout' ) && is_checkout();
		}
		if ( 'comment' === $loc ) {
			return is_singular() && comments_open();
		}
		return false;
	}

	/* ——— Render ——— */

	public static function render_login() {
		self::render_for( 'login' );
	}
	public static function render_register() {
		self::render_for( 'register' );
	}
	public static function render_lostpassword() {
		self::render_for( 'lostpassword' );
	}
	public static function render_resetpass() {
		self::render_for( 'resetpass' );
	}
	public static function render_comment() {
		self::render_for( 'comment' );
	}
	public static function render_wc_login() {
		self::render_for( 'wc_login' );
	}
	public static function render_wc_register() {
		self::render_for( 'wc_register' );
	}
	public static function render_wc_checkout() {
		self::render_for( 'wc_checkout' );
	}

	/**
	 * @param string $loc Location key.
	 */
	public static function render_for( $loc ) {
		$loc = sanitize_key( (string) $loc );
		if ( ! self::enabled_for( $loc ) ) {
			return;
		}
		$provider = self::provider();
		$site_key = self::site_key();
		echo '<div class="hub-captcha" data-hub-captcha="' . esc_attr( $loc ) . '" data-provider="' . esc_attr( $provider ) . '">';
		if ( 'turnstile' === $provider ) {
			echo '<div class="cf-turnstile" data-sitekey="' . esc_attr( $site_key ) . '" data-theme="light"></div>';
		} elseif ( 'hcaptcha' === $provider ) {
			echo '<div class="h-captcha" data-sitekey="' . esc_attr( $site_key ) . '"></div>';
		} elseif ( 'recaptcha_v2' === $provider ) {
			echo '<div class="g-recaptcha" data-sitekey="' . esc_attr( $site_key ) . '"></div>';
		} elseif ( 'recaptcha_v3' === $provider ) {
			echo '<input type="hidden" name="g-recaptcha-response" class="hub-captcha-v3" value="" />';
			echo '<p class="hub-captcha__note">' . esc_html__( 'Bu form Google reCAPTCHA v3 ile korunur.', 'hub-entegrasyon' ) . '</p>';
		}
		echo '</div>';
	}

	/* ——— Validate ——— */

	/**
	 * @param WP_User|WP_Error|null $user User.
	 * @param string                $username Username.
	 * @param string                $password Password.
	 * @return WP_User|WP_Error|null
	 */
	public static function check_login( $user, $username, $password ) {
		unset( $username );
		if ( '' === $password ) {
			return $user;
		}
		// Gerçek WooCommerce girişi: alanın varlığı yetmez, nonce geçerli olmalı ve wp-login.php olmamalı.
		$nonce = isset( $_POST['woocommerce-login-nonce'] ) && is_scalar( $_POST['woocommerce-login-nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce-login-nonce'] ) ) : '';
		if ( '' !== $nonce && ! self::is_login_screen() && wp_verify_nonce( $nonce, 'woocommerce-login' ) ) {
			$check = self::verify_request( 'wc_login' );
			return is_wp_error( $check ) ? $check : $user;
		}
		if ( ! self::enabled_for( 'login' ) ) {
			return $user;
		}
		// Skip when OTP/Passkey secondary step already owns the flow.
		if ( is_wp_error( $user ) && in_array( $user->get_error_code(), array( 'hub_otp_required', 'hub_passkey_required' ), true ) ) {
			return $user;
		}
		$check = self::verify_request( 'login' );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		return $user;
	}

	/**
	 * @param WP_Error $errors Errors.
	 * @param string   $sanitized_user_login Login.
	 * @param string   $user_email Email.
	 * @return WP_Error
	 */
	public static function check_register( $errors, $sanitized_user_login, $user_email ) {
		unset( $sanitized_user_login, $user_email );
		if ( ! self::enabled_for( 'register' ) ) {
			return $errors;
		}
		$check = self::verify_request( 'register' );
		if ( is_wp_error( $check ) ) {
			$errors->add( $check->get_error_code(), $check->get_error_message() );
		}
		return $errors;
	}

	/**
	 * @param WP_Error $errors Errors.
	 */
	public static function check_lostpassword( $errors ) {
		if ( ! self::enabled_for( 'lostpassword' ) ) {
			return;
		}
		if ( ! ( $errors instanceof WP_Error ) ) {
			return;
		}
		$check = self::verify_request( 'lostpassword' );
		if ( is_wp_error( $check ) ) {
			$errors->add( $check->get_error_code(), $check->get_error_message() );
		}
	}

	/**
	 * @param WP_Error         $errors Errors.
	 * @param WP_User|null|false $user User.
	 */
	public static function check_resetpass( $errors, $user ) {
		unset( $user );
		if ( ! self::enabled_for( 'resetpass' ) ) {
			return;
		}
		if ( ! ( $errors instanceof WP_Error ) ) {
			return;
		}
		$check = self::verify_request( 'resetpass' );
		if ( is_wp_error( $check ) ) {
			$errors->add( $check->get_error_code(), $check->get_error_message() );
		}
	}

	/**
	 * @param array<string,mixed> $commentdata Comment.
	 * @return array<string,mixed>
	 */
	public static function check_comment( $commentdata ) {
		if ( ! self::enabled_for( 'comment' ) ) {
			return $commentdata;
		}
		// Logged-in users: still check if widget shown.
		$check = self::verify_request( 'comment' );
		if ( is_wp_error( $check ) ) {
			wp_die( esc_html( $check->get_error_message() ), esc_html__( 'Captcha', 'hub-entegrasyon' ), array( 'response' => 403, 'back_link' => true ) );
		}
		return $commentdata;
	}

	/**
	 * @param WP_Error $errors Errors.
	 * @param string   $username Username.
	 * @param string   $password Password.
	 * @return WP_Error
	 */
	public static function check_wc_login( $errors, $username, $password ) {
		unset( $username, $password );
		if ( ! self::enabled_for( 'wc_login' ) ) {
			return $errors;
		}
		$check = self::verify_request( 'wc_login' );
		if ( is_wp_error( $check ) ) {
			$errors->add( $check->get_error_code(), $check->get_error_message() );
		}
		return $errors;
	}

	/**
	 * @param WP_Error $errors Errors.
	 * @param string   $username Username.
	 * @param string   $email Email.
	 * @return WP_Error
	 */
	public static function check_wc_register( $errors, $username, $email ) {
		unset( $username, $email );
		if ( ! self::enabled_for( 'wc_register' ) ) {
			return $errors;
		}
		$check = self::verify_request( 'wc_register' );
		if ( is_wp_error( $check ) ) {
			$errors->add( $check->get_error_code(), $check->get_error_message() );
		}
		return $errors;
	}

	public static function check_wc_checkout() {
		if ( ! self::enabled_for( 'wc_checkout' ) ) {
			return;
		}
		$check = self::verify_request( 'wc_checkout' );
		if ( is_wp_error( $check ) && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice( $check->get_error_message(), 'error' );
		}
	}

	/**
	 * Filter helper: apply_filters( 'hub_captcha_verify', true, 'custom_loc' ).
	 *
	 * @param mixed  $pass Pass-through.
	 * @param string $loc  Location.
	 * @return true|WP_Error
	 */
	public static function verify_filter( $pass, $loc = '' ) {
		unset( $pass );
		return self::verify_request( sanitize_key( (string) $loc ) );
	}

	/**
	 * @param string $loc Location.
	 * @return true|WP_Error
	 */
	public static function verify_request( $loc ) {
		if ( self::$verified_ok ) {
			return true;
		}

		if ( ! self::enabled_for( $loc ) && '' !== $loc ) {
			// Custom loc via filter may not be in settings toggles — if site keys exist and loc empty skip.
			if ( ! in_array( $loc, array_keys( self::location_labels() ), true ) ) {
				// Allow custom locations only when captcha card is on + keys set.
				if ( ! Hub_Settings::is_enabled( 'captcha' ) || '' === self::site_key() || '' === self::secret_key() ) {
					return true;
				}
			} else {
				return true;
			}
		}

		$token = self::posted_token();
		if ( '' === $token ) {
			return new WP_Error( 'hub_captcha', __( 'Captcha doğrulaması gerekli.', 'hub-entegrasyon' ) );
		}

		$result = self::siteverify( $token, $loc );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::$verified_ok = true;
		return true;
	}

	/**
	 * @return string
	 */
	protected static function posted_token() {
		$keys = array( 'cf-turnstile-response', 'h-captcha-response', 'g-recaptcha-response' );
		foreach ( $keys as $key ) {
			if ( ! empty( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				return sanitize_text_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		}
		return '';
	}

	/**
	 * @param string $token Token.
	 * @param string $loc   Location / action.
	 * @return true|WP_Error
	 */
	public static function siteverify( $token, $loc = '' ) {
		$provider = self::provider();
		$secret   = self::secret_key();
		if ( '' === $provider || '' === $secret ) {
			return new WP_Error( 'hub_captcha', __( 'Captcha ayarları eksik.', 'hub-entegrasyon' ) );
		}

		$url = '';
		if ( 'turnstile' === $provider ) {
			$url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
		} elseif ( 'hcaptcha' === $provider ) {
			$url = 'https://hcaptcha.com/siteverify';
		} else {
			$url = 'https://www.google.com/recaptcha/api/siteverify';
		}

		$body = array(
			'secret'   => $secret,
			'response' => $token,
		);
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' !== $ip ) {
			$body['remoteip'] = $ip;
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 12,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'hub_captcha', __( 'Captcha sunucusuna ulaşılamadı.', 'hub-entegrasyon' ) );
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['success'] ) ) {
			return new WP_Error( 'hub_captcha', __( 'Captcha doğrulaması başarısız. Tekrar deneyin.', 'hub-entegrasyon' ) );
		}

		if ( 'recaptcha_v3' === $provider ) {
			$score = isset( $data['score'] ) ? (float) $data['score'] : 0;
			if ( $score < self::v3_score() ) {
				return new WP_Error( 'hub_captcha', __( 'Captcha skoru düşük. Tekrar deneyin.', 'hub-entegrasyon' ) );
			}
		}

		unset( $loc );
		return true;
	}
}
