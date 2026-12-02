<?php
/**
 * Simple activity log.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Logger
 */
class Hub_Logger {

	const OPTION_KEY = 'hub_entegrasyon_logs';
	const MAX_ITEMS  = 80;

	/**
	 * Add a log line.
	 *
	 * @param string $integration Integration id.
	 * @param string $level info|success|warning|error.
	 * @param string $message Message.
	 */
	public static function add( $integration, $level, $message ) {
		$logs   = self::all();
		$logs[] = array(
			'id'           => uniqid( 'log_', true ),
			'integration'  => sanitize_key( $integration ),
			'level'        => sanitize_key( $level ),
			'message'      => sanitize_text_field( $message ),
			'created_at'   => current_time( 'mysql' ),
		);
		if ( count( $logs ) > self::MAX_ITEMS ) {
			$logs = array_slice( $logs, -1 * self::MAX_ITEMS );
		}
		update_option( self::OPTION_KEY, $logs, false );
	}

	/**
	 * All logs, newest first.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function all() {
		$logs = get_option( self::OPTION_KEY, array() );
		return is_array( $logs ) ? $logs : array();
	}

	/**
	 * Newest first payload.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function latest() {
		return array_reverse( self::all() );
	}
}
