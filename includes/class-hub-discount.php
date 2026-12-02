<?php
/**
 * Webify Özel İndirim — category / product based dynamic discount module.
 *
 * Rules are stored as a JSON array in the hub_discount_rules option.
 * Each rule: { "type":"category|product", "target":"slug|id", "mode":"percent|fixed", "value":10, "label":"..." }
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Discount
 */
class Hub_Discount {

	/** @var array|null Cached rules. */
	private static $rules = null;

	/** @var bool Guard against recursive price filters. */
	private static $filtering = false;

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'ozel_indirim' ) ) {
			return;
		}

		add_filter( 'woocommerce_product_get_price', array( __CLASS__, 'filter_price' ), 99, 2 );
		add_filter( 'woocommerce_product_get_sale_price', array( __CLASS__, 'filter_sale_price' ), 99, 2 );
		add_filter( 'woocommerce_product_variation_get_price', array( __CLASS__, 'filter_price' ), 99, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', array( __CLASS__, 'filter_sale_price' ), 99, 2 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 99, 2 );

		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'wp_ajax_hub_discount_save', array( __CLASS__, 'ajax_save' ) );
	}

	/**
	 * Test callback for the integration card.
	 *
	 * @return true|WP_Error|array<string,string>
	 */
	public static function test() {
		$rules = self::rules();
		if ( empty( $rules ) ) {
			return new WP_Error( 'hub_discount', __( 'Henüz indirim kuralı eklenmemiş.', 'hub-entegrasyon' ) );
		}
		return array(
			'message' => sprintf( __( '%d adet indirim kuralı aktif.', 'hub-entegrasyon' ), count( $rules ) ),
		);
	}

	/* ───────── Price filters ───────── */

	/**
	 * @param string     $price Product price.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function filter_price( $price, $product ) {
		if ( self::$filtering || '' === $price ) {
			return $price;
		}
		$ctx = self::resolve( $product );
		if ( null === $ctx ) {
			return $price;
		}
		return (string) self::apply( $ctx['base'], $ctx['discount'] );
	}

	/**
	 * @param string     $price Sale price.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function filter_sale_price( $price, $product ) {
		if ( self::$filtering ) {
			return $price;
		}
		$ctx = self::resolve( $product );
		if ( null === $ctx ) {
			return $price;
		}
		return (string) self::apply( $ctx['base'], $ctx['discount'] );
	}

	/**
	 * Show crossed-out original price.
	 *
	 * @param string     $html Price HTML.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function price_html( $html, $product ) {
		if ( self::$filtering ) {
			return $html;
		}
		$ctx = self::resolve( $product );
		if ( null === $ctx ) {
			return $html;
		}
		$new = self::apply( $ctx['base'], $ctx['discount'] );
		if ( $new >= $ctx['display_regular'] ) {
			return $html;
		}
		return wc_format_sale_price( $ctx['display_regular'], $new ) . $product->get_price_suffix();
	}

	/* ───────── Resolve base price & discount ───────── */

	/**
	 * Determine which price to apply the discount on and check apply_on_sale toggle.
	 *
	 * @param WC_Product $product Product.
	 * @return array{base:float,discount:array,display_regular:float}|null
	 */
	private static function resolve( $product ) {
		$rules = self::rules();
		if ( empty( $rules ) ) {
			return null;
		}

		self::$filtering = true;
		$regular = (float) $product->get_regular_price();
		$sale    = $product->get_sale_price();
		self::$filtering = false;

		$has_sale    = '' !== $sale && (float) $sale > 0 && (float) $sale < $regular;
		$apply_sale  = 'yes' === ( Hub_Settings::get( 'ozel_indirim' )['apply_on_sale'] ?? 'no' );

		if ( $has_sale && ! $apply_sale ) {
			return null;
		}

		$base = $has_sale ? (float) $sale : $regular;
		if ( $base <= 0 ) {
			return null;
		}

		$discount = self::best_discount( $product, $base );
		if ( null === $discount ) {
			return null;
		}

		return array(
			'base'            => $base,
			'discount'        => $discount,
			'display_regular' => $regular,
		);
	}

	/* ───────── Rule matching ───────── */

	/**
	 * Find the best (highest saving) discount for a product.
	 *
	 * @param WC_Product $product Product.
	 * @param float      $base_price Price to calculate savings against.
	 * @return array|null { mode, value } or null.
	 */
	private static function best_discount( $product, $base_price ) {
		$rules = self::rules();
		if ( empty( $rules ) ) {
			return null;
		}

		$product_id  = $product->get_id();
		$parent_id   = $product->get_parent_id();
		$category_ids = array();

		$main = $parent_id ? wc_get_product( $parent_id ) : $product;
		if ( $main ) {
			$category_ids = $main->get_category_ids();
		}

		if ( $base_price <= 0 ) {
			return null;
		}

		$best       = null;
		$best_saving = 0;

		foreach ( $rules as $rule ) {
			if ( empty( $rule['type'] ) || empty( $rule['mode'] ) || ! isset( $rule['value'] ) ) {
				continue;
			}
			$val = (float) $rule['value'];
			if ( $val <= 0 ) {
				continue;
			}

			$matches = false;
			if ( 'product' === $rule['type'] ) {
				$target = (int) $rule['target'];
				if ( $target === $product_id || $target === $parent_id ) {
					$matches = true;
				}
			} elseif ( 'category' === $rule['type'] ) {
				$target = (int) $rule['target'];
				if ( in_array( $target, $category_ids, true ) ) {
					$matches = true;
				}
			}

			if ( ! $matches ) {
				continue;
			}

			$saving = 'percent' === $rule['mode'] ? $base_price * ( $val / 100 ) : $val;
			if ( $saving > $best_saving ) {
				$best_saving = $saving;
				$best = array(
					'mode'  => $rule['mode'],
					'value' => $val,
				);
			}
		}

		return $best;
	}

	/**
	 * @param float $price Original price.
	 * @param array $discount { mode, value }.
	 * @return float
	 */
	private static function apply( $price, $discount ) {
		if ( 'percent' === $discount['mode'] ) {
			$new = $price - ( $price * ( $discount['value'] / 100 ) );
		} else {
			$new = $price - $discount['value'];
		}
		$new = round( $new, wc_get_price_decimals() );
		// A fixed discount bigger than the price must not give the product away.
		return $new > 0 ? $new : (float) $price;
	}

	/* ───────── Rules storage ───────── */

	/**
	 * @return array
	 */
	public static function rules() {
		if ( null !== self::$rules ) {
			return self::$rules;
		}
		$raw = get_option( 'hub_discount_rules', '[]' );
		$decoded = json_decode( $raw, true );
		self::$rules = is_array( $decoded ) ? $decoded : array();
		return self::$rules;
	}

	/**
	 * @param array $rules Rules array.
	 */
	private static function save_rules( $rules ) {
		self::$rules = array_values( $rules );
		update_option( 'hub_discount_rules', wp_json_encode( self::$rules ), false );
	}

	/* ───────── Admin page ───────── */

	/**
	 * Register a hidden submenu page under the Hub admin.
	 */
	public static function admin_menu() {
		add_submenu_page(
			'',
			__( 'Webify Özel İndirim Kuralları', 'hub-entegrasyon' ),
			'',
			'manage_woocommerce',
			'hub-discount-rules',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * AJAX — save rules.
	 */
	public static function ajax_save() {
		check_ajax_referer( 'hub_discount_rules', '_nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Yetki yok.', 'hub-entegrasyon' ), 403 );
		}

		$raw   = isset( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : '[]';
		$rules = json_decode( $raw, true );
		if ( ! is_array( $rules ) ) {
			wp_send_json_error( __( 'Geçersiz veri.', 'hub-entegrasyon' ) );
		}

		$clean = array();
		foreach ( $rules as $r ) {
			if ( empty( $r['type'] ) || empty( $r['mode'] ) || ! isset( $r['value'] ) ) {
				continue;
			}
			$clean[] = array(
				'type'   => in_array( $r['type'], array( 'category', 'product' ), true ) ? $r['type'] : 'category',
				'target' => intval( $r['target'] ),
				'mode'   => in_array( $r['mode'], array( 'percent', 'fixed' ), true ) ? $r['mode'] : 'percent',
				'value'  => abs( (float) $r['value'] ),
				'label'  => sanitize_text_field( isset( $r['label'] ) ? $r['label'] : '' ),
			);
		}

		self::save_rules( $clean );
		wp_send_json_success( array( 'count' => count( $clean ) ) );
	}

	/**
	 * Admin page — rule editor.
	 */
	public static function render_page() {
		$rules      = self::rules();
		$categories = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'orderby'    => 'name',
		) );
		if ( is_wp_error( $categories ) ) {
			$categories = array();
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Webify Özel İndirim — Kural Yönetimi', 'hub-entegrasyon' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Kategori veya ürün bazlı indirim/arttırım kuralları ekleyin. En yüksek tasarruf sağlayan kural uygulanır.', 'hub-entegrasyon' ); ?></p>

			<div id="hub-discount-app" style="margin-top:20px">
				<table class="widefat" id="hub-discount-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Tip', 'hub-entegrasyon' ); ?></th>
							<th><?php esc_html_e( 'Hedef', 'hub-entegrasyon' ); ?></th>
							<th><?php esc_html_e( 'İndirim Tipi', 'hub-entegrasyon' ); ?></th>
							<th><?php esc_html_e( 'Değer', 'hub-entegrasyon' ); ?></th>
							<th><?php esc_html_e( 'Etiket', 'hub-entegrasyon' ); ?></th>
							<th style="width:60px"></th>
						</tr>
					</thead>
					<tbody></tbody>
				</table>

				<p>
					<button type="button" class="button" id="hub-discount-add">+ <?php esc_html_e( 'Kural Ekle', 'hub-entegrasyon' ); ?></button>
					<button type="button" class="button button-primary" id="hub-discount-save" style="margin-left:8px"><?php esc_html_e( 'Kaydet', 'hub-entegrasyon' ); ?></button>
					<span id="hub-discount-status" style="margin-left:12px"></span>
				</p>
			</div>
		</div>

		<script>
		(function(){
			var rules = <?php echo wp_json_encode( $rules, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
			var cats  = <?php echo wp_json_encode( array_map( function( $t ) {
				return array( 'id' => $t->term_id, 'name' => $t->name );
			}, $categories ) ); ?>;
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'hub_discount_rules' ) ); ?>;
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var tbody = document.querySelector('#hub-discount-table tbody');

			function esc(v){
				return String(v == null ? '' : v).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
			}

			function catOptions(sel){
				var h = '<option value="">--</option>';
				cats.forEach(function(c){ h += '<option value="'+c.id+'"'+(parseInt(sel)===c.id?' selected':'')+'>'+esc(c.name)+'</option>'; });
				return h;
			}

			function renderRow(r, i){
				var tr = document.createElement('tr');
				tr.innerHTML =
					'<td><select data-f="type"><option value="category"'+(r.type==='category'?' selected':'')+'>Kategori</option><option value="product"'+(r.type==='product'?' selected':'')+'>Ürün ID</option></select></td>'+
					'<td class="hub-d-target">'+(r.type==='product' ? '<input type="number" data-f="target" value="'+esc(r.target||'')+'" placeholder="Ürün ID" style="width:120px">' : '<select data-f="target">'+catOptions(r.target)+'</select>')+'</td>'+
					'<td><select data-f="mode"><option value="percent"'+(r.mode==='percent'?' selected':'')+'>%</option><option value="fixed"'+(r.mode==='fixed'?' selected':'')+'>TL</option></select></td>'+
					'<td><input type="number" step="0.01" min="0" data-f="value" value="'+esc(r.value||'')+'" style="width:80px"></td>'+
					'<td><input type="text" data-f="label" value="'+esc(r.label||'')+'" placeholder="İsteğe bağlı" style="width:140px"></td>'+
					'<td><button type="button" class="button hub-d-del" title="Sil">&times;</button></td>';

				tr.querySelector('[data-f="type"]').addEventListener('change', function(){
					var td = tr.querySelector('.hub-d-target');
					if(this.value === 'product'){
						td.innerHTML = '<input type="number" data-f="target" value="" placeholder="Ürün ID" style="width:120px">';
					} else {
						td.innerHTML = '<select data-f="target">'+catOptions('')+'</select>';
					}
				});
				tr.querySelector('.hub-d-del').addEventListener('click', function(){ tr.remove(); });
				tbody.appendChild(tr);
			}

			rules.forEach(renderRow);

			document.getElementById('hub-discount-add').addEventListener('click', function(){
				renderRow({type:'category',target:'',mode:'percent',value:'',label:''});
			});

			document.getElementById('hub-discount-save').addEventListener('click', function(){
				var rows = tbody.querySelectorAll('tr');
				var out = [];
				rows.forEach(function(tr){
					var o = {};
					tr.querySelectorAll('[data-f]').forEach(function(el){ o[el.getAttribute('data-f')] = el.value; });
					if(o.target && o.value) out.push(o);
				});
				var fd = new FormData();
				fd.append('action','hub_discount_save');
				fd.append('_nonce', nonce);
				fd.append('rules', JSON.stringify(out));
				var stat = document.getElementById('hub-discount-status');
				stat.textContent = 'Kaydediliyor…';
				fetch(ajaxUrl, {method:'POST', body:fd, credentials:'same-origin'})
					.then(function(r){ return r.json(); })
					.then(function(d){
						stat.textContent = d.success ? '✓ '+d.data.count+' kural kaydedildi.' : '✗ '+d.data;
						setTimeout(function(){ stat.textContent=''; }, 4000);
					});
			});
		})();
		</script>
		<?php
	}
}
