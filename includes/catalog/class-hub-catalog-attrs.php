<?php
/**
 * Cached category attribute schemas for marketplace product create.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Catalog_Attrs
 */
class Hub_Catalog_Attrs {

	/**
	 * Normalized attributes for one leaf category.
	 *
	 * @param string $channel   Channel id.
	 * @param string $remote_id Leaf category id.
	 * @param bool   $refresh   Skip the cache.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function schema( $channel, $remote_id, $refresh = false ) {
		if ( 'shopier' === $channel ) {
			return array();
		}
		$remote_id = (string) $remote_id;
		$key       = self::key( $channel, $remote_id );
		if ( ! $refresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		if ( ! Hub_Settings::is_enabled( $channel ) ) {
			return new WP_Error( 'hub_attr', __( 'Kanal kapalı.', 'hub-entegrasyon' ) );
		}
		$raw = self::fetch( $channel, $remote_id );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$rows = self::normalize( $channel, is_array( $raw ) ? $raw : array() );
		set_transient( $key, $rows, 12 * HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * Drop one cached schema.
	 *
	 * @param string $channel   Channel id.
	 * @param string $remote_id Leaf category id.
	 */
	public static function forget( $channel, $remote_id ) {
		delete_transient( self::key( $channel, $remote_id ) );
	}

	/**
	 * Brand search for channels that publish a brand list.
	 *
	 * @param string $channel Channel id.
	 * @param string $query   Name query.
	 * @return array<int,array{id:string,name:string}>|WP_Error
	 */
	public static function brands( $channel, $query ) {
		$query = trim( $query );
		if ( strlen( $query ) < 2 ) {
			return new WP_Error( 'hub_brand', __( 'En az 2 karakter yazın.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( $channel ) ) {
			return new WP_Error( 'hub_brand', __( 'Kanal kapalı.', 'hub-entegrasyon' ) );
		}
		$settings = Hub_Settings::get( $channel );
		if ( 'trendyol' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-trendyol.php';
			$data = Hub_API_Trendyol::search_brands( $settings, $query );
		} elseif ( 'idefix' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-idefix.php';
			$data = Hub_API_Idefix::search_brands( $settings, $query );
		} else {
			return array();
		}
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return self::brand_rows( is_array( $data ) ? $data : array() );
	}

	/**
	 * @param string $channel   Channel id.
	 * @param string $remote_id Leaf id.
	 * @return string
	 */
	private static function key( $channel, $remote_id ) {
		return 'hub_ca_' . md5( $channel . '|' . $remote_id );
	}

	/**
	 * @param string $channel   Channel id.
	 * @param string $remote_id Leaf id.
	 * @return array|WP_Error
	 */
	private static function fetch( $channel, $remote_id ) {
		$settings = Hub_Settings::get( $channel );
		if ( 'trendyol' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-trendyol.php';
			return Hub_API_Trendyol::category_attributes( $settings, $remote_id );
		}
		if ( 'n11' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-n11.php';
			return Hub_API_N11::category_attributes( $settings, $remote_id );
		}
		if ( 'idefix' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-idefix.php';
			return Hub_API_Idefix::category_attributes( $settings, $remote_id );
		}
		if ( 'hepsiburada' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-hepsiburada.php';
			return Hub_API_Hepsiburada::category_attributes( $settings, $remote_id );
		}
		if ( 'ciceksepeti' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-ciceksepeti.php';
			return Hub_API_Ciceksepeti::category_attributes( $settings, $remote_id );
		}
		return new WP_Error( 'hub_attr', __( 'Bu kanalın kategori özelliği yok.', 'hub-entegrasyon' ) );
	}

	/**
	 * @param string              $channel Channel id.
	 * @param array<string,mixed> $raw     API payload.
	 * @return array<int,array<string,mixed>>
	 */
	private static function normalize( $channel, $raw ) {
		if ( 'hepsiburada' === $channel ) {
			$rows = array();
			foreach ( self::list_of( $raw, array( 'data.attributes', 'attributes' ) ) as $row ) {
				$item = self::one( $row, false );
				if ( $item ) {
					$rows[] = $item;
				}
			}
			foreach ( self::list_of( $raw, array( 'data.variantAttributes', 'variantAttributes' ) ) as $row ) {
				$item = self::one( $row, true );
				if ( $item ) {
					$rows[] = $item;
				}
			}
			return $rows;
		}
		$rows = array();
		foreach ( self::list_of( $raw, array( 'categoryAttributes', 'attributes', 'data' ) ) as $row ) {
			$item = self::one( $row, null );
			if ( $item ) {
				$rows[] = $item;
			}
		}
		return $rows;
	}

	/**
	 * @param array<string,mixed> $raw   Payload.
	 * @param array<int,string>   $paths Dot paths.
	 * @return array<int,array<string,mixed>>
	 */
	private static function list_of( $raw, $paths ) {
		foreach ( $paths as $path ) {
			$cursor = $raw;
			$ok     = true;
			foreach ( explode( '.', $path ) as $part ) {
				if ( ! is_array( $cursor ) || ! isset( $cursor[ $part ] ) || ! is_array( $cursor[ $part ] ) ) {
					$ok = false;
					break;
				}
				$cursor = $cursor[ $part ];
			}
			if ( $ok && isset( $cursor[0] ) && is_array( $cursor[0] ) ) {
				return $cursor;
			}
		}
		if ( isset( $raw[0] ) && is_array( $raw[0] ) ) {
			return $raw;
		}
		return array();
	}

	/**
	 * @param array<string,mixed> $row           Attribute row.
	 * @param bool|null           $force_variant Force the variant flag.
	 * @return array<string,mixed>|null
	 */
	private static function one( $row, $force_variant ) {
		if ( ! is_array( $row ) ) {
			return null;
		}
		$attr = isset( $row['attribute'] ) && is_array( $row['attribute'] ) ? $row['attribute'] : $row;
		$id   = '';
		foreach ( array( 'id', 'attributeId' ) as $key ) {
			if ( isset( $attr[ $key ] ) && '' !== (string) $attr[ $key ] ) {
				$id = (string) $attr[ $key ];
				break;
			}
		}
		if ( '' === $id && isset( $row['attributeId'] ) ) {
			$id = (string) $row['attributeId'];
		}
		$name = '';
		foreach ( array( 'name', 'attributeName', 'attributeTitle', 'displayName' ) as $key ) {
			if ( ! empty( $attr[ $key ] ) ) {
				$name = (string) $attr[ $key ];
				break;
			}
			if ( ! empty( $row[ $key ] ) ) {
				$name = (string) $row[ $key ];
				break;
			}
		}
		if ( '' === $id || '' === $name ) {
			return null;
		}
		$custom = ! empty( $row['allowCustom'] ) || ! empty( $row['isCustomValue'] );
		$type   = isset( $row['type'] ) ? strtolower( (string) $row['type'] ) : '';
		if ( in_array( $type, array( 'string', 'text', 'freetext' ), true ) ) {
			$custom = true;
		}
		$variant = null === $force_variant ? ( ! empty( $row['varianter'] ) || ! empty( $row['isVariant'] ) || ! empty( $row['variant'] ) ) : (bool) $force_variant;
		$slicer  = ! empty( $row['slicer'] ) || ! empty( $row['isSlicer'] );
		$values  = array();
		$source  = array();
		if ( isset( $row['attributeValues'] ) && is_array( $row['attributeValues'] ) ) {
			$source = $row['attributeValues'];
		} elseif ( isset( $row['values'] ) && is_array( $row['values'] ) ) {
			$source = $row['values'];
		}
		foreach ( $source as $value ) {
			if ( ! is_array( $value ) ) {
				continue;
			}
			$vid = isset( $value['id'] ) ? (string) $value['id'] : ( isset( $value['valueId'] ) ? (string) $value['valueId'] : '' );
			if ( '' === $vid ) {
				continue;
			}
			$vname    = isset( $value['name'] ) ? (string) $value['name'] : ( isset( $value['value'] ) ? (string) $value['value'] : $vid );
			$values[] = array(
				'id'   => $vid,
				'name' => '' !== $vname ? $vname : $vid,
			);
		}
		return array(
			'id'          => $id,
			'name'        => $name,
			'required'    => ! empty( $row['required'] ) || ! empty( $row['isMandatory'] ) || ! empty( $row['mandatory'] ),
			'allowCustom' => $custom,
			'variant'     => $variant || $slicer,
			'slicer'      => $slicer,
			'values'      => $values,
		);
	}

	/**
	 * @param array<string,mixed> $data Brand payload.
	 * @return array<int,array{id:string,name:string}>
	 */
	private static function brand_rows( $data ) {
		$list = array();
		if ( isset( $data['brands'] ) && is_array( $data['brands'] ) ) {
			$list = $data['brands'];
		} elseif ( isset( $data['data'] ) && is_array( $data['data'] ) && isset( $data['data'][0] ) ) {
			$list = $data['data'];
		} elseif ( isset( $data[0] ) ) {
			$list = $data;
		}
		$out = array();
		foreach ( $list as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id = isset( $row['id'] ) ? (string) $row['id'] : ( isset( $row['brandId'] ) ? (string) $row['brandId'] : '' );
			$name = '';
			foreach ( array( 'name', 'brandName', 'title' ) as $key ) {
				if ( ! empty( $row[ $key ] ) ) {
					$name = (string) $row[ $key ];
					break;
				}
			}
			if ( '' === $id || '' === $name ) {
				continue;
			}
			$out[] = array(
				'id'   => $id,
				'name' => $name,
			);
		}
		return $out;
	}
}
