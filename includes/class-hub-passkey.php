<?php
/**
 * Webify Passkey — WebAuthn / FIDO2 (parmak izi, yüz, PIN, güvenlik anahtarı).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Passkey
 */
class Hub_Passkey {

	const META     = 'hub_passkeys';
	const COOKIE   = 'hub_passkey_pending';
	const CHAL_TTL = 300;

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'passkey' ) ) {
			return;
		}

		add_filter( 'authenticate', array( __CLASS__, 'authenticate' ), 97, 3 );
		add_action( 'login_init', array( __CLASS__, 'maybe_reset' ) );
		add_action( 'login_form', array( __CLASS__, 'login_ui' ) );
		add_action( 'woocommerce_login_form_end', array( __CLASS__, 'login_ui' ) );
		add_filter( 'login_errors', array( __CLASS__, 'login_errors' ) );
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ) );

		add_action( 'show_user_profile', array( __CLASS__, 'profile_box' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_box' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );

		add_action( 'wp_ajax_hub_passkey_create_args', array( __CLASS__, 'ajax_create_args' ) );
		add_action( 'wp_ajax_hub_passkey_create', array( __CLASS__, 'ajax_create' ) );
		add_action( 'wp_ajax_hub_passkey_delete', array( __CLASS__, 'ajax_delete' ) );
		add_action( 'wp_ajax_hub_passkey_list', array( __CLASS__, 'ajax_list' ) );

		add_action( 'wp_ajax_nopriv_hub_passkey_login_args', array( __CLASS__, 'ajax_login_args' ) );
		add_action( 'wp_ajax_hub_passkey_login_args', array( __CLASS__, 'ajax_login_args' ) );
		add_action( 'wp_ajax_nopriv_hub_passkey_login', array( __CLASS__, 'ajax_login' ) );
		add_action( 'wp_ajax_hub_passkey_login', array( __CLASS__, 'ajax_login' ) );
		add_action( 'wp_ajax_nopriv_hub_passkey_verify', array( __CLASS__, 'ajax_verify_2fa' ) );
		add_action( 'wp_ajax_hub_passkey_verify', array( __CLASS__, 'ajax_verify_2fa' ) );
	}

	/**
	 * Clear pending passkey step.
	 */
	public static function maybe_reset() {
		if ( empty( $_GET['hub_otp_reset'] ) && empty( $_GET['hub_passkey_reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		self::clear_cookie();
	}

	/**
	 * @return array{message:string}|WP_Error
	 */
	public static function test() {
		if ( ! function_exists( 'openssl_open' ) ) {
			return new WP_Error( 'hub_passkey', __( 'OpenSSL gerekli.', 'hub-entegrasyon' ) );
		}
		if ( ! is_ssl() && 'localhost' !== self::rp_id() ) {
			return new WP_Error( 'hub_passkey', __( 'Passkey için HTTPS gerekir (localhost hariç).', 'hub-entegrasyon' ) );
		}
		try {
			self::client();
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_passkey', $e->getMessage() );
		}
		return array(
			'message' => __( 'Passkey / WebAuthn hazır. Kullanıcılar profilinden anahtar ekleyebilir.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * After password: require passkey when enabled and user has keys.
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
		$s = Hub_Settings::get( 'passkey' );
		if ( 'yes' !== ( $s['require_after_password'] ?? 'no' ) ) {
			return $user;
		}
		if ( self::skip_user( $user ) ) {
			return $user;
		}
		if ( empty( self::credentials( $user->ID ) ) ) {
			return $user;
		}

		$token = wp_generate_password( 32, false, false );
		set_transient(
			self::chal_key( $token ),
			array(
				'user_id' => (int) $user->ID,
				'type'    => '2fa',
			),
			self::CHAL_TTL
		);
		self::set_cookie( $token );

		$error = new WP_Error( 'hub_passkey_required', '' );
		$error->add_data( array( 'token' => $token ), 'hub_passkey_required' );
		return $error;
	}

	/**
	 * @param string $errors Errors.
	 * @return string
	 */
	public static function login_errors( $errors ) {
		if ( '' !== self::current_token() ) {
			return '';
		}
		return $errors;
	}

	/**
	 * Login form UI: passwordless button + 2FA panel.
	 */
	public static function login_ui() {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;

		$s           = Hub_Settings::get( 'passkey' );
		$passwordless = 'yes' === ( $s['allow_passwordless'] ?? 'yes' );
		$token        = self::current_token();
		$pending      = '' !== $token;

		echo '<div class="hub-passkey" id="hub-passkey" data-pending="' . ( $pending ? '1' : '0' ) . '" data-passwordless="' . ( $passwordless ? '1' : '0' ) . '">';
		if ( $passwordless && ! $pending ) {
			echo '<div class="hub-passkey__divider"><span>' . esc_html__( 'veya', 'hub-entegrasyon' ) . '</span></div>';
			echo '<div class="hub-passkey__passless" id="hub-passkey-passless">';
			echo '<label class="hub-passkey__label" for="hub-passkey-user">' . esc_html__( 'Kullanıcı adı veya e-posta', 'hub-entegrasyon' ) . '</label>';
			echo '<input type="text" class="hub-passkey__input" id="hub-passkey-user" name="hub_passkey_user" autocomplete="username" placeholder="' . esc_attr__( 'Kullanıcı adı veya e-posta', 'hub-entegrasyon' ) . '" />';
			echo '<button type="button" class="hub-passkey__btn hub-passkey__btn--primary" id="hub-passkey-login">' . esc_html__( 'Passkey ile giriş', 'hub-entegrasyon' ) . '</button>';
			echo '<p class="hub-passkey__hint">' . esc_html__( 'Önce kullanıcı adını yazın, sonra parmak izi / yüz / PIN ile doğrulayın.', 'hub-entegrasyon' ) . '</p>';
			echo '<p class="hub-passkey__error" id="hub-passkey-login-error" hidden></p>';
			echo '</div>';
		}
		echo '<div class="hub-passkey__panel" id="hub-passkey-2fa"' . ( $pending ? '' : ' hidden' ) . '>';
		echo '<p class="hub-passkey__title">' . esc_html__( 'Passkey doğrulama', 'hub-entegrasyon' ) . '</p>';
		echo '<p class="hub-passkey__desc">' . esc_html__( 'Kayıtlı passkey ile doğrulayın (parmak izi, yüz, PIN veya güvenlik anahtarı).', 'hub-entegrasyon' ) . '</p>';
		echo '<button type="button" class="hub-passkey__btn hub-passkey__btn--primary" id="hub-passkey-verify">' . esc_html__( 'Passkey ile doğrula', 'hub-entegrasyon' ) . '</button>';
		echo '<p class="hub-passkey__error" id="hub-passkey-error" hidden></p>';
		echo '<p class="hub-passkey__hint"><a href="' . esc_url( add_query_arg( 'hub_otp_reset', '1', wp_login_url() ) ) . '">' . esc_html__( 'Farklı hesapla giriş yap', 'hub-entegrasyon' ) . '</a></p>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Profile: manage passkeys.
	 *
	 * @param WP_User $user User.
	 */
	public static function profile_box( $user ) {
		if ( ! $user instanceof WP_User ) {
			return;
		}
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		$keys = self::credentials( $user->ID );
		?>
		<h2><?php esc_html_e( 'Webify Passkey', 'hub-entegrasyon' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label><?php esc_html_e( 'Kayıtlı anahtarlar', 'hub-entegrasyon' ); ?></label></th>
				<td>
					<div id="hub-passkey-profile" data-user="<?php echo esc_attr( (string) $user->ID ); ?>">
						<ul class="hub-passkey-list" id="hub-passkey-list">
							<?php if ( empty( $keys ) ) : ?>
								<li class="hub-passkey-list__empty"><?php esc_html_e( 'Henüz passkey yok.', 'hub-entegrasyon' ); ?></li>
							<?php else : ?>
								<?php foreach ( $keys as $key ) : ?>
									<li data-id="<?php echo esc_attr( $key['id'] ); ?>">
										<strong><?php echo esc_html( $key['label'] ); ?></strong>
										<span><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' H:i', (int) $key['added'] ) ); ?></span>
										<button type="button" class="button-link-delete hub-passkey-del" data-id="<?php echo esc_attr( $key['id'] ); ?>"><?php esc_html_e( 'Sil', 'hub-entegrasyon' ); ?></button>
									</li>
								<?php endforeach; ?>
							<?php endif; ?>
						</ul>
						<p>
							<button type="button" class="button button-primary" id="hub-passkey-add"<?php echo get_current_user_id() === (int) $user->ID ? '' : ' disabled'; ?>><?php esc_html_e( 'Passkey ekle', 'hub-entegrasyon' ); ?></button>
						</p>
						<p class="description"><?php esc_html_e( 'Windows Hello, Touch ID, Android parmak izi / yüz, cihaz PIN’i veya USB güvenlik anahtarı kullanılabilir.', 'hub-entegrasyon' ); ?></p>
						<p class="hub-passkey-msg" id="hub-passkey-msg" hidden></p>
					</div>
				</td>
			</tr>
		</table>
		<?php
	}

	/* ——— AJAX ——— */

	public static function ajax_create_args() {
		check_ajax_referer( 'hub_passkey', 'nonce' );
		// A key logs in as its owner, so only the owner may add one.
		$user_id = get_current_user_id();
		if ( ! $user_id || ( isset( $_POST['user_id'] ) && absint( $_POST['user_id'] ) !== $user_id ) ) {
			wp_send_json_error( __( 'Passkey yalnızca kendi hesabınıza eklenebilir.', 'hub-entegrasyon' ) );
		}
		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			wp_send_json_error( __( 'Kullanıcı yok.', 'hub-entegrasyon' ) );
		}

		try {
			$webauthn = self::client();
			$exclude  = array();
			foreach ( self::credentials( $user_id ) as $cred ) {
				$exclude[] = self::b64d( $cred['id'] );
			}
			$args = $webauthn->getCreateArgs(
				(string) $user->ID,
				$user->user_login,
				$user->display_name ? $user->display_name : $user->user_login,
				60,
				true,
				self::uv_required(),
				null,
				$exclude
			);
			$challenge = $webauthn->getChallenge()->getBinaryString();
			$cid       = wp_generate_password( 24, false, false );
			set_transient(
				self::chal_key( $cid ),
				array(
					'user_id'   => $user_id,
					'challenge' => base64_encode( $challenge ),
					'type'      => 'create',
				),
				self::CHAL_TTL
			);
			wp_send_json_success(
				array(
					'options'     => $args,
					'challengeId' => $cid,
				)
			);
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}
	}

	public static function ajax_create() {
		check_ajax_referer( 'hub_passkey', 'nonce' );
		// A key logs in as its owner, so only the owner may add one.
		$user_id = get_current_user_id();
		if ( ! $user_id || ( isset( $_POST['user_id'] ) && absint( $_POST['user_id'] ) !== $user_id ) ) {
			wp_send_json_error( __( 'Passkey yalnızca kendi hesabınıza eklenebilir.', 'hub-entegrasyon' ) );
		}
		$cid = isset( $_POST['challenge_id'] ) ? sanitize_text_field( wp_unslash( $_POST['challenge_id'] ) ) : '';
		$row = get_transient( self::chal_key( $cid ) );
		if ( ! is_array( $row ) || (int) $row['user_id'] !== $user_id || 'create' !== ( $row['type'] ?? '' ) ) {
			wp_send_json_error( __( 'Oturum süresi doldu. Tekrar deneyin.', 'hub-entegrasyon' ) );
		}

		$client_data = isset( $_POST['clientDataJSON'] ) ? self::b64d( wp_unslash( $_POST['clientDataJSON'] ) ) : '';
		$attestation = isset( $_POST['attestationObject'] ) ? self::b64d( wp_unslash( $_POST['attestationObject'] ) ) : '';
		$label       = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		if ( '' === $label ) {
			$label = __( 'Passkey', 'hub-entegrasyon' ) . ' ' . wp_date( 'Y-m-d H:i' );
		}

		try {
			$webauthn = self::client();
			$data     = $webauthn->processCreate(
				$client_data,
				$attestation,
				base64_decode( $row['challenge'] ),
				self::uv_required(),
				true,
				false
			);
			$cred_id = self::b64e( $data->credentialId );
			$keys    = self::credentials( $user_id );
			$keys[]  = array(
				'id'        => $cred_id,
				'publicKey' => $data->credentialPublicKey,
				'signCount' => (int) ( $data->signatureCounter ? $data->signatureCounter : 0 ),
				'label'     => $label,
				'added'     => time(),
				'aaguid'    => is_string( $data->AAGUID ) ? bin2hex( $data->AAGUID ) : '',
			);
			update_user_meta( $user_id, self::META, $keys );
			delete_transient( self::chal_key( $cid ) );
			wp_send_json_success(
				array(
					'message' => __( 'Passkey eklendi.', 'hub-entegrasyon' ),
					'keys'    => self::public_list( $user_id ),
				)
			);
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}
	}

	public static function ajax_delete() {
		check_ajax_referer( 'hub_passkey', 'nonce' );
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : get_current_user_id();
		$id      = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		if ( ! $user_id || ! $id || ! current_user_can( 'edit_user', $user_id ) ) {
			wp_send_json_error( __( 'Yetki yok.', 'hub-entegrasyon' ) );
		}
		$keys = array_values(
			array_filter(
				self::credentials( $user_id ),
				static function ( $k ) use ( $id ) {
					return ( $k['id'] ?? '' ) !== $id;
				}
			)
		);
		update_user_meta( $user_id, self::META, $keys );
		wp_send_json_success(
			array(
				'message' => __( 'Passkey silindi.', 'hub-entegrasyon' ),
				'keys'    => self::public_list( $user_id ),
			)
		);
	}

	public static function ajax_list() {
		check_ajax_referer( 'hub_passkey', 'nonce' );
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! current_user_can( 'edit_user', $user_id ) ) {
			wp_send_json_error( __( 'Yetki yok.', 'hub-entegrasyon' ) );
		}
		wp_send_json_success( array( 'keys' => self::public_list( $user_id ) ) );
	}

	public static function ajax_login_args() {
		check_ajax_referer( 'hub_passkey', 'nonce' );
		$mode  = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'passwordless';
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : self::current_token();

		$user_id = 0;
		$ids     = array();

		if ( '2fa' === $mode ) {
			$row = get_transient( self::chal_key( $token ) );
			if ( ! is_array( $row ) || empty( $row['user_id'] ) || '2fa' !== ( $row['type'] ?? '' ) ) {
				wp_send_json_error( __( 'Doğrulama oturumu yok. Tekrar giriş yapın.', 'hub-entegrasyon' ) );
			}
			$user_id = (int) $row['user_id'];
			foreach ( self::credentials( $user_id ) as $cred ) {
				$ids[] = self::b64d( $cred['id'] );
			}
		} else {
			if ( 'yes' !== ( Hub_Settings::get( 'passkey' )['allow_passwordless'] ?? 'yes' ) ) {
				wp_send_json_error( __( 'Şifresiz giriş kapalı.', 'hub-entegrasyon' ) );
			}
			$login = isset( $_POST['login'] ) ? sanitize_text_field( wp_unslash( $_POST['login'] ) ) : '';
			$login = trim( $login );
			if ( '' === $login ) {
				wp_send_json_error( __( 'Önce kullanıcı adı veya e-posta yazın.', 'hub-entegrasyon' ) );
			}
			$user = get_user_by( 'login', $login );
			if ( ! $user && is_email( $login ) ) {
				$user = get_user_by( 'email', $login );
			}
			$user_id = $user ? (int) $user->ID : 0;
			foreach ( $user_id ? self::credentials( $user_id ) : array() as $cred ) {
				$ids[] = self::b64d( $cred['id'] );
			}
			if ( empty( $ids ) ) {
				wp_send_json_error( __( 'Bu bilgiyle passkey girişi yapılamıyor. Şifrenizle girip profilinizden passkey ekleyin.', 'hub-entegrasyon' ) );
			}
		}

		try {
			$webauthn = self::client();
			$uv   = self::uv_required();
			$args = $webauthn->getGetArgs(
				$ids,
				60,
				true,
				true,
				true,
				true,
				true,
				$uv
			);
			$challenge = $webauthn->getChallenge()->getBinaryString();
			$cid       = wp_generate_password( 24, false, false );
			set_transient(
				self::chal_key( $cid ),
				array(
					'user_id'   => $user_id,
					'challenge' => base64_encode( $challenge ),
					'type'      => '2fa' === $mode ? '2fa' : 'login',
					'token'     => $token,
				),
				self::CHAL_TTL
			);
			wp_send_json_success(
				array(
					'options'     => $args,
					'challengeId' => $cid,
				)
			);
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}
	}

	public static function ajax_login() {
		check_ajax_referer( 'hub_passkey', 'nonce' );
		self::finish_assertion( 'login' );
	}

	public static function ajax_verify_2fa() {
		check_ajax_referer( 'hub_passkey', 'nonce' );
		self::finish_assertion( '2fa' );
	}

	/**
	 * @param string $expect Expected type login|2fa.
	 */
	protected static function finish_assertion( $expect ) {
		$cid = isset( $_POST['challenge_id'] ) ? sanitize_text_field( wp_unslash( $_POST['challenge_id'] ) ) : '';
		$row = get_transient( self::chal_key( $cid ) );
		if ( ! is_array( $row ) || ( $row['type'] ?? '' ) !== $expect || empty( $row['challenge'] ) ) {
			wp_send_json_error( __( 'Oturum süresi doldu.', 'hub-entegrasyon' ) );
		}

		$id_b64      = isset( $_POST['id'] ) ? (string) wp_unslash( $_POST['id'] ) : '';
		$client_data = isset( $_POST['clientDataJSON'] ) ? self::b64d( wp_unslash( $_POST['clientDataJSON'] ) ) : '';
		$auth_data   = isset( $_POST['authenticatorData'] ) ? self::b64d( wp_unslash( $_POST['authenticatorData'] ) ) : '';
		$signature   = isset( $_POST['signature'] ) ? self::b64d( wp_unslash( $_POST['signature'] ) ) : '';
		$user_handle = isset( $_POST['userHandle'] ) ? (string) wp_unslash( $_POST['userHandle'] ) : '';

		// A challenge is good for one attempt.
		delete_transient( self::chal_key( $cid ) );
		if ( 'login' === $expect && 'yes' !== ( Hub_Settings::get( 'passkey' )['allow_passwordless'] ?? 'yes' ) ) {
			wp_send_json_error( __( 'Şifresiz giriş kapalı.', 'hub-entegrasyon' ) );
		}

		$cred_id = self::normalize_id( $id_b64 );
		$user_id = (int) ( $row['user_id'] ?? 0 );

		if ( ! $user_id && '' !== $user_handle ) {
			$decoded = self::b64d( $user_handle );
			if ( is_numeric( $decoded ) ) {
				$user_id = (int) $decoded;
			} elseif ( ctype_digit( $user_handle ) ) {
				$user_id = (int) $user_handle;
			}
		}

		if ( ! $user_id ) {
			$user_id = self::find_user_by_cred( $cred_id );
		}
		if ( ! $user_id ) {
			wp_send_json_error( __( 'Passkey eşleşmedi.', 'hub-entegrasyon' ) );
		}

		$cred = self::find_cred( $user_id, $cred_id );
		if ( ! $cred ) {
			wp_send_json_error( __( 'Bu passkey bu hesapta kayıtlı değil.', 'hub-entegrasyon' ) );
		}

		try {
			$webauthn = self::client();
			$ok       = $webauthn->processGet(
				$client_data,
				$auth_data,
				$signature,
				$cred['publicKey'],
				base64_decode( $row['challenge'] ),
				isset( $cred['signCount'] ) ? (int) $cred['signCount'] : null,
				self::uv_required(),
				true
			);
			if ( ! $ok ) {
				wp_send_json_error( __( 'Doğrulama başarısız.', 'hub-entegrasyon' ) );
			}
			$counter = $webauthn->getSignatureCounter();
			if ( null !== $counter ) {
				self::update_sign_count( $user_id, $cred_id, (int) $counter );
			}
		} catch ( Exception $e ) {
			wp_send_json_error( $e->getMessage() );
		}

		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			wp_send_json_error( __( 'Kullanıcı yok.', 'hub-entegrasyon' ) );
		}

		delete_transient( self::chal_key( $cid ) );
		self::clear_cookie();
		if ( ! empty( $row['token'] ) ) {
			delete_transient( self::chal_key( $row['token'] ) );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, true );
		do_action( 'wp_login', $user->user_login, $user );

		$redirect = isset( $_POST['redirect'] ) ? esc_url_raw( wp_unslash( $_POST['redirect'] ) ) : '';
		$fallback = user_can( $user, 'manage_options' ) ? admin_url() : ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' ) );
		$redirect = wp_validate_redirect( $redirect, $fallback );

		wp_send_json_success(
			array(
				'message'  => __( 'Passkey ile giriş başarılı.', 'hub-entegrasyon' ),
				'redirect' => $redirect,
			)
		);
	}

	/* ——— Assets ——— */

	public static function assets() {
		wp_enqueue_style( 'hub-passkey', HUB_URL . 'public/css/passkey.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-passkey', HUB_URL . 'public/js/passkey.js', array(), HUB_VERSION, true );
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
			'hub-passkey',
			'hubPasskey',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'hub_passkey' ),
				'redirect' => $redirect,
				'token'    => self::current_token(),
				'i18n'     => self::i18n(),
			)
		);
	}

	public static function front_assets() {
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			self::assets();
		}
	}

	public static function admin_assets( $hook ) {
		if ( 'profile.php' !== $hook && 'user-edit.php' !== $hook ) {
			return;
		}
		if ( ! Hub_Settings::is_enabled( 'passkey' ) ) {
			return;
		}
		wp_enqueue_style( 'hub-passkey', HUB_URL . 'public/css/passkey.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-passkey', HUB_URL . 'public/js/passkey.js', array(), HUB_VERSION, true );
		wp_localize_script(
			'hub-passkey',
			'hubPasskey',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'hub_passkey' ),
				'i18n'  => self::i18n(),
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	protected static function i18n() {
		return array(
			'unsupported' => __( 'Bu tarayıcı / cihaz Passkey desteklemiyor.', 'hub-entegrasyon' ),
			'cancelled'   => __( 'İşlem iptal edildi.', 'hub-entegrasyon' ),
			'working'     => __( 'Passkey bekleniyor…', 'hub-entegrasyon' ),
			'needUser'    => __( 'Önce kullanıcı adı veya e-posta yazın.', 'hub-entegrasyon' ),
			'add'         => __( 'Passkey ekle', 'hub-entegrasyon' ),
			'verify'      => __( 'Passkey ile doğrula', 'hub-entegrasyon' ),
			'login'       => __( 'Passkey ile giriş', 'hub-entegrasyon' ),
		);
	}

	/* ——— Helpers ——— */

	/**
	 * @return \lbuchs\WebAuthn\WebAuthn
	 * @throws Exception When library missing.
	 */
	protected static function client() {
		$path = HUB_PATH . 'includes/lib/webauthn/src/WebAuthn.php';
		if ( ! file_exists( $path ) ) {
			throw new Exception( __( 'WebAuthn kütüphanesi eksik.', 'hub-entegrasyon' ) );
		}
		require_once $path;
		$formats = array( 'none', 'packed', 'apple', 'android-key', 'tpm', 'fido-u2f' );
		return new \lbuchs\WebAuthn\WebAuthn(
			wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			self::rp_id(),
			$formats,
			true
		);
	}

	/**
	 * @return string
	 */
	protected static function rp_id() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $host ) && '' !== $host ? $host : 'localhost';
	}

	/**
	 * @return bool
	 */
	protected static function uv_required() {
		$s = Hub_Settings::get( 'passkey' );
		return 'yes' === ( $s['require_uv'] ?? 'yes' );
	}

	/**
	 * @param WP_User $user User.
	 * @return bool
	 */
	protected static function skip_user( $user ) {
		$s = Hub_Settings::get( 'passkey' );
		return 'yes' === ( $s['skip_admin'] ?? 'yes' ) && user_can( $user, 'manage_options' );
	}

	/**
	 * @param int $user_id User id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function credentials( $user_id ) {
		$raw = get_user_meta( $user_id, self::META, true );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * @param int $user_id User id.
	 * @return array<int,array{id:string,label:string,added:int}>
	 */
	protected static function public_list( $user_id ) {
		$out = array();
		foreach ( self::credentials( $user_id ) as $k ) {
			$out[] = array(
				'id'    => (string) ( $k['id'] ?? '' ),
				'label' => (string) ( $k['label'] ?? 'Passkey' ),
				'added' => (int) ( $k['added'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * @param int    $user_id User.
	 * @param string $cred_id Base64url id.
	 * @return array<string,mixed>|null
	 */
	protected static function find_cred( $user_id, $cred_id ) {
		foreach ( self::credentials( $user_id ) as $k ) {
			if ( self::normalize_id( $k['id'] ?? '' ) === self::normalize_id( $cred_id ) ) {
				return $k;
			}
		}
		return null;
	}

	/**
	 * @param string $cred_id Id.
	 * @return int
	 */
	protected static function find_user_by_cred( $cred_id ) {
		$users = get_users(
			array(
				'meta_key'     => self::META,
				'meta_compare' => 'EXISTS',
				'fields'       => 'ID',
				'number'       => 200,
			)
		);
		foreach ( $users as $uid ) {
			if ( self::find_cred( (int) $uid, $cred_id ) ) {
				return (int) $uid;
			}
		}
		return 0;
	}

	/**
	 * @param int    $user_id User.
	 * @param string $cred_id Id.
	 * @param int    $count   Counter.
	 */
	protected static function update_sign_count( $user_id, $cred_id, $count ) {
		$keys = self::credentials( $user_id );
		foreach ( $keys as &$k ) {
			if ( self::normalize_id( $k['id'] ?? '' ) === self::normalize_id( $cred_id ) ) {
				$k['signCount'] = $count;
			}
		}
		unset( $k );
		update_user_meta( $user_id, self::META, $keys );
	}

	/**
	 * @param string $id Token.
	 * @return string
	 */
	protected static function chal_key( $id ) {
		return 'hub_pk_' . md5( $id );
	}

	/**
	 * @param string $bin Binary or already string.
	 * @return string Base64url.
	 */
	protected static function b64e( $bin ) {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' );
	}

	/**
	 * @param string $b64 Base64 or base64url.
	 * @return string Binary.
	 */
	protected static function b64d( $b64 ) {
		$b64 = strtr( (string) $b64, '-_', '+/' );
		$pad = strlen( $b64 ) % 4;
		if ( $pad ) {
			$b64 .= str_repeat( '=', 4 - $pad );
		}
		$out = base64_decode( $b64, true );
		return false === $out ? '' : $out;
	}

	/**
	 * @param string $id Id.
	 * @return string
	 */
	protected static function normalize_id( $id ) {
		return self::b64e( self::b64d( $id ) );
	}

	/**
	 * @return string
	 */
	protected static function current_token() {
		if ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			return sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		}
		return '';
	}

	/**
	 * @param string $token Token.
	 */
	protected static function set_cookie( $token ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie( self::COOKIE, $token, time() + self::CHAL_TTL, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		$_COOKIE[ self::COOKIE ] = $token;
	}

	/**
	 * Clear pending cookie.
	 */
	protected static function clear_cookie() {
		if ( headers_sent() ) {
			return;
		}
		setcookie( self::COOKIE, '', time() - HOUR_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		unset( $_COOKIE[ self::COOKIE ] );
	}
}
