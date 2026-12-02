<?php
/**
 * Marketplace category cache and WooCommerce category mapping.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Catalog
 */
class Hub_Catalog {

	/**
	 * Create tables once.
	 */
	public static function install() {
		if ( '1' === (string) get_option( 'hub_catalog_db' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$nodes   = self::nodes();
		$maps    = self::maps();
		dbDelta(
			"CREATE TABLE {$nodes} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				channel varchar(32) NOT NULL,
				remote_id varchar(64) NOT NULL,
				name varchar(191) NOT NULL,
				path varchar(500) NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY channel_remote (channel,remote_id),
				KEY channel_name (channel,name)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$maps} (
				term_id bigint(20) unsigned NOT NULL,
				channel varchar(32) NOT NULL,
				remote_id varchar(64) NOT NULL,
				label varchar(500) NOT NULL,
				PRIMARY KEY  (term_id,channel)
			) {$charset};"
		);
		update_option( 'hub_catalog_db', '1', false );
	}

	/**
	 * Screen payload.
	 *
	 * @return array<string,mixed>
	 */
	public static function state() {
		self::install();
		global $wpdb;
		$counts = array();
		$rows   = $wpdb->get_results( 'SELECT channel, COUNT(*) AS total FROM ' . self::nodes() . ' GROUP BY channel', ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$counts[ $row['channel'] ] = (int) $row['total'];
		}
		$maps = array();
		$saved = $wpdb->get_results( 'SELECT term_id, channel, remote_id, label FROM ' . self::maps(), ARRAY_A );
		foreach ( is_array( $saved ) ? $saved : array() as $row ) {
			$term = (string) $row['term_id'];
			if ( ! isset( $maps[ $term ] ) ) {
				$maps[ $term ] = array();
			}
			$maps[ $term ][ $row['channel'] ] = array(
				'id'    => (string) $row['remote_id'],
				'label' => (string) $row['label'],
			);
		}
		return array(
			'categories' => self::shop_categories(),
			'channels'   => self::channels( $counts ),
			'maps'       => $maps,
		);
	}

	/**
	 * @param string $channel Channel.
	 * @param string $query   Search text.
	 * @return array<int,array<string,string>>
	 */
	public static function search( $channel, $query ) {
		self::install();
		$channel = sanitize_key( $channel );
		$query   = trim( (string) $query );
		if ( strlen( $query ) < 2 || ! self::pullable( $channel ) ) {
			return array();
		}
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $query ) . '%';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT remote_id, name, path FROM ' . self::nodes() . ' WHERE channel = %s AND (name LIKE %s OR path LIKE %s) ORDER BY name ASC LIMIT 25',
				$channel,
				$like,
				$like
			),
			ARRAY_A
		);
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[] = array(
				'id'   => (string) $row['remote_id'],
				'name' => (string) $row['name'],
				'path' => (string) $row['path'],
			);
		}
		return $out;
	}

	/**
	 * Cut without breaking a Turkish letter in half.
	 *
	 * @param mixed $text Text.
	 * @param int   $max  Characters.
	 * @return string
	 */
	protected static function crop( $text, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $text, 0, $max, 'UTF-8' ) : substr( (string) $text, 0, $max );
	}

	/**
	 * Fetch one page. Trendyol, n11 and Çiçeksepeti finish on page 0.
	 *
	 * @param string $channel Channel.
	 * @param int    $page    Page.
	 * @return array|WP_Error
	 */
	public static function pull( $channel, $page ) {
		self::install();
		$channel = sanitize_key( $channel );
		$page    = max( 0, (int) $page );
		if ( ! self::pullable( $channel ) ) {
			return new WP_Error( 'hub_catalog', __( 'Bu kanalın kategori ağacı çekilmiyor.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( $channel ) ) {
			return new WP_Error( 'hub_catalog', __( 'Önce pazaryeri kartını açın.', 'hub-entegrasyon' ) );
		}
		if ( $page > 80 ) {
			return array(
				'done'  => true,
				'page'  => $page,
				'added' => 0,
				'total' => self::count( $channel ),
			);
		}
		$settings = Hub_Settings::get( $channel );
		$done     = true;
		if ( 'trendyol' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-trendyol.php';
			$raw  = Hub_API_Trendyol::categories( $settings );
			$rows = is_wp_error( $raw ) ? $raw : self::flatten( self::tree_nodes( $raw ) );
		} elseif ( 'ciceksepeti' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-ciceksepeti.php';
			$raw  = Hub_API_Ciceksepeti::categories( $settings );
			$rows = is_wp_error( $raw ) ? $raw : self::flatten( self::tree_nodes( $raw ) );
		} elseif ( 'n11' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-n11.php';
			$raw  = Hub_API_N11::category_tree( $settings );
			$rows = is_wp_error( $raw ) ? $raw : self::flatten( self::tree_nodes( $raw ) );
		} elseif ( 'idefix' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-idefix.php';
			$raw  = Hub_API_Idefix::categories( $settings );
			$rows = is_wp_error( $raw ) ? $raw : self::flatten( self::tree_nodes( $raw ) );
		} elseif ( 'shopier' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-shopier.php';
			$raw = Hub_API_Shopier::categories( $settings );
			if ( is_wp_error( $raw ) ) {
				$rows = $raw;
			} else {
				$nodes = array();
				foreach ( $raw as $row ) {
					$title = isset( $row['title'] ) ? (string) $row['title'] : '';
					if ( '' === $title && isset( $row['name'] ) ) {
						$title = (string) $row['name'];
					}
					$nodes[] = array(
						'id'   => isset( $row['id'] ) ? (string) $row['id'] : '',
						'name' => $title,
					);
				}
				$rows = self::flatten( $nodes );
			}
		} else {
			require_once HUB_PATH . 'includes/api/class-hub-api-hepsiburada.php';
			$raw = Hub_API_Hepsiburada::category_page( $settings, $page );
			if ( is_wp_error( $raw ) ) {
				$rows = $raw;
			} else {
				$rows = self::hb_rows( $raw );
				$done = self::hb_done( $raw, $rows ) || $page >= 79;
			}
		}
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( 0 === $page && $rows ) {
			self::clear( $channel );
		}
		self::insert_rows( $channel, $rows );
		return array(
			'done'  => $done,
			'page'  => $page,
			'added' => count( $rows ),
			'total' => self::count( $channel ),
		);
	}

	/**
	 * @param int    $term_id Term id.
	 * @param string $channel Channel.
	 * @param string $remote  Remote category id. Empty clears the map.
	 * @return array|WP_Error
	 */
	public static function save_map( $term_id, $channel, $remote ) {
		self::install();
		global $wpdb;
		$term_id = absint( $term_id );
		$channel = sanitize_key( $channel );
		$remote  = sanitize_text_field( (string) $remote );
		if ( ! $term_id || ! self::pullable( $channel ) ) {
			return new WP_Error( 'hub_catalog', __( 'Eşleştirme kaydedilemedi.', 'hub-entegrasyon' ) );
		}
		if ( '' === $remote ) {
			$wpdb->delete(
				self::maps(),
				array(
					'term_id' => $term_id,
					'channel' => $channel,
				)
			);
			return array( 'saved' => true );
		}
		$label = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT path FROM ' . self::nodes() . ' WHERE channel = %s AND remote_id = %s',
				$channel,
				$remote
			)
		);
		if ( ! is_string( $label ) || '' === $label ) {
			return new WP_Error( 'hub_catalog', __( 'Kategori ağaçta yok. Önce kategorileri çekin.', 'hub-entegrasyon' ) );
		}
		$wpdb->replace(
			self::maps(),
			array(
				'term_id'   => $term_id,
				'channel'   => $channel,
				'remote_id' => $remote,
				'label'     => $label,
			)
		);
		return array(
			'saved' => true,
			'label' => $label,
		);
	}

	/**
	 * @param array<string,int> $counts Counts.
	 * @return array<int,array<string,mixed>>
	 */
	protected static function channels( $counts ) {
		$defs = array(
			'trendyol'    => 'Trendyol',
			'hepsiburada' => 'Hepsiburada',
			'ciceksepeti' => 'Çiçeksepeti',
			'n11'         => 'n11',
			'idefix'      => 'idefix',
			'shopier'     => 'Shopier',
		);
		$out = array();
		foreach ( $defs as $id => $name ) {
			$out[] = array(
				'id'      => $id,
				'name'    => $name,
				'pull'    => true,
				'enabled' => Hub_Settings::is_enabled( $id ),
				'count'   => isset( $counts[ $id ] ) ? (int) $counts[ $id ] : 0,
				'note'    => '',
			);
		}
		$out[] = array(
			'id'      => 'amazon',
			'name'    => 'Amazon',
			'pull'    => false,
			'enabled' => Hub_Settings::is_enabled( 'amazon' ),
			'count'   => 0,
			'note'    => __( 'Amazon kategori kimliği kullanmaz. Ürün tipi sonraki adımda.', 'hub-entegrasyon' ),
		);
		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	protected static function shop_categories() {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
			return array();
		}
		$children = array();
		foreach ( $terms as $term ) {
			$parent = (int) $term->parent;
			if ( ! isset( $children[ $parent ] ) ) {
				$children[ $parent ] = array();
			}
			$children[ $parent ][] = $term;
		}
		$out = array();
		self::walk_terms( $children, 0, 0, $out );
		return $out;
	}

	/**
	 * @param array<int,array<int,WP_Term>> $children Children.
	 * @param int                           $parent   Parent.
	 * @param int                           $depth    Depth.
	 * @param array<int,array<string,mixed>> $out     Output.
	 */
	protected static function walk_terms( $children, $parent, $depth, &$out ) {
		if ( empty( $children[ $parent ] ) ) {
			return;
		}
		foreach ( $children[ $parent ] as $term ) {
			$out[] = array(
				'id'    => (int) $term->term_id,
				'name'  => $term->name,
				'depth' => $depth,
			);
			self::walk_terms( $children, (int) $term->term_id, $depth + 1, $out );
		}
	}

	/**
	 * @param array $data Response.
	 * @return array<int,array<string,mixed>>
	 */
	protected static function tree_nodes( $data ) {
		if ( isset( $data['categories'] ) && is_array( $data['categories'] ) ) {
			return $data['categories'];
		}
		if ( isset( $data[0] ) ) {
			return $data;
		}
		if ( isset( $data['id'] ) || isset( $data['categoryId'] ) ) {
			return array( $data );
		}
		return array();
	}

	/**
	 * @param array  $nodes Nodes.
	 * @param string $prefix Path.
	 * @return array<int,array<string,string>>
	 */
	protected static function flatten( $nodes, $prefix = '' ) {
		if ( '' === $prefix && self::is_flat( $nodes ) ) {
			return self::flatten_flat( $nodes );
		}
		$out = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$name = isset( $node['name'] ) ? (string) $node['name'] : '';
			$id   = '';
			if ( isset( $node['id'] ) ) {
				$id = (string) $node['id'];
			} elseif ( isset( $node['categoryId'] ) ) {
				$id = (string) $node['categoryId'];
			}
			$path = '' === $prefix ? $name : $prefix . ' / ' . $name;
			$subs = null;
			if ( array_key_exists( 'subCategories', $node ) ) {
				$subs = $node['subCategories'];
			} elseif ( array_key_exists( 'subcategories', $node ) ) {
				$subs = $node['subcategories'];
			} elseif ( array_key_exists( 'subs', $node ) ) {
				$subs = $node['subs'];
			}
			$children = is_array( $subs ) ? $subs : array();
			if ( $children ) {
				$out = array_merge( $out, self::flatten( $children, $path ) );
			} elseif ( '' !== $id && '' !== $name ) {
				$out[] = array(
					'id'   => $id,
					'name' => $name,
					'path' => $path,
				);
			}
		}
		return $out;
	}

	/**
	 * @param array $nodes Nodes.
	 * @return bool
	 */
	protected static function is_flat( $nodes ) {
		$has_parent = false;
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$subs = isset( $node['subCategories'] ) ? $node['subCategories'] : ( isset( $node['subcategories'] ) ? $node['subcategories'] : null );
			if ( is_array( $subs ) && $subs ) {
				return false;
			}
			if ( array_key_exists( 'parentCategoryId', $node ) ) {
				$has_parent = true;
			}
		}
		return $has_parent;
	}

	/**
	 * @param array $nodes Flat nodes with parentCategoryId.
	 * @return array<int,array<string,string>>
	 */
	protected static function flatten_flat( $nodes ) {
		$by_id  = array();
		$parents = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || ! isset( $node['id'] ) ) {
				continue;
			}
			$id            = (string) $node['id'];
			$by_id[ $id ]  = $node;
			$parent        = isset( $node['parentCategoryId'] ) ? (string) $node['parentCategoryId'] : '';
			if ( '' !== $parent && '0' !== $parent ) {
				$parents[ $parent ] = true;
			}
		}
		$out = array();
		foreach ( $by_id as $id => $node ) {
			if ( isset( $parents[ $id ] ) ) {
				continue;
			}
			$names = array();
			$walk  = $id;
			$guard = 0;
			while ( isset( $by_id[ $walk ] ) && $guard < 12 ) {
				array_unshift( $names, isset( $by_id[ $walk ]['name'] ) ? (string) $by_id[ $walk ]['name'] : '' );
				$next = isset( $by_id[ $walk ]['parentCategoryId'] ) ? (string) $by_id[ $walk ]['parentCategoryId'] : '';
				if ( '' === $next || '0' === $next || $next === $walk ) {
					break;
				}
				$walk = $next;
				$guard++;
			}
			$name = isset( $node['name'] ) ? (string) $node['name'] : '';
			if ( '' === $name ) {
				continue;
			}
			$out[] = array(
				'id'   => $id,
				'name' => $name,
				'path' => implode( ' / ', $names ),
			);
		}
		return $out;
	}

	/**
	 * @param array $raw Page.
	 * @return array<int,array<string,string>>
	 */
	protected static function hb_rows( $raw ) {
		$list = array();
		if ( isset( $raw['data'] ) && is_array( $raw['data'] ) ) {
			$list = $raw['data'];
		} elseif ( isset( $raw[0] ) ) {
			$list = $raw;
		}
		$out = array();
		foreach ( $list as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id   = isset( $row['categoryId'] ) ? (string) $row['categoryId'] : '';
			$name = isset( $row['name'] ) ? (string) $row['name'] : '';
			$path = $name;
			if ( isset( $row['paths'] ) && is_array( $row['paths'] ) ) {
				$path = implode( ' / ', array_map( 'strval', $row['paths'] ) );
			}
			if ( '' !== $id && '' !== $name ) {
				$out[] = array(
					'id'   => $id,
					'name' => $name,
					'path' => '' !== $path ? $path : $name,
				);
			}
		}
		return $out;
	}

	/**
	 * @param array $raw  Page.
	 * @param array $rows Rows.
	 * @return bool
	 */
	protected static function hb_done( $raw, $rows ) {
		if ( isset( $raw['last'] ) ) {
			return (bool) $raw['last'];
		}
		return count( $rows ) < 500;
	}

	/**
	 * @param string $channel Channel.
	 * @param array  $rows    Rows.
	 */
	protected static function insert_rows( $channel, $rows ) {
		global $wpdb;
		$table = self::nodes();
		$chunk = array();
		foreach ( $rows as $row ) {
			$chunk[] = $row;
			if ( count( $chunk ) >= 200 ) {
				self::insert_chunk( $table, $channel, $chunk );
				$chunk = array();
			}
		}
		if ( $chunk ) {
			self::insert_chunk( $table, $channel, $chunk );
		}
	}

	/**
	 * @param string $table   Table.
	 * @param string $channel Channel.
	 * @param array  $rows    Rows.
	 */
	protected static function insert_chunk( $table, $channel, $rows ) {
		global $wpdb;
		$values = array();
		$args   = array();
		foreach ( $rows as $row ) {
			$values[] = '(%s,%s,%s,%s)';
			$args[]   = $channel;
			$args[]   = substr( (string) $row['id'], 0, 64 );
			$args[]   = self::crop( $row['name'], 191 );
			$args[]   = self::crop( $row['path'], 500 );
		}
		$sql  = 'INSERT INTO ' . $table . ' (channel, remote_id, name, path) VALUES ' . implode( ',', $values ) . ' ON DUPLICATE KEY UPDATE name = VALUES(name), path = VALUES(path)';
		$query = call_user_func_array( array( $wpdb, 'prepare' ), array_merge( array( $sql ), $args ) );
		$wpdb->query( $query );
	}

	/**
	 * @param string $channel Channel.
	 */
	protected static function clear( $channel ) {
		global $wpdb;
		$wpdb->delete( self::nodes(), array( 'channel' => $channel ) );
	}

	/**
	 * @param string $channel Channel.
	 * @return int
	 */
	protected static function count( $channel ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::nodes() . ' WHERE channel = %s', $channel ) );
	}

	/**
	 * @param string $channel Channel.
	 * @return bool
	 */
	protected static function pullable( $channel ) {
		return in_array( $channel, array( 'trendyol', 'hepsiburada', 'ciceksepeti', 'n11', 'idefix', 'shopier' ), true );
	}

	/**
	 * @return string
	 */
	protected static function nodes() {
		global $wpdb;
		return $wpdb->prefix . 'hub_catalog_node';
	}

	/**
	 * @return string
	 */
	protected static function maps() {
		global $wpdb;
		return $wpdb->prefix . 'hub_catalog_map';
	}

	/**
	 * Leaf maps for a WooCommerce product. First term wins per channel.
	 *
	 * @param int $product_id Product id.
	 * @return array<string,array{id:string,label:string}>
	 */
	public static function product_maps( $product_id ) {
		self::install();
		$terms = wp_get_post_terms( (int) $product_id, 'product_cat', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $terms ) || ! $terms ) {
			return array();
		}
		global $wpdb;
		$ids  = array_map( 'intval', $terms );
		$sql  = 'SELECT channel, remote_id, label FROM ' . self::maps() . ' WHERE term_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')';
		$rows = $wpdb->get_results( call_user_func_array( array( $wpdb, 'prepare' ), array_merge( array( $sql ), $ids ) ), ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$channel = (string) $row['channel'];
			if ( isset( $out[ $channel ] ) || 'amazon' === $channel ) {
				continue;
			}
			$out[ $channel ] = array(
				'id'    => (string) $row['remote_id'],
				'label' => (string) $row['label'],
			);
		}
		return $out;
	}
}
