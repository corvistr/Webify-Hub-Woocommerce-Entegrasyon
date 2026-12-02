<?php
/**
 * Integration settings store.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Settings
 */
class Hub_Settings {

	const OPTION_KEY = 'hub_entegrasyon_settings';

	/**
	 * Get all settings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function all() {
		$stored = get_option( self::OPTION_KEY, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Get one integration settings merged with defaults.
	 *
	 * @param string $id Integration id.
	 * @return array<string,mixed>
	 */
	public static function get( $id ) {
		$all      = self::all();
		$current  = isset( $all[ $id ] ) && is_array( $all[ $id ] ) ? $all[ $id ] : array();
		$defaults = Hub_Registry::defaults( $id );
		return wp_parse_args( $current, $defaults );
	}

	/**
	 * Whether an integration is enabled.
	 *
	 * @param string $id Integration id.
	 * @return bool
	 */
	public static function is_enabled( $id ) {
		$settings = self::get( $id );
		return ! empty( $settings['enabled'] ) && 'yes' === $settings['enabled'];
	}

	/**
	 * Update one integration.
	 *
	 * @param string               $id Integration id.
	 * @param array<string,mixed> $data Settings.
	 * @return array<string,mixed>
	 */
	public static function update( $id, $data ) {
		$all            = self::all();
		$clean          = self::sanitize( $id, $data );
		$all[ $id ]     = $clean;
		update_option( self::OPTION_KEY, $all, false );
		return $clean;
	}

	/**
	 * Toggle enabled flag.
	 *
	 * @param string $id Integration id.
	 * @param bool   $enabled Enabled.
	 * @return array<string,mixed>
	 */
	public static function set_enabled( $id, $enabled ) {
		$settings            = self::get( $id );
		$settings['enabled'] = $enabled ? 'yes' : 'no';
		return self::update( $id, $settings );
	}

	/**
	 * Seed empty option.
	 */
	public static function maybe_set_defaults() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			update_option( self::OPTION_KEY, array(), false );
		}
	}

	/**
	 * Sanitize posted settings for one integration.
	 *
	 * @param string               $id Integration id.
	 * @param array<string,mixed> $data Raw data.
	 * @return array<string,mixed>
	 */
	public static function sanitize( $id, $data ) {
		$meta     = Hub_Registry::get( $id );
		$defaults = Hub_Registry::defaults( $id );
		$current  = isset( self::all()[ $id ] ) ? self::all()[ $id ] : array();
		$clean    = array();

		if ( ! $meta ) {
			return $defaults;
		}

		foreach ( $defaults as $key => $default ) {
			$field = null;
			foreach ( $meta['fields'] as $candidate ) {
				if ( $candidate['key'] === $key ) {
					$field = $candidate;
					break;
				}
			}

			if ( 'enabled' === $key ) {
				$clean[ $key ] = ( isset( $data['enabled'] ) && in_array( $data['enabled'], array( 'yes', true, 1, '1', 'true' ), true ) ) ? 'yes' : 'no';
				continue;
			}

			if ( ! $field ) {
				$clean[ $key ] = isset( $current[ $key ] ) ? $current[ $key ] : $default;
				continue;
			}

			if ( 'toggle' === $field['type'] ) {
				$clean[ $key ] = ( isset( $data[ $key ] ) && in_array( $data[ $key ], array( 'yes', true, 1, '1', 'true' ), true ) ) ? 'yes' : 'no';
				continue;
			}

			if ( ! array_key_exists( $key, $data ) ) {
				$clean[ $key ] = isset( $current[ $key ] ) ? $current[ $key ] : $default;
				continue;
			}

			$value = $data[ $key ];

			if ( ! empty( $field['secret'] ) && ( '' === $value || null === $value ) ) {
				$clean[ $key ] = isset( $current[ $key ] ) ? $current[ $key ] : $default;
				continue;
			}

			if ( 'password' === $field['type'] || ! empty( $field['secret'] ) ) {
				$clean[ $key ] = self::clean_secret( $value );
				continue;
			}

			if ( 'analytics' === $id && in_array( $key, array( 'custom_head', 'custom_footer' ), true ) ) {
				// Script code: only for users WordPress trusts with raw HTML.
				$clean[ $key ] = current_user_can( 'unfiltered_html' ) && is_scalar( $value ) ? trim( (string) $value ) : ( isset( $current[ $key ] ) ? $current[ $key ] : $default );
				continue;
			}
			if ( 'analytics' === $id && in_array( $key, array( 'gsc_code', 'yandex_code' ), true ) && is_scalar( $value ) && preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', (string) $value, $m ) ) {
				$value = $m[1]; // The whole meta tag was pasted.
			}

			switch ( $field['type'] ) {
				case 'textarea':
					$clean[ $key ] = sanitize_textarea_field( (string) $value );
					break;
				case 'url':
					$clean[ $key ] = esc_url_raw( (string) $value );
					break;
				case 'number':
					$clean[ $key ] = (string) intval( $value );
					break;
				default:
					$clean[ $key ] = sanitize_text_field( (string) $value );
					break;
			}
		}

		return wp_parse_args( $clean, $defaults );
	}

	/**
	 * Keys and passwords are stored exactly as the bank issued them:
	 * sanitize_text_field() would eat "<", "%41" or double spaces.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	protected static function clean_secret( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = wp_check_invalid_utf8( (string) $value );
		return trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value ) );
	}

	/**
	 * Public settings payload (secrets masked).
	 *
	 * @param string $id Integration id.
	 * @return array<string,mixed>
	 */
	public static function public_settings( $id ) {
		$meta     = Hub_Registry::get( $id );
		$settings = self::get( $id );
		if ( ! $meta ) {
			return $settings;
		}

		foreach ( $meta['fields'] as $field ) {
			$key = $field['key'];
			if ( ! empty( $field['secret'] ) && ! empty( $settings[ $key ] ) ) {
				$settings[ $key . '_set' ] = true;
				$settings[ $key ]          = '';
			}
		}

		return $settings;
	}

	/**
	 * Whether required credentials exist.
	 *
	 * @param string $id Integration id.
	 * @return bool
	 */
	public static function is_configured( $id ) {
		$meta     = Hub_Registry::get( $id );
		$settings = self::get( $id );
		if ( ! $meta ) {
			return false;
		}

		foreach ( $meta['fields'] as $field ) {
			if ( empty( $field['required'] ) ) {
				continue;
			}
			if ( empty( $settings[ $field['key'] ] ) ) {
				return false;
			}
		}

		return true;
	}
}
