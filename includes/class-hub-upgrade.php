<?php
/**
 * One-time clean-up when the plugin version changes.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Upgrade
 */
class Hub_Upgrade {

	const OPTION = 'hub_entegrasyon_version';

	/**
	 * Card data written to order meta by older VakıfBank versions.
	 */
	const CARD_META = array( '_hub_vb_pan', '_hub_vb_cvv', '_hub_vb_expiry' );

	/**
	 * Run when the stored version is behind the code.
	 */
	public static function maybe_run() {
		$stored = (string) get_option( self::OPTION, '' );
		if ( HUB_VERSION === $stored ) {
			return;
		}
		if ( '' === $stored || version_compare( $stored, '1.1.0', '<' ) ) {
			self::to_1_1_0();
		}
		update_option( self::OPTION, HUB_VERSION, true );
	}

	/**
	 * 1.1.0: licence leftovers, shared test credentials, stored card data.
	 */
	protected static function to_1_1_0() {
		self::drop_licence();
		self::drop_shared_akbank();
		self::drop_card_meta();
		require_once HUB_PATH . 'includes/invoice/class-hub-invoice-row.php';
		Hub_Invoice_Row::protect_old();
		if ( ! wp_next_scheduled( 'hub_entegrasyon_tracking_cron' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'hub_entegrasyon_tracking_cron' );
		}
	}

	/**
	 * Remove everything the old licence client stored.
	 */
	public static function drop_licence() {
		delete_option( 'hub_license_runtime' );
		delete_transient( 'hub_license_do_activation_redirect' );
		wp_clear_scheduled_hook( 'hub_license_renew_cron' );
	}

	/**
	 * Older versions wrote a shared Akbank test account on every site.
	 * Clear it unless the shop is actively using it.
	 */
	protected static function drop_shared_akbank() {
		delete_option( 'hub_akbank_creds_886096' );
		$all = Hub_Settings::all();
		$row = isset( $all['akbank'] ) && is_array( $all['akbank'] ) ? $all['akbank'] : array();
		if ( ! isset( $row['merchant_no'] ) || '886096' !== (string) $row['merchant_no'] ) {
			return;
		}
		if ( isset( $row['enabled'] ) && 'yes' === $row['enabled'] ) {
			return;
		}
		foreach ( array( 'merchant_no', 'merchant_safe_id', 'terminal_safe_id', 'secret_key', 'portal_user', 'portal_password', 'portal_otp' ) as $key ) {
			$row[ $key ] = '';
		}
		$all['akbank'] = $row;
		update_option( Hub_Settings::OPTION_KEY, $all, false );
	}

	/**
	 * Delete card numbers / CVVs left in order meta.
	 */
	public static function drop_card_meta() {
		global $wpdb;
		$tables = array( $wpdb->postmeta );
		$hpos   = $wpdb->prefix . 'wc_orders_meta';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		if ( $hpos === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos ) ) ) ) {
			$tables[] = $hpos;
		}
		foreach ( $tables as $table ) {
			foreach ( self::CARD_META as $key ) {
				$wpdb->delete( $table, array( 'meta_key' => $key ), array( '%s' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			}
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}
}
