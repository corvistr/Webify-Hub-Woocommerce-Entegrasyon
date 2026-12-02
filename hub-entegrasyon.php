<?php
/**
 * Plugin Name:       Webify Hub
 * Plugin URI:        https://webify.com.tr/urunlerimiz/hub-entegrasyon
 * Description:       WooCommerce için merkezi ödeme, kargo ve fatura entegrasyon paneli. Tüm bağlantılar tek ekrandan açılır, kapanır ve yapılandırılır.
 * Version:           2.0.0
 * Author:            webify.com.tr
 * Author URI:        https://webify.com.tr/urunlerimiz/hub-entegrasyon
 * Text Domain:       hub-entegrasyon
 * Domain Path:       /languages
 * Requires at least: 5.8
 * Requires PHP:      8.2
 * WC requires at least: 6.0
 * WC tested up to:   9.3
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

define( 'HUB_VERSION', '2.0.0' );
define( 'HUB_FILE', __FILE__ );
define( 'HUB_PATH', plugin_dir_path( __FILE__ ) );
define( 'HUB_URL', plugin_dir_url( __FILE__ ) );
define( 'HUB_BASENAME', plugin_basename( __FILE__ ) );
define( 'HUB_MIN_PHP', '8.2' );

// WordPress only checks this on activation, not when files are copied over an active plugin.
if ( version_compare( PHP_VERSION, HUB_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
					__( 'Webify Hub için en az PHP %1$s gerekir. Sunucunuzda PHP %2$s var, eklenti çalıştırılmadı.', 'hub-entegrasyon' ),
					HUB_MIN_PHP,
					PHP_VERSION
				)
			) . '</p></div>';
		}
	);
	return;
}

require_once HUB_PATH . 'includes/class-hub-settings.php';
require_once HUB_PATH . 'includes/class-hub-registry.php';
require_once HUB_PATH . 'includes/class-hub-guides.php';
require_once HUB_PATH . 'includes/class-hub-marketplace-desk.php';
require_once HUB_PATH . 'includes/class-hub-assets.php';
require_once HUB_PATH . 'includes/class-hub-changelog.php';
require_once HUB_PATH . 'includes/class-hub-logger.php';
require_once HUB_PATH . 'includes/class-hub-sms.php';
require_once HUB_PATH . 'includes/class-hub-rest.php';
require_once HUB_PATH . 'includes/class-hub-admin.php';
require_once HUB_PATH . 'includes/class-hub-loader.php';
require_once HUB_PATH . 'includes/class-hub-upgrade.php';
require_once HUB_PATH . 'includes/class-hub.php';

register_activation_hook( __FILE__, array( 'Hub_Entegrasyon', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Hub_Entegrasyon', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', HUB_FILE, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'Hub_Entegrasyon', 'instance' ) );
