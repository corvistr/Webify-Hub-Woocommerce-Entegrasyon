<?php
/**
 * REST endpoints for the admin panel.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_REST
 */
class Hub_REST {

	const NS = 'hub/v1';

	/**
	 * Register routes.
	 */
	public static function register() {
		register_rest_route(
			self::NS,
			'/bootstrap',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'bootstrap' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/integrations/(?P<id>[a-z0-9_-]+)/toggle',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'toggle' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'enabled' => array(
						'required'          => false,
						'type'              => 'boolean',
						'sanitize_callback' => static function ( $value ) {
							return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
						},
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/integrations/(?P<id>[a-z0-9_-]+)/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'save' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::NS,
			'/integrations/(?P<id>[a-z0-9_-]+)/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/shopier/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'shopier_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/telegram/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'telegram_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NS,
			'/marketing/mail',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'marketing_mail' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/marketing/sms',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'marketing_preview' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'marketing_send' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/gib',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'gib_queue' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/gib/sms',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'gib_sms' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/gib/sign',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'gib_sign' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/marketplace-orders',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'marketplace_orders' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/catalog',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'catalog_state' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/catalog/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'catalog_search' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/catalog/pull',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'catalog_pull' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/catalog/map',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'catalog_map' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/marketplace-orders/(?P<id>\d+)/invoice',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'marketplace_invoice' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/forms',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'forms_panel' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NS,
			'/forms/entries/(?P<id>[a-zA-Z0-9_-]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'forms_delete_entry' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
	}

	/**
	 * Capability check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Panel payload.
	 *
	 * @return WP_REST_Response
	 */
	public static function bootstrap() {
		return rest_ensure_response( Hub_Entegrasyon::bootstrap_data() );
	}

	/**
	 * Toggle integration.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function toggle( $request ) {
		$id  = sanitize_key( $request['id'] );
		$meta = Hub_Registry::get( $id );
		if ( ! $meta ) {
			return new WP_Error( 'hub_not_found', __( 'Entegrasyon bulunamadı.', 'hub-entegrasyon' ), array( 'status' => 404 ) );
		}
		if ( 'coming_soon' === $meta['status'] ) {
			return new WP_Error( 'hub_soon', __( 'Bu entegrasyon henüz aktif değil.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$raw = array_key_exists( 'enabled', $params ) ? $params['enabled'] : $request->get_param( 'enabled' );
		$enabled = in_array( $raw, array( true, 1, '1', 'true', 'yes', 'on' ), true );

		Hub_Settings::set_enabled( $id, $enabled );
		Hub_Logger::add( $id, 'info', $enabled ? __( 'Entegrasyon açıldı.', 'hub-entegrasyon' ) : __( 'Entegrasyon kapatıldı.', 'hub-entegrasyon' ) );

		return rest_ensure_response(
			array(
				'success' => true,
				'item'    => Hub_Entegrasyon::serialize_integration( $id ),
				'stats'   => Hub_Entegrasyon::stats(),
			)
		);
	}

	/**
	 * Save settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save( $request ) {
		$id   = sanitize_key( $request['id'] );
		$meta = Hub_Registry::get( $id );
		if ( ! $meta ) {
			return new WP_Error( 'hub_not_found', __( 'Entegrasyon bulunamadı.', 'hub-entegrasyon' ), array( 'status' => 404 ) );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		Hub_Settings::update( $id, $params );
		Hub_Logger::add( $id, 'success', __( 'Ayarlar kaydedildi.', 'hub-entegrasyon' ) );

		return rest_ensure_response(
			array(
				'success' => true,
				'item'    => Hub_Entegrasyon::serialize_integration( $id ),
				'message' => __( 'Ayarlar kaydedildi.', 'hub-entegrasyon' ),
			)
		);
	}

	/**
	 * Connection test.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function test( $request ) {
		$id     = sanitize_key( $request['id'] );
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}
		$overrides = array();
		if ( 'smtp' === $id && ! empty( $params['test_email'] ) ) {
			$overrides['test_email'] = sanitize_email( (string) $params['test_email'] );
		}
		$result = Hub_Loader::test_connection( $id, $overrides );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( $id, 'error', $result->get_error_message() );
			return $result;
		}

		Hub_Logger::add( $id, 'success', __( 'Bağlantı testi başarılı.', 'hub-entegrasyon' ) );
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => isset( $result['message'] ) ? $result['message'] : __( 'Bağlantı başarılı.', 'hub-entegrasyon' ),
			)
		);
	}

	/**
	 * Marketplace order desk.
	 *
	 * @return WP_REST_Response
	 */
	public static function shopier_webhook( $request ) {
		require_once HUB_PATH . 'includes/marketplace/class-hub-shopier-sync.php';
		return Hub_Shopier_Sync::webhook( $request );
	}

	/**
	 * Telegram bot webhook.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function telegram_webhook( $request ) {
		require_once HUB_PATH . 'includes/api/class-hub-api-telegram.php';
		return Hub_API_Telegram::webhook( $request );
	}

	/**
	 * How many customer phones a bulk SMS would reach.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function marketing_preview( $request ) {
		$days       = absint( $request->get_param( 'days' ) );
		$email_days = $request->get_param( 'email_days' );
		$email_days = null === $email_days ? $days : absint( $email_days );
		require_once HUB_PATH . 'includes/api/class-hub-api-mailjet.php';
		$mailers = array();
		if ( Hub_Settings::is_enabled( 'mailjet' ) ) {
			$mailers[] = array(
				'id'   => 'mailjet',
				'name' => 'Mailjet',
			);
		}
		if ( Hub_Settings::is_enabled( 'sendgrid' ) ) {
			$mailers[] = array(
				'id'   => 'sendgrid',
				'name' => 'SendGrid',
			);
		}
		if ( Hub_Settings::is_enabled( 'mailgun' ) ) {
			$mailers[] = array(
				'id'   => 'mailgun',
				'name' => 'Mailgun',
			);
		}
		if ( Hub_Settings::is_enabled( 'brevo' ) ) {
			$mailers[] = array(
				'id'   => 'brevo',
				'name' => 'Brevo',
			);
		}
		if ( Hub_Settings::is_enabled( 'amazonses' ) ) {
			$mailers[] = array(
				'id'   => 'amazonses',
				'name' => 'Amazon SES',
			);
		}
		return rest_ensure_response(
			array(
				'providers' => Hub_SMS::providers(),
				'count'     => count( Hub_SMS::audience( $days ) ),
				'emails'    => count( Hub_API_Mailjet::addresses( $email_days ) ),
				'mailers'   => $mailers,
				'mailjet'   => Hub_Settings::is_enabled( 'mailjet' ) ? 'yes' : 'no',
				'sendgrid'  => Hub_Settings::is_enabled( 'sendgrid' ) ? 'yes' : 'no',
			)
		);
	}

	/**
	 * Send one marketing text to customer phones.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function marketing_send( $request ) {
		$result = Hub_SMS::blast(
			sanitize_key( (string) $request->get_param( 'provider' ) ),
			(string) $request->get_param( 'message' ),
			absint( $request->get_param( 'days' ) ),
			'ticari' === $request->get_param( 'kind' )
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * Send one marketing mail, optionally with a new WooCommerce coupon.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function marketing_mail( $request ) {
		$provider = sanitize_key( (string) $request->get_param( 'provider' ) );
		$subject  = (string) $request->get_param( 'subject' );
		$message  = (string) $request->get_param( 'message' );
		$days     = absint( $request->get_param( 'days' ) );
		$coupon   = sanitize_key( (string) $request->get_param( 'coupon_type' ) );
		$amount   = (float) $request->get_param( 'amount' );
		$expire   = absint( $request->get_param( 'expire_days' ) );
		if ( 'sendgrid' === $provider ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-sendgrid.php';
			$result = Hub_API_Sendgrid::campaign( $subject, $message, $days, $coupon, $amount, $expire );
		} elseif ( 'mailgun' === $provider ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-mailgun.php';
			$result = Hub_API_Mailgun::campaign( $subject, $message, $days, $coupon, $amount, $expire );
		} elseif ( 'brevo' === $provider ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-brevo.php';
			$result = Hub_API_Brevo::campaign( $subject, $message, $days, $coupon, $amount, $expire );
		} elseif ( 'amazonses' === $provider ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-ses.php';
			$result = Hub_API_Ses::campaign( $subject, $message, $days, $coupon, $amount, $expire );
		} else {
			require_once HUB_PATH . 'includes/api/class-hub-api-mailjet.php';
			$result = Hub_API_Mailjet::campaign( $subject, $message, $days, $coupon, $amount, $expire );
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * Unsigned GİB drafts.
	 *
	 * @return WP_REST_Response
	 */
	public static function gib_queue() {
		return rest_ensure_response(
			array(
				'items' => Hub_Loader::gib_pending_rows(),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function gib_sms( $request ) {
		$result = Hub_Loader::gib_send_sms( absint( $request->get_param( 'order' ) ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function gib_sign( $request ) {
		$result = Hub_Loader::gib_sign_code( absint( $request->get_param( 'order' ) ), sanitize_text_field( (string) $request->get_param( 'code' ) ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * Marketplace order desk.
	 *
	 * @return WP_REST_Response
	 */
	public static function catalog_state() {
		require_once HUB_PATH . 'includes/class-hub-catalog.php';
		return rest_ensure_response( Hub_Catalog::state() );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function catalog_search( $request ) {
		require_once HUB_PATH . 'includes/class-hub-catalog.php';
		return rest_ensure_response(
			array(
				'items' => Hub_Catalog::search( (string) $request->get_param( 'channel' ), (string) $request->get_param( 'q' ) ),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function catalog_pull( $request ) {
		require_once HUB_PATH . 'includes/class-hub-catalog.php';
		$result = Hub_Catalog::pull( (string) $request->get_param( 'channel' ), (int) $request->get_param( 'page' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function catalog_map( $request ) {
		require_once HUB_PATH . 'includes/class-hub-catalog.php';
		$result = Hub_Catalog::save_map( (int) $request->get_param( 'term' ), (string) $request->get_param( 'channel' ), (string) $request->get_param( 'remote' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( $result );
	}

	/**
	 * Marketplace order desk.
	 *
	 * @return WP_REST_Response
	 */
	public static function marketplace_orders() {
		require_once HUB_PATH . 'includes/class-hub-marketplace-desk.php';
		return rest_ensure_response( Hub_Marketplace_Desk::list_orders() );
	}

	/**
	 * Invoice one order from the desk.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function marketplace_invoice( $request ) {
		require_once HUB_PATH . 'includes/class-hub-marketplace-desk.php';
		$result = Hub_Marketplace_Desk::invoice( absint( $request['id'] ), (string) $request->get_param( 'provider' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$message = __( 'Fatura oluşturuldu.', 'hub-entegrasyon' );
		if ( is_array( $result ) && ! empty( $result['message'] ) ) {
			$message = $result['message'];
		}
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => $message,
			)
		);
	}

	/**
	 * Forms + entries for panel.
	 *
	 * @return WP_REST_Response
	 */
	public static function forms_panel() {
		require_once HUB_PATH . 'includes/class-hub-forms.php';
		return rest_ensure_response( Hub_Forms::panel_payload() );
	}

	/**
	 * Delete one form entry.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function forms_delete_entry( $request ) {
		require_once HUB_PATH . 'includes/class-hub-forms.php';
		$id = sanitize_key( (string) $request['id'] );
		if ( '' === $id || ! Hub_Forms::delete_entry( $id ) ) {
			return new WP_Error( 'hub_forms', __( 'Kayıt bulunamadı.', 'hub-entegrasyon' ), array( 'status' => 404 ) );
		}
		Hub_Logger::add( 'forms', 'info', __( 'Form gönderimi silindi.', 'hub-entegrasyon' ) );
		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Gönderim silindi.', 'hub-entegrasyon' ),
			)
		);
	}
}
