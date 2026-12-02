<?php
/**
 * Plugin bootstrap.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Entegrasyon
 */
class Hub_Entegrasyon {

	/**
	 * Singleton.
	 *
	 * @var self|null
	 */
	protected static $instance = null;

	/**
	 * Instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'admin_notices', array( $this, 'php_cgi_notice' ) );
		add_action( 'rest_api_init', array( 'Hub_REST', 'register' ) );

		Hub_Upgrade::maybe_run();
		Hub_Admin::register();
		if ( class_exists( 'WooCommerce' ) ) {
			Hub_Loader::register();
		} else {
			add_action( 'admin_notices', array( $this, 'missing_wc_notice' ) );
		}
	}

	/**
	 * Textdomain.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'hub-entegrasyon', false, dirname( HUB_BASENAME ) . '/languages' );
	}

	/**
	 * Activation.
	 */
	public static function activate() {
		Hub_Settings::maybe_set_defaults();
		require_once HUB_PATH . 'includes/class-hub-catalog.php';
		Hub_Catalog::install();
		if ( ! wp_next_scheduled( 'hub_entegrasyon_tracking_cron' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'hub_entegrasyon_tracking_cron' );
		}
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		foreach ( array( 'hub_entegrasyon_tracking_cron', 'hub_product_flush', 'hub_trendyol_flush', 'hub_hepsiburada_flush', 'hub_ciceksepeti_flush', 'hub_amazon_flush', 'hub_n11_flush', 'hub_idefix_flush', 'hub_shopier_flush' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * CVE-2024-4577: PHP-CGI argument injection on Windows, fixed in 8.2.20 and 8.3.8.
	 *
	 * @param string $version PHP version.
	 * @param string $os      PHP_OS_FAMILY.
	 * @param string $sapi    PHP_SAPI.
	 * @return bool
	 */
	public static function php_cgi_exposed( $version, $os, $sapi ) {
		if ( 'Windows' !== $os || 0 !== strpos( $sapi, 'cgi' ) ) {
			return false;
		}
		return version_compare( $version, '8.2.20', '<' )
			|| ( version_compare( $version, '8.3.0', '>=' ) && version_compare( $version, '8.3.8', '<' ) );
	}

	/**
	 * Only a PHP update closes the hole, so tell the administrator.
	 */
	public function php_cgi_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! self::php_cgi_exposed( PHP_VERSION, PHP_OS_FAMILY, PHP_SAPI ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>';
		/* translators: %s: PHP version */
		echo esc_html( sprintf( __( 'Sunucunuzdaki PHP %s sürümü, uzaktan komut çalıştırmaya izin veren CVE-2024-4577 açığından etkilenebilir. Barındırma firmanızdan PHP’yi güncellemesini isteyin.', 'hub-entegrasyon' ), PHP_VERSION ) );
		echo '</p></div>';
	}

	/**
	 * WC missing notice.
	 */
	public function missing_wc_notice() {
		echo '<div class="notice notice-error"><p>';
		echo esc_html__( 'Webify Hub, WooCommerce olmadan ödeme ve kargo yöntemlerini kaydedemez. WooCommerce’i etkinleştirin.', 'hub-entegrasyon' );
		echo '</p></div>';
	}

	/**
	 * Serialized catalog for the UI.
	 *
	 * @return array<string,mixed>
	 */
	public static function bootstrap_data() {
		$items = array();
		foreach ( Hub_Registry::all() as $meta ) {
			$items[] = self::serialize_integration( $meta['id'] );
		}

		return array(
			'restUrl'      => esc_url_raw( rest_url( Hub_REST::NS ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'pluginUrl'    => HUB_URL,
			'integrations' => $items,
			'groups'       => Hub_Registry::group_labels(),
			'logs'         => Hub_Logger::latest(),
			'changelog'    => Hub_Changelog::all(),
			'stats'        => self::stats(),
			'woocommerce'  => class_exists( 'WooCommerce' ),
			'soap'         => class_exists( 'SoapClient' ),
			'forms'        => self::forms_panel_data(),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	protected static function forms_panel_data() {
		if ( ! class_exists( 'Hub_Forms' ) ) {
			$path = HUB_PATH . 'includes/class-hub-forms.php';
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
		if ( ! class_exists( 'Hub_Forms' ) ) {
			return array(
				'forms'       => array(),
				'entries'     => array(),
				'count'       => 0,
				'entry_count' => 0,
				'manageUrl'   => admin_url( 'admin.php?page=hub-forms' ),
			);
		}
		return Hub_Forms::panel_payload();
	}

	/**
	 * Serialize one integration.
	 *
	 * @param string $id Integration id.
	 * @return array<string,mixed>|null
	 */
	public static function serialize_integration( $id ) {
		$meta = Hub_Registry::get( $id );
		if ( ! $meta ) {
			return null;
		}

		$settings = Hub_Settings::public_settings( $id );
		$enabled  = Hub_Settings::is_enabled( $id );

		return array_merge(
			$meta,
			array(
				'enabled'     => $enabled,
				'configured'  => Hub_Settings::is_configured( $id ),
				'settings'    => $settings,
				'logoUrl'     => Hub_Assets::logo_url( $id, $meta['logo'] ),
				'guide'       => Hub_Guides::for( $id ),
			)
		);
	}

	/**
	 * Dashboard stats.
	 *
	 * @return array<string,int>
	 */
	public static function stats() {
		$counts = array(
			'payment'  => 0,
			'shipping' => 0,
			'invoice'     => 0,
			'marketplace' => 0,
			'sms'         => 0,
			'special'     => 0,
			'active'   => 0,
			'ready'    => 0,
		);
		foreach ( Hub_Registry::all() as $meta ) {
			++$counts[ $meta['type'] ];
			if ( 'ready' === $meta['status'] ) {
				++$counts['ready'];
			}
			if ( Hub_Settings::is_enabled( $meta['id'] ) ) {
				++$counts['active'];
			}
		}
		return $counts;
	}
}
