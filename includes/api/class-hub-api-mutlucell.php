<?php
/**
 * Mutlucell XML SMS gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Mutlucell
 */
class Hub_API_Mutlucell {

	const SEND   = 'https://smsgw.mutlucell.com/smsgw-ws/sndblkex';
	const CREDIT = 'https://smsgw.mutlucell.com/smsgw-ws/gtcrdtex';

	/**
	 * Read the credit balance. No SMS is sent.
	 *
	 * @param array<string,mixed> $settings Card settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<smsorig ka="' . self::attr( self::user( $settings ) ) . '" pwd="' . self::attr( self::pass( $settings ) ) . '"/>';
		$body = self::post( self::CREDIT, $settings, $xml );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		return true;
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @param string              $phone Phone.
	 * @param string              $text Message.
	 * @return string|WP_Error Package id.
	 */
	public static function send( $settings, $phone, $text ) {
		return self::send_many( $settings, array( $phone ), $text );
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @param array<int,string>   $phones Phones.
	 * @param string              $text Message.
	 * @return string|WP_Error
	 */
	public static function send_many( $settings, $phones, $text ) {
		$text = trim( (string) $text );
		$org  = isset( $settings['originator'] ) ? trim( (string) $settings['originator'] ) : '';
		if ( '' === $text || '' === $org ) {
			return new WP_Error( 'hub_mutlucell', __( 'Başlık veya SMS metni eksik.', 'hub-entegrasyon' ) );
		}
		$nums = array();
		foreach ( $phones as $phone ) {
			$no = self::gsm( $phone );
			if ( '' !== $no ) {
				$nums[ $no ] = $no;
			}
		}
		if ( ! $nums ) {
			return new WP_Error( 'hub_mutlucell', __( 'Geçerli numara yok.', 'hub-entegrasyon' ) );
		}
		$charset = self::turkish( $text ) ? 'turkish' : 'default';
		$first   = '';
		foreach ( array_chunk( array_values( $nums ), 200 ) as $chunk ) {
			$xml  = '<?xml version="1.0" encoding="UTF-8"?>';
			$xml .= '<smspack ka="' . self::attr( self::user( $settings ) ) . '" pwd="' . self::attr( self::pass( $settings ) ) . '" org="' . self::attr( $org ) . '" charset="' . $charset . '">';
			$xml .= '<mesaj><metin>' . self::text( $text ) . '</metin><nums>' . implode( ',', $chunk ) . '</nums></mesaj>';
			$xml .= '</smspack>';
			$body = self::post( self::SEND, $settings, $xml );
			if ( is_wp_error( $body ) ) {
				return $body;
			}
			if ( '' === $first ) {
				$first = self::package_id( $body );
			}
		}
		return '' !== $first ? $first : 'ok';
	}

	/**
	 * @param string              $url URL.
	 * @param array<string,mixed> $settings Settings.
	 * @param string              $xml XML.
	 * @return string|WP_Error
	 */
	protected static function post( $url, $settings, $xml ) {
		if ( '' === self::user( $settings ) || '' === self::pass( $settings ) ) {
			return new WP_Error( 'hub_mutlucell', __( 'Mutlucell kullanıcı bilgisi eksik.', 'hub-entegrasyon' ) );
		}
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type' => 'text/xml; charset=UTF-8',
				),
				'body'    => $xml,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = trim( (string) wp_remote_retrieve_body( $response ) );
		$code = self::error_code( $body );
		if ( '' !== $code ) {
			return new WP_Error( 'hub_mutlucell', self::error_text( $code ) );
		}
		if ( '' === $body ) {
			return new WP_Error( 'hub_mutlucell', __( 'Mutlucell boş yanıt verdi.', 'hub-entegrasyon' ) );
		}
		return $body;
	}

	/**
	 * @param string $body Response.
	 * @return string
	 */
	protected static function package_id( $body ) {
		if ( '$' === substr( $body, 0, 1 ) ) {
			$part = substr( $body, 1 );
			$hash = strpos( $part, '#' );
			if ( false !== $hash ) {
				$part = substr( $part, 0, $hash );
			}
			return $part;
		}
		return $body;
	}

	/**
	 * @param string $body Response.
	 * @return string
	 */
	protected static function error_code( $body ) {
		$code = trim( $body );
		if ( in_array( $code, array( '20', '21', '22', '23', '24', '25', '30' ), true ) ) {
			return $code;
		}
		return '';
	}

	/**
	 * @param string $code Code.
	 * @return string
	 */
	protected static function error_text( $code ) {
		$map = array(
			'20' => __( 'XML eksik veya hatalı.', 'hub-entegrasyon' ),
			'21' => __( 'Bu başlık hesabınıza ait değil.', 'hub-entegrasyon' ),
			'22' => __( 'Kontör yetersiz.', 'hub-entegrasyon' ),
			'23' => __( 'Kullanıcı adı veya parola hatalı.', 'hub-entegrasyon' ),
			'24' => __( 'Mutlucell şu an işlemi tamamlayamadı.', 'hub-entegrasyon' ),
			'25' => __( 'SMS iletilemedi.', 'hub-entegrasyon' ),
			'30' => __( 'Hesap API kullanımına kapalı.', 'hub-entegrasyon' ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : sprintf( __( 'Mutlucell %s döndü.', 'hub-entegrasyon' ), $code );
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return string
	 */
	protected static function user( $settings ) {
		return isset( $settings['username'] ) ? trim( (string) $settings['username'] ) : '';
	}

	/**
	 * @param array<string,mixed> $settings Settings.
	 * @return string
	 */
	protected static function pass( $settings ) {
		return isset( $settings['password'] ) ? trim( (string) $settings['password'] ) : '';
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	protected static function attr( $value ) {
		return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	protected static function text( $value ) {
		return htmlspecialchars( $value, ENT_XML1, 'UTF-8' );
	}

	/**
	 * @param string $text Message.
	 * @return bool
	 */
	protected static function turkish( $text ) {
		return 1 === preg_match( '/[şŞğĞıİöÖüÜçÇ]/u', $text );
	}

	/**
	 * @param string $raw Phone.
	 * @return string 90xxxxxxxxxx or empty.
	 */
	protected static function gsm( $raw ) {
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		if ( ! is_string( $digits ) ) {
			return '';
		}
		if ( 10 === strlen( $digits ) && '5' === $digits[0] ) {
			return '90' . $digits;
		}
		if ( 11 === strlen( $digits ) && '05' === substr( $digits, 0, 2 ) ) {
			return '90' . substr( $digits, 1 );
		}
		if ( 12 === strlen( $digits ) && 0 === strpos( $digits, '90' ) ) {
			return $digits;
		}
		return '';
	}
}
