<?php
/**
 * wp_mail() header reading shared by the mail services.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Mail_Kit
 */
class Hub_Mail_Kit {

	/**
	 * Content type from the mail headers. WooCommerce sends HTML this way.
	 *
	 * @param string|array $headers Headers.
	 * @return string
	 */
	public static function content_type( $headers ) {
		foreach ( self::lines( $headers ) as $line ) {
			if ( 0 === stripos( $line, 'content-type:' ) ) {
				return trim( explode( ';', substr( $line, 13 ) )[0] );
			}
		}
		return 'text/plain';
	}

	/**
	 * Cc and Bcc addresses. Each one gets its own copy, so Bcc stays hidden.
	 *
	 * @param string|array $headers Headers.
	 * @return string[]
	 */
	public static function copies( $headers ) {
		$out = array();
		foreach ( self::lines( $headers ) as $line ) {
			if ( ! preg_match( '/^b?cc:(.*)$/i', $line, $m ) ) {
				continue;
			}
			foreach ( explode( ',', $m[1] ) as $one ) {
				$one  = trim( $one );
				$mail = preg_match( '/<([^>]+)>/', $one, $in ) ? trim( $in[1] ) : $one;
				if ( is_email( $mail ) ) {
					$out[ strtolower( $mail ) ] = $mail;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * @param string|array $headers Headers.
	 * @return string[]
	 */
	protected static function lines( $headers ) {
		$rows = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", (string) $headers ) );
		$out  = array();
		foreach ( $rows as $key => $row ) {
			$row = trim( (string) $row );
			if ( '' !== $row ) {
				$out[] = is_string( $key ) ? $key . ': ' . $row : $row;
			}
		}
		return $out;
	}
}
