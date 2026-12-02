<?php
/**
 * Webify Formlar — WPForms benzeri çoklu form oluşturucu + shortcode.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Forms
 */
class Hub_Forms {

	const OPTION_FORMS   = 'hub_forms';
	const OPTION_ENTRIES = 'hub_form_entries';
	const MAX_ENTRIES    = 500;

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'forms' ) ) {
			return;
		}

		add_shortcode( 'hub_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ) );
		add_action( 'wp_ajax_hub_form_submit', array( __CLASS__, 'ajax_submit' ) );
		add_action( 'wp_ajax_nopriv_hub_form_submit', array( __CLASS__, 'ajax_submit' ) );

		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'wp_ajax_hub_forms_save', array( __CLASS__, 'ajax_save_form' ) );
		add_action( 'wp_ajax_hub_forms_delete', array( __CLASS__, 'ajax_delete_form' ) );
		add_action( 'wp_ajax_hub_forms_delete_entry', array( __CLASS__, 'ajax_delete_entry' ) );
	}

	/**
	 * @return array{message:string}|WP_Error
	 */
	public static function test() {
		$forms = self::all_forms();
		$n     = count( $forms );
		if ( 0 === $n ) {
			return new WP_Error( 'hub_forms', __( 'Henüz form yok. Form yöneticisinden ekleyin.', 'hub-entegrasyon' ) );
		}
		return array(
			'message' => sprintf(
				/* translators: %d: form count */
				__( '%d form hazır. Shortcode: [hub_form id="…"]', 'hub-entegrasyon' ),
				$n
			),
		);
	}

	/* ——— Storage ——— */

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function all_forms() {
		$raw = get_option( self::OPTION_FORMS, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $form ) {
			if ( is_array( $form ) && ! empty( $form['id'] ) ) {
				$out[] = self::normalize_form( $form );
			}
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $forms Forms.
	 */
	protected static function save_forms( $forms ) {
		$clean = array();
		foreach ( $forms as $form ) {
			if ( is_array( $form ) && ! empty( $form['id'] ) ) {
				$clean[] = self::normalize_form( $form );
			}
		}
		update_option( self::OPTION_FORMS, array_values( $clean ), false );
	}

	/**
	 * @param string $id Form id.
	 * @return array<string,mixed>|null
	 */
	public static function get_form( $id ) {
		$id = sanitize_key( (string) $id );
		foreach ( self::all_forms() as $form ) {
			if ( $form['id'] === $id ) {
				return $form;
			}
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $form Raw.
	 * @return array<string,mixed>
	 */
	protected static function normalize_form( $form ) {
		$id = isset( $form['id'] ) ? sanitize_key( (string) $form['id'] ) : self::new_id();
		$fields = array();
		if ( ! empty( $form['fields'] ) && is_array( $form['fields'] ) ) {
			foreach ( $form['fields'] as $f ) {
				$nf = self::normalize_field( $f );
				if ( $nf ) {
					$fields[] = $nf;
				}
			}
		}
		$settings = isset( $form['settings'] ) && is_array( $form['settings'] ) ? $form['settings'] : array();
		return array(
			'id'       => $id,
			'title'    => sanitize_text_field( isset( $form['title'] ) ? (string) $form['title'] : '' ),
			'fields'   => $fields,
			'settings' => array(
				'submit_label'    => sanitize_text_field( isset( $settings['submit_label'] ) ? (string) $settings['submit_label'] : __( 'Gönder', 'hub-entegrasyon' ) ),
				'success_message' => sanitize_text_field( isset( $settings['success_message'] ) ? (string) $settings['success_message'] : __( 'Teşekkürler! Mesajınız alındı.', 'hub-entegrasyon' ) ),
				'email_to'        => sanitize_text_field( isset( $settings['email_to'] ) ? (string) $settings['email_to'] : '' ),
				'email_subject'   => sanitize_text_field( isset( $settings['email_subject'] ) ? (string) $settings['email_subject'] : __( 'Yeni form gönderimi', 'hub-entegrasyon' ) ),
				'show_title'      => ( isset( $settings['show_title'] ) && 'no' === $settings['show_title'] ) ? 'no' : 'yes',
				'store_entries'   => ( isset( $settings['store_entries'] ) && 'no' === $settings['store_entries'] ) ? 'no' : 'yes',
				'use_captcha'     => ( isset( $settings['use_captcha'] ) && 'yes' === $settings['use_captcha'] ) ? 'yes' : 'no',
			),
			'updated'  => isset( $form['updated'] ) ? absint( $form['updated'] ) : time(),
		);
	}

	/**
	 * @param mixed $f Field.
	 * @return array<string,mixed>|null
	 */
	protected static function normalize_field( $f ) {
		if ( ! is_array( $f ) ) {
			return null;
		}
		$types = array( 'text', 'email', 'tel', 'url', 'number', 'textarea', 'select', 'checkbox', 'radio', 'date', 'hidden' );
		$type  = isset( $f['type'] ) ? sanitize_key( (string) $f['type'] ) : 'text';
		if ( ! in_array( $type, $types, true ) ) {
			$type = 'text';
		}
		$id = isset( $f['id'] ) ? sanitize_key( (string) $f['id'] ) : 'f_' . wp_generate_password( 6, false, false );
		$options = array();
		if ( ! empty( $f['options'] ) ) {
			if ( is_array( $f['options'] ) ) {
				foreach ( $f['options'] as $opt ) {
					$opt = sanitize_text_field( (string) $opt );
					if ( '' !== $opt ) {
						$options[] = $opt;
					}
				}
			} else {
				$lines = preg_split( '/\r\n|\r|\n/', (string) $f['options'] );
				foreach ( (array) $lines as $line ) {
					$line = sanitize_text_field( trim( (string) $line ) );
					if ( '' !== $line ) {
						$options[] = $line;
					}
				}
			}
		}
		return array(
			'id'          => $id,
			'type'        => $type,
			'label'       => sanitize_text_field( isset( $f['label'] ) ? (string) $f['label'] : '' ),
			'placeholder' => sanitize_text_field( isset( $f['placeholder'] ) ? (string) $f['placeholder'] : '' ),
			'required'    => ! empty( $f['required'] ) && 'no' !== $f['required'],
			'options'     => $options,
			'default'     => sanitize_text_field( isset( $f['default'] ) ? (string) $f['default'] : '' ),
			'hint'        => sanitize_text_field( isset( $f['hint'] ) ? (string) $f['hint'] : '' ),
			'width'       => self::normalize_width( isset( $f['width'] ) ? $f['width'] : '100' ),
		);
	}

	/**
	 * @param mixed $width Width.
	 * @return string 100|50|33
	 */
	protected static function normalize_width( $width ) {
		$w = (string) $width;
		if ( in_array( $w, array( '33', '50', '100' ), true ) ) {
			return $w;
		}
		if ( in_array( $w, array( '33%', '50%', '100%' ), true ) ) {
			return str_replace( '%', '', $w );
		}
		return '100';
	}

	/**
	 * @return string
	 */
	protected static function new_id() {
		return 'f_' . strtolower( wp_generate_password( 8, false, false ) );
	}

	/* ——— Entries ——— */

	/**
	 * @param string $form_id Form id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function get_entries( $form_id = '' ) {
		$raw = get_option( self::OPTION_ENTRIES, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$form_id = sanitize_key( (string) $form_id );
		$out     = array();
		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['id'] ) ) {
				continue;
			}
			if ( '' !== $form_id && ( ! isset( $entry['form_id'] ) || $entry['form_id'] !== $form_id ) ) {
				continue;
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $entry Entry.
	 */
	protected static function add_entry( $entry ) {
		$raw = get_option( self::OPTION_ENTRIES, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}
		array_unshift( $raw, $entry );
		if ( count( $raw ) > self::MAX_ENTRIES ) {
			$raw = array_slice( $raw, 0, self::MAX_ENTRIES );
		}
		update_option( self::OPTION_ENTRIES, array_values( $raw ), false );
	}

	/* ——— Front ——— */

	public static function front_assets() {
		wp_register_style( 'hub-forms', HUB_URL . 'public/css/forms.css', array(), HUB_VERSION );
		wp_register_script( 'hub-forms', HUB_URL . 'public/js/forms.js', array(), HUB_VERSION, true );
		wp_localize_script(
			'hub-forms',
			'hubForms',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'hub_form_submit' ),
				'sending' => __( 'Gönderiliyor…', 'hub-entegrasyon' ),
				'success' => __( 'Teşekkürler!', 'hub-entegrasyon' ),
				'error'   => __( 'Gönderilemedi. Tekrar deneyin.', 'hub-entegrasyon' ),
			)
		);
	}

	/**
	 * @param array<string,string> $atts Atts.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id' => '',
			),
			$atts,
			'hub_form'
		);
		$form = self::get_form( $atts['id'] );
		if ( ! $form ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="hub-form__msg hub-form__msg--err">' . esc_html__( 'Form bulunamadı. Shortcode id kontrol edin.', 'hub-entegrasyon' ) . '</p>';
			}
			return '';
		}

		wp_enqueue_style( 'hub-forms' );
		wp_enqueue_script( 'hub-forms' );

		if ( 'yes' === $form['settings']['use_captcha'] && class_exists( 'Hub_Captcha' ) && Hub_Settings::is_enabled( 'captcha' ) ) {
			self::enqueue_captcha_scripts();
		}

		ob_start();
		self::render_form( $form );
		return (string) ob_get_clean();
	}

	/**
	 * @param array<string,mixed> $form Form.
	 */
	public static function render_form( $form ) {
		$sid = esc_attr( $form['id'] );
		?>
		<div class="hub-form" data-hub-form="<?php echo $sid; ?>">
			<?php if ( 'yes' === $form['settings']['show_title'] && '' !== $form['title'] ) : ?>
				<h3 class="hub-form__title"><?php echo esc_html( $form['title'] ); ?></h3>
			<?php endif; ?>
			<div class="hub-form__body">
				<form class="hub-form__el" method="post" novalidate>
					<input type="hidden" name="form_id" value="<?php echo $sid; ?>" />
					<div aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden"><input type="text" name="hub_website" value="" tabindex="-1" autocomplete="off" /></div>
					<?php wp_nonce_field( 'hub_form_' . $form['id'], 'hub_form_nonce' ); ?>
					<div class="hub-form__grid">
					<?php foreach ( $form['fields'] as $field ) : ?>
						<?php self::render_field( $field ); ?>
					<?php endforeach; ?>
					</div>
					<?php
					if ( 'yes' === $form['settings']['use_captcha'] && class_exists( 'Hub_Captcha' ) ) {
						self::render_captcha_widget();
					}
					?>
					<div class="hub-form__actions">
						<button type="submit" class="hub-form__submit"><?php echo esc_html( $form['settings']['submit_label'] ); ?></button>
					</div>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * Captcha widget (Webify Captcha anahtarları varsa).
	 */
	protected static function enqueue_captcha_scripts() {
		if ( ! class_exists( 'Hub_Captcha' ) ) {
			return;
		}
		$provider = Hub_Captcha::provider();
		$site_key = Hub_Captcha::site_key();
		if ( '' === $provider || '' === $site_key ) {
			return;
		}
		$handle = 'hub-captcha';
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
				'v3Score'  => Hub_Captcha::v3_score(),
				'action'   => 'hub_form',
			)
		);
	}

	/**
	 * Captcha widget (Webify Captcha anahtarları varsa).
	 */
	protected static function render_captcha_widget() {
		if ( ! class_exists( 'Hub_Captcha' ) ) {
			return;
		}
		$provider = Hub_Captcha::provider();
		$site_key = Hub_Captcha::site_key();
		if ( '' === $provider || '' === $site_key ) {
			return;
		}
		echo '<div class="hub-captcha hub-form__captcha">';
		if ( 'turnstile' === $provider ) {
			echo '<div class="cf-turnstile" data-sitekey="' . esc_attr( $site_key ) . '" data-theme="light"></div>';
		} elseif ( 'hcaptcha' === $provider ) {
			echo '<div class="h-captcha" data-sitekey="' . esc_attr( $site_key ) . '"></div>';
		} elseif ( 'recaptcha_v2' === $provider ) {
			echo '<div class="g-recaptcha" data-sitekey="' . esc_attr( $site_key ) . '"></div>';
		} elseif ( 'recaptcha_v3' === $provider ) {
			echo '<input type="hidden" name="g-recaptcha-response" class="hub-captcha-v3" value="" />';
		}
		echo '</div>';
	}

	/**
	 * @param array<string,mixed> $field Field.
	 */
	protected static function render_field( $field ) {
		$name = 'hubf_' . $field['id'];
		$type = $field['type'];
		$req  = ! empty( $field['required'] );
		$id   = 'hubf-' . esc_attr( $field['id'] );

		if ( 'hidden' === $type ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $field['default'] ) . '" />';
			return;
		}

		echo '<div class="hub-form__field hub-form__field--w' . esc_attr( isset( $field['width'] ) ? $field['width'] : '100' ) . '" data-type="' . esc_attr( $type ) . '">';
		if ( 'checkbox' !== $type ) {
			echo '<label class="hub-form__label" for="' . $id . '">' . esc_html( $field['label'] );
			if ( $req ) {
				echo ' <span class="hub-form__req">*</span>';
			}
			echo '</label>';
		}

		$common = ' id="' . $id . '" name="' . esc_attr( $name ) . '" class="hub-form__input"';
		if ( $req ) {
			$common .= ' required';
		}
		if ( '' !== $field['placeholder'] && ! in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
			$common .= ' placeholder="' . esc_attr( $field['placeholder'] ) . '"';
		}

		if ( 'textarea' === $type ) {
			echo '<textarea class="hub-form__textarea"' . str_replace( 'hub-form__input', 'hub-form__textarea', $common ) . '>' . esc_textarea( $field['default'] ) . '</textarea>';
		} elseif ( 'select' === $type ) {
			echo '<select class="hub-form__select" id="' . $id . '" name="' . esc_attr( $name ) . '"' . ( $req ? ' required' : '' ) . '>';
			echo '<option value="">' . esc_html( $field['placeholder'] ? $field['placeholder'] : __( 'Seçin…', 'hub-entegrasyon' ) ) . '</option>';
			foreach ( $field['options'] as $opt ) {
				$sel = ( $opt === $field['default'] ) ? ' selected' : '';
				echo '<option value="' . esc_attr( $opt ) . '"' . $sel . '>' . esc_html( $opt ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'radio' === $type ) {
			echo '<div class="hub-form__choices">';
			foreach ( $field['options'] as $i => $opt ) {
				$rid = $id . '-' . $i;
				echo '<label class="hub-form__choice"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $opt ) . '" id="' . esc_attr( $rid ) . '"' . ( $req ? ' required' : '' ) . ( $opt === $field['default'] ? ' checked' : '' ) . ' /> <span>' . esc_html( $opt ) . '</span></label>';
			}
			echo '</div>';
		} elseif ( 'checkbox' === $type ) {
			echo '<label class="hub-form__choice"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" id="' . $id . '"' . ( $req ? ' required' : '' ) . ' /> <span>' . esc_html( $field['label'] );
			if ( $req ) {
				echo ' <span class="hub-form__req">*</span>';
			}
			echo '</span></label>';
		} else {
			$map = array(
				'email'  => 'email',
				'tel'    => 'tel',
				'url'    => 'url',
				'number' => 'number',
				'date'   => 'date',
				'text'   => 'text',
			);
			$input_type = isset( $map[ $type ] ) ? $map[ $type ] : 'text';
			echo '<input type="' . esc_attr( $input_type ) . '"' . $common . ' value="' . esc_attr( $field['default'] ) . '" />';
		}

		if ( '' !== $field['hint'] ) {
			echo '<p class="hub-form__hint">' . esc_html( $field['hint'] ) . '</p>';
		}
		echo '</div>';
	}

	/* ——— Submit ——— */

	public static function ajax_submit() {
		$form_id = isset( $_POST['form_id'] ) ? sanitize_key( wp_unslash( $_POST['form_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$form    = self::get_form( $form_id );
		if ( ! $form ) {
			wp_send_json_error( array( 'message' => __( 'Form bulunamadı.', 'hub-entegrasyon' ) ), 404 );
		}

		$nonce = isset( $_POST['hub_form_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['hub_form_nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, 'hub_form_' . $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Güvenlik doğrulaması başarısız.', 'hub-entegrasyon' ) ), 403 );
		}

		if ( 'yes' === $form['settings']['use_captcha'] && class_exists( 'Hub_Captcha' ) && Hub_Settings::is_enabled( 'captcha' ) ) {
			$check = Hub_Captcha::verify_request( 'form_' . $form_id );
			if ( is_wp_error( $check ) ) {
				wp_send_json_error( array( 'message' => $check->get_error_message() ), 400 );
			}
		}

		// Bots fill every field; people never see this one.
		if ( ! empty( $_POST['hub_website'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_send_json_success( array( 'message' => $form['settings']['success_message'] ) );
		}
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$limit = 'hub_form_rate_' . md5( $ip );
		$count = (int) get_transient( $limit );
		if ( $count >= 10 ) {
			wp_send_json_error( array( 'message' => __( 'Çok fazla gönderim yapıldı. 10 dakika sonra tekrar deneyin.', 'hub-entegrasyon' ) ), 429 );
		}
		set_transient( $limit, $count + 1, 10 * MINUTE_IN_SECONDS );

		$values = array();
		$errors = array();
		foreach ( $form['fields'] as $field ) {
			$key = 'hubf_' . $field['id'];
			$raw = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( is_array( $raw ) ) {
				$raw = implode( ', ', array_map( 'sanitize_text_field', array_filter( $raw, 'is_scalar' ) ) );
			} else {
				$raw = ( 'textarea' === $field['type'] ) ? sanitize_textarea_field( (string) $raw ) : sanitize_text_field( (string) $raw );
			}
			if ( strlen( $raw ) > 5000 ) {
				$raw = wp_html_excerpt( $raw, 5000 );
			}
			if ( ! empty( $field['required'] ) && '' === $raw ) {
				$errors[] = sprintf(
					/* translators: %s: field label */
					__( '%s zorunlu.', 'hub-entegrasyon' ),
					$field['label'] ? $field['label'] : $field['id']
				);
				continue;
			}
			if ( 'email' === $field['type'] && '' !== $raw && ! is_email( $raw ) ) {
				$errors[] = __( 'Geçerli bir e-posta girin.', 'hub-entegrasyon' );
				continue;
			}
			$values[ $field['id'] ] = array(
				'label' => $field['label'],
				'value' => $raw,
				'type'  => $field['type'],
			);
		}

		if ( ! empty( $errors ) ) {
			wp_send_json_error( array( 'message' => implode( ' ', $errors ) ), 400 );
		}

		if ( 'yes' === $form['settings']['store_entries'] ) {
			self::add_entry(
				array(
					'id'      => 'e_' . strtolower( wp_generate_password( 10, false, false ) ),
					'form_id' => $form_id,
					'title'   => $form['title'],
					'values'  => $values,
					'ip'      => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
					'time'    => time(),
				)
			);
		}

		self::notify_email( $form, $values );

		Hub_Logger::add(
			'forms',
			'success',
			sprintf(
				/* translators: 1: form title, 2: entry count hint */
				__( 'Form gönderimi: %1$s', 'hub-entegrasyon' ),
				$form['title']
			)
		);

		wp_send_json_success(
			array(
				'message' => $form['settings']['success_message'],
			)
		);
	}

	/**
	 * @param array<string,mixed>              $form Form.
	 * @param array<string,array<string,mixed>> $values Values.
	 */
	protected static function notify_email( $form, $values ) {
		$to = $form['settings']['email_to'];
		if ( '' === $to ) {
			$s  = Hub_Settings::get( 'forms' );
			$to = isset( $s['default_email'] ) ? trim( (string) $s['default_email'] ) : '';
		}
		if ( '' === $to ) {
			$to = get_option( 'admin_email' );
		}
		if ( ! is_email( $to ) ) {
			return;
		}

		$lines = array();
		$lines[] = sprintf( __( 'Form: %s', 'hub-entegrasyon' ), $form['title'] );
		$lines[] = sprintf( __( 'Tarih: %s', 'hub-entegrasyon' ), wp_date( 'd.m.Y H:i' ) );
		$lines[] = '';
		foreach ( $values as $row ) {
			$lines[] = $row['label'] . ': ' . $row['value'];
		}
		$subject = $form['settings']['email_subject'];
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		// Reply-To ilk e-posta alanı.
		foreach ( $values as $row ) {
			if ( 'email' === $row['type'] && is_email( $row['value'] ) ) {
				$headers[] = 'Reply-To: ' . $row['value'];
				break;
			}
		}

		wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
	}

	/* ——— Admin ——— */

	public static function admin_menu() {
		$cap = class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			'hub-entegrasyon',
			__( 'Webify Formlar', 'hub-entegrasyon' ),
			__( 'Formlar', 'hub-entegrasyon' ),
			$cap,
			'hub-forms',
			array( __CLASS__, 'render_page' )
		);
		add_submenu_page(
			'hub-entegrasyon',
			__( 'Gelen Formlar', 'hub-entegrasyon' ),
			__( 'Gelen Formlar', 'hub-entegrasyon' ),
			$cap,
			'hub-entegrasyon-forms',
			array( 'Hub_Admin', 'render' )
		);
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function admin_assets( $hook ) {
		if ( false === strpos( (string) $hook, 'hub-forms' ) ) {
			return;
		}
		wp_enqueue_style( 'hub-forms-builder', HUB_URL . 'admin/css/forms-builder.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-forms-builder', HUB_URL . 'admin/js/forms-builder.js', array(), HUB_VERSION, true );
		wp_localize_script(
			'hub-forms-builder',
			'hubFormsBuilder',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'hub_forms_admin' ),
				'forms'    => self::all_forms(),
				'i18n'     => array(
					'saved'   => __( 'Kaydedildi.', 'hub-entegrasyon' ),
					'deleted' => __( 'Silindi.', 'hub-entegrasyon' ),
					'confirm' => __( 'Bu formu silmek istiyor musunuz?', 'hub-entegrasyon' ),
					'empty'   => __( 'Henüz alan yok. Sağdan alan ekleyin.', 'hub-entegrasyon' ),
					'newForm'    => __( 'Yeni form', 'hub-entegrasyon' ),
					'namePrompt' => __( 'Form adı', 'hub-entegrasyon' ),
					'nameNeed'   => __( 'Form adı zorunlu.', 'hub-entegrasyon' ),
					'nameNext'   => __( 'Oluştur', 'hub-entegrasyon' ),
					'nameCancel' => __( 'Vazgeç', 'hub-entegrasyon' ),
					'namePh'     => __( 'Örn. İletişim formu', 'hub-entegrasyon' ),
				),
				'fieldTypes' => self::field_type_labels(),
			)
		);
	}

	/**
	 * @return array<string,string>
	 */
	public static function field_type_labels() {
		return array(
			'text'     => __( 'Metin', 'hub-entegrasyon' ),
			'email'    => __( 'E-posta', 'hub-entegrasyon' ),
			'tel'      => __( 'Telefon', 'hub-entegrasyon' ),
			'url'      => __( 'URL', 'hub-entegrasyon' ),
			'number'   => __( 'Sayı', 'hub-entegrasyon' ),
			'textarea' => __( 'Uzun metin', 'hub-entegrasyon' ),
			'select'   => __( 'Açılır liste', 'hub-entegrasyon' ),
			'radio'    => __( 'Tek seçim', 'hub-entegrasyon' ),
			'checkbox' => __( 'Onay kutusu', 'hub-entegrasyon' ),
			'date'     => __( 'Tarih', 'hub-entegrasyon' ),
			'hidden'   => __( 'Gizli alan', 'hub-entegrasyon' ),
		);
	}

	public static function render_page() {
		$view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$form_id = isset( $_GET['form_id'] ) ? sanitize_key( wp_unslash( $_GET['form_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap hub-forms-wrap">
			<h1><?php esc_html_e( 'Webify Formlar', 'hub-entegrasyon' ); ?></h1>
			<p class="hub-forms-muted"><?php esc_html_e( 'WPForms benzeri form oluşturucu. İstediğiniz kadar form ekleyin; [hub_form id="…"] shortcode ile sayfada gösterin.', 'hub-entegrasyon' ); ?></p>

			<?php if ( 'edit' === $view ) : ?>
				<?php
				$new_title = isset( $_GET['new_title'] ) ? sanitize_text_field( wp_unslash( $_GET['new_title'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				?>
				<div class="hub-forms-toolbar hub-forms-toolbar--edit">
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=hub-forms' ) ); ?>">&larr; <?php esc_html_e( 'Liste', 'hub-entegrasyon' ); ?></a>
					<button type="button" class="button button-primary" id="hub-forms-save"><?php esc_html_e( 'Kaydet', 'hub-entegrasyon' ); ?></button>
					<span class="hub-forms-status" id="hub-forms-status"></span>
					<code class="hub-forms-code" id="hub-forms-shortcode"></code>
				</div>
				<div id="hub-forms-builder" class="hub-fb" data-form-id="<?php echo esc_attr( $form_id ); ?>" data-new-title="<?php echo esc_attr( $new_title ); ?>"></div>
			<?php elseif ( 'entries' === $view ) : ?>
				<?php self::render_entries_view( $form_id ); ?>
			<?php else : ?>
				<div class="hub-forms-toolbar">
					<button type="button" class="button button-primary" id="hub-forms-new"><?php esc_html_e( '+ Yeni form', 'hub-entegrasyon' ); ?></button>
				</div>
				<div id="hub-forms-list-root"></div>
				<div id="hub-forms-name-modal" class="hub-forms-modal" hidden>
					<div class="hub-forms-modal__box">
						<h2><?php esc_html_e( 'Yeni form', 'hub-entegrasyon' ); ?></h2>
						<p class="hub-forms-muted"><?php esc_html_e( 'Forma bir ad verin. Shortcode listede bu adla görünür.', 'hub-entegrasyon' ); ?></p>
						<label class="screen-reader-text" for="hub-forms-new-title"><?php esc_html_e( 'Form adı', 'hub-entegrasyon' ); ?></label>
						<input type="text" id="hub-forms-new-title" class="regular-text" maxlength="120" placeholder="<?php esc_attr_e( 'Örn. İletişim formu', 'hub-entegrasyon' ); ?>" />
						<p class="hub-forms-modal__err" id="hub-forms-new-err" hidden></p>
						<p class="hub-forms-modal__actions">
							<button type="button" class="button" id="hub-forms-new-cancel"><?php esc_html_e( 'Vazgeç', 'hub-entegrasyon' ); ?></button>
							<button type="button" class="button button-primary" id="hub-forms-new-go"><?php esc_html_e( 'Oluştur', 'hub-entegrasyon' ); ?></button>
						</p>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @param string $form_id Form id.
	 */
	protected static function render_entries_view( $form_id ) {
		$form    = self::get_form( $form_id );
		$entries = self::get_entries( $form_id );
		?>
		<div class="hub-forms-toolbar">
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=hub-forms' ) ); ?>">&larr; <?php esc_html_e( 'Liste', 'hub-entegrasyon' ); ?></a>
			<?php if ( $form ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=hub-forms&view=edit&form_id=' . rawurlencode( $form_id ) ) ); ?>"><?php esc_html_e( 'Formu düzenle', 'hub-entegrasyon' ); ?></a>
				<strong><?php echo esc_html( $form['title'] ); ?></strong>
			<?php endif; ?>
		</div>
		<div class="hub-forms-panel hub-forms-entries">
			<?php if ( empty( $entries ) ) : ?>
				<p class="hub-forms-empty"><?php esc_html_e( 'Henüz gönderim yok.', 'hub-entegrasyon' ); ?></p>
			<?php else : ?>
				<table>
					<thead>
						<tr>
							<th><?php esc_html_e( 'Tarih', 'hub-entegrasyon' ); ?></th>
							<th><?php esc_html_e( 'Veriler', 'hub-entegrasyon' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $entries as $entry ) : ?>
							<tr data-entry="<?php echo esc_attr( $entry['id'] ); ?>">
								<td><?php echo esc_html( wp_date( 'd.m.Y H:i', (int) $entry['time'] ) ); ?></td>
								<td>
									<?php
									foreach ( (array) $entry['values'] as $row ) {
										echo '<div><strong>' . esc_html( $row['label'] ) . ':</strong> ' . esc_html( $row['value'] ) . '</div>';
									}
									?>
								</td>
								<td>
									<button type="button" class="button hub-forms-del-entry" data-id="<?php echo esc_attr( $entry['id'] ); ?>"><?php esc_html_e( 'Sil', 'hub-entegrasyon' ); ?></button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function ajax_save_form() {
		check_ajax_referer( 'hub_forms_admin', '_nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( __( 'Yetki yok.', 'hub-entegrasyon' ), 403 );
		}
		$raw = isset( $_POST['form'] ) ? wp_unslash( $_POST['form'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$data = json_decode( is_string( $raw ) ? $raw : '', true );
		if ( ! is_array( $data ) ) {
			wp_send_json_error( __( 'Geçersiz veri.', 'hub-entegrasyon' ) );
		}
		$form = self::normalize_form( $data );
		if ( '' === trim( (string) $form['title'] ) ) {
			wp_send_json_error( __( 'Form adı zorunlu.', 'hub-entegrasyon' ) );
		}
		$form['updated'] = time();

		$forms = self::all_forms();
		$found = false;
		foreach ( $forms as $i => $f ) {
			if ( $f['id'] === $form['id'] ) {
				$forms[ $i ] = $form;
				$found       = true;
				break;
			}
		}
		if ( ! $found ) {
			$forms[] = $form;
		}
		self::save_forms( $forms );
		Hub_Logger::add(
			'forms',
			'info',
			sprintf(
				/* translators: %s: form title */
				__( 'Form kaydedildi: %s', 'hub-entegrasyon' ),
				$form['title']
			)
		);
		wp_send_json_success(
			array(
				'form'      => $form,
				'shortcode' => '[hub_form id="' . $form['id'] . '"]',
			)
		);
	}

	public static function ajax_delete_form() {
		check_ajax_referer( 'hub_forms_admin', '_nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( __( 'Yetki yok.', 'hub-entegrasyon' ), 403 );
		}
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		if ( '' === $id ) {
			wp_send_json_error( __( 'Eksik id.', 'hub-entegrasyon' ) );
		}
		$forms = array();
		foreach ( self::all_forms() as $f ) {
			if ( $f['id'] !== $id ) {
				$forms[] = $f;
			}
		}
		self::save_forms( $forms );
		wp_send_json_success();
	}

	public static function ajax_delete_entry() {
		check_ajax_referer( 'hub_forms_admin', '_nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( __( 'Yetki yok.', 'hub-entegrasyon' ), 403 );
		}
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		if ( '' === $id || ! self::delete_entry( $id ) ) {
			wp_send_json_error( __( 'Kayıt bulunamadı.', 'hub-entegrasyon' ) );
		}
		wp_send_json_success();
	}

	/**
	 * @return bool
	 */
	protected static function can_manage() {
		return current_user_can( class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options' );
	}

	/**
	 * Panel / bootstrap — Form Gelen Kutusu.
	 *
	 * @return array{forms:array<int,array<string,mixed>>,entries:array<int,array<string,mixed>>,count:int,entry_count:int,manageUrl:string}
	 */
	public static function panel_payload() {
		$forms = self::all_forms();
		$list  = array();
		foreach ( $forms as $form ) {
			$list[] = array(
				'id'        => $form['id'],
				'title'     => $form['title'],
				'shortcode' => '[hub_form id="' . $form['id'] . '"]',
				'fields'    => count( $form['fields'] ),
				'updated'   => isset( $form['updated'] ) ? (int) $form['updated'] : 0,
			);
		}

		$entries = self::get_entries( '' );
		$inbox   = array();
		foreach ( $entries as $entry ) {
			$values  = array();
			$preview = '';
			foreach ( (array) $entry['values'] as $row ) {
				$label = isset( $row['label'] ) ? (string) $row['label'] : '';
				$value = isset( $row['value'] ) ? (string) $row['value'] : '';
				$values[] = array(
					'label' => $label,
					'value' => $value,
					'type'  => isset( $row['type'] ) ? (string) $row['type'] : 'text',
				);
				if ( '' === $preview && '' !== $value ) {
					$preview = $value;
				}
			}
			$inbox[] = array(
				'id'      => $entry['id'],
				'form_id' => isset( $entry['form_id'] ) ? $entry['form_id'] : '',
				'title'   => isset( $entry['title'] ) ? $entry['title'] : '',
				'time'    => isset( $entry['time'] ) ? (int) $entry['time'] : 0,
				'ip'      => isset( $entry['ip'] ) ? (string) $entry['ip'] : '',
				'preview' => $preview,
				'values'  => $values,
			);
		}

		return array(
			'forms'       => $list,
			'entries'     => $inbox,
			'count'       => count( $list ),
			'entry_count' => count( $inbox ),
			'manageUrl'   => admin_url( 'admin.php?page=hub-forms' ),
		);
	}

	/**
	 * @param string $id Entry id.
	 * @return bool
	 */
	public static function delete_entry( $id ) {
		$id  = sanitize_key( (string) $id );
		$raw = get_option( self::OPTION_ENTRIES, array() );
		if ( ! is_array( $raw ) ) {
			return false;
		}
		$out   = array();
		$found = false;
		foreach ( $raw as $e ) {
			if ( ! is_array( $e ) ) {
				continue;
			}
			if ( isset( $e['id'] ) && $e['id'] === $id ) {
				$found = true;
				continue;
			}
			$out[] = $e;
		}
		if ( ! $found ) {
			return false;
		}
		update_option( self::OPTION_ENTRIES, array_values( $out ), false );
		return true;
	}

	/**
	 * Varsayılan iletişim formu şablonu.
	 *
	 * @return array<string,mixed>
	 */
	public static function blank_form() {
		return self::normalize_form(
			array(
				'id'     => self::new_id(),
				'title'  => __( 'İletişim formu', 'hub-entegrasyon' ),
				'fields' => array(
					array( 'id' => 'name', 'type' => 'text', 'label' => __( 'Ad Soyad', 'hub-entegrasyon' ), 'required' => true, 'placeholder' => '' ),
					array( 'id' => 'email', 'type' => 'email', 'label' => __( 'E-posta', 'hub-entegrasyon' ), 'required' => true ),
					array( 'id' => 'phone', 'type' => 'tel', 'label' => __( 'Telefon', 'hub-entegrasyon' ), 'required' => false ),
					array( 'id' => 'message', 'type' => 'textarea', 'label' => __( 'Mesaj', 'hub-entegrasyon' ), 'required' => true ),
				),
				'settings' => array(),
			)
		);
	}
}
