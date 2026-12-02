<?php
/**
 * Uninstall cleanup.
 *
 * @package Hub_Entegrasyon
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

foreach ( array( 'hub_entegrasyon_settings', 'hub_entegrasyon_logs', 'hub_entegrasyon_version', 'hub_license_runtime', 'hub_shopier_hook_tokens', 'hub_shopier_lex', 'hub_product_jobs', 'hub_discount_rules', 'hub_price_adjust_log', 'hub_az_next', 'hub_catalog_db', 'hub_ty_stock_queue', 'hub_hb_stock_queue', 'hub_cs_stock_queue', 'hub_az_stock_queue', 'hub_n11_stock_queue', 'hub_idf_stock_queue', 'hub_shopier_stock_queue' ) as $option ) {
	delete_option( $option );
}

foreach ( array( 'hub_entegrasyon_tracking_cron', 'hub_license_renew_cron', 'hub_product_flush', 'hub_trendyol_flush', 'hub_hepsiburada_flush', 'hub_ciceksepeti_flush', 'hub_amazon_flush', 'hub_n11_flush', 'hub_idefix_flush', 'hub_shopier_flush' ) as $hook ) {
	wp_clear_scheduled_hook( $hook );
}

// phpcs:disable WordPress.DB
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hub_catalog_node" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}hub_catalog_map" );
// phpcs:enable WordPress.DB
