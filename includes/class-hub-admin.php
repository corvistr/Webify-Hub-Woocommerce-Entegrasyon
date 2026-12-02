<?php
/**
 * Admin panel.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Admin
 */
class Hub_Admin {

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'admin_init', array( 'Hub_Assets', 'ingest' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Top-level menu.
	 */
	public static function menu() {
		$cap = class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_menu_page(
			__( 'Entegrasyon Merkezi', 'hub-entegrasyon' ),
			__( 'Entegrasyonlar', 'hub-entegrasyon' ),
			$cap,
			'hub-entegrasyon',
			array( __CLASS__, 'render' ),
			self::menu_icon(),
			56
		);
		add_submenu_page(
			'hub-entegrasyon',
			__( 'Pazarlama', 'hub-entegrasyon' ),
			__( 'Pazarlama', 'hub-entegrasyon' ),
			$cap,
			'hub-entegrasyon-marketing',
			array( __CLASS__, 'render' )
		);
		add_submenu_page(
			'hub-entegrasyon',
			__( 'Katalog', 'hub-entegrasyon' ),
			__( 'Katalog', 'hub-entegrasyon' ),
			$cap,
			'hub-entegrasyon-catalog',
			array( __CLASS__, 'render' )
		);
		add_submenu_page(
			'hub-entegrasyon',
			__( 'Siparişler', 'hub-entegrasyon' ),
			__( 'Siparişler', 'hub-entegrasyon' ),
			$cap,
			'hub-entegrasyon-orders',
			array( __CLASS__, 'render' )
		);
		add_submenu_page(
			'hub-entegrasyon',
			__( 'GİB', 'hub-entegrasyon' ),
			__( 'GİB', 'hub-entegrasyon' ),
			$cap,
			'hub-entegrasyon-gib',
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Body class on our screen.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, 'hub-entegrasyon' ) ) {
			$classes .= ' hub-entegrasyon-screen';
		}
		return $classes;
	}

	/**
	 * Webify W mark for the WordPress menu.
	 *
	 * @return string Data URI.
	 */
	protected static function menu_icon() {
		// WordPress recolours the fill to match the admin colour scheme.
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 182 182"><path fill="#a7aaad" d="M2 29H40L85 118 67 153ZM74 76 92 40.5 115 80.5 142 29H150L141 49.5 143.5 50.5 153.5 29H159L139.8 70.5 142.8 71.5 163.8 29H168L151.8 63.5 154.8 64.5 172 29H180.5L115 152.5Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Assets.
	 *
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'hub-entegrasyon' ) ) {
			return;
		}

		wp_enqueue_style(
			'hub-entegrasyon-admin',
			HUB_URL . 'admin/css/admin.css',
			array(),
			HUB_VERSION
		);

		wp_enqueue_script(
			'hub-entegrasyon-admin',
			HUB_URL . 'admin/js/admin.js',
			array(),
			HUB_VERSION,
			true
		);

		wp_localize_script(
			'hub-entegrasyon-admin',
			'hubEntegrasyon',
			Hub_Entegrasyon::bootstrap_data()
		);
	}

	/**
	 * Render shell. App mounts from JS.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Yetkiniz yok.', 'hub-entegrasyon' ) );
		}

		self::assets( 'toplevel_page_hub-entegrasyon' );
		$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$views    = array(
			'hub-entegrasyon-marketing' => 'marketing',
			'hub-entegrasyon-catalog'   => 'catalog',
			'hub-entegrasyon-orders'    => 'orders',
			'hub-entegrasyon-gib'       => 'gib',
			'hub-entegrasyon-forms'     => 'forms',
		);
		$hub_view = isset( $views[ $page ] ) ? $views[ $page ] : 'overview';
		if ( 'hub-entegrasyon' === $page && isset( $_GET['view'] ) ) {
			$asked = sanitize_key( wp_unslash( $_GET['view'] ) );
			$cards = array( 'overview', 'payment', 'shipping', 'invoice', 'marketplace', 'sms', 'special', 'forms', 'logs', 'changelog' );
			if ( in_array( $asked, $cards, true ) ) {
				$hub_view = $asked;
			}
		}
		include HUB_PATH . 'admin/views/app.php';
	}
}
