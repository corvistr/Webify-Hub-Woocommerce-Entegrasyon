<?php
/**
 * Webify Ek Ürün — product page add-on / upsell module.
 *
 * Admin defines add-on products per product. Customer sees them on the single
 * product page and can tick items to add to cart together.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Addon
 */
class Hub_Addon {

	const META = '_hub_addons';

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'ek_urun' ) ) {
			return;
		}

		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_product' ) );
		add_action( 'woocommerce_after_cart_table', array( __CLASS__, 'render_cart' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'maybe_add_addons' ), 10, 6 );
		add_action( 'wp_ajax_hub_addon_cart_add', array( __CLASS__, 'ajax_cart_add' ) );
		add_action( 'wp_ajax_nopriv_hub_addon_cart_add', array( __CLASS__, 'ajax_cart_add' ) );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'inject_price' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_custom_price' ), 99 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'restore_price_session' ), 20, 2 );
		add_filter( 'woocommerce_cart_item_price', array( __CLASS__, 'display_cart_price' ), 20, 3 );
	}

	/**
	 * @return true|WP_Error|array<string,string>
	 */
	public static function test() {
		return array(
			'message' => __( 'Ek ürün modülü aktif.', 'hub-entegrasyon' ),
		);
	}

	/* ───────── Admin ───────── */

	public static function metabox() {
		add_meta_box(
			'hub-addon',
			__( 'Ek Ürün Satışı', 'hub-entegrasyon' ),
			array( __CLASS__, 'render_box' ),
			'product',
			'normal',
			'default'
		);
	}

	/**
	 * @param WP_Post $post Product post.
	 */
	public static function render_box( $post ) {
		$items = self::stored( $post->ID );
		wp_nonce_field( 'hub_addon_save', 'hub_addon_nonce' );
		?>
		<p class="description"><?php esc_html_e( 'Müşterinin sepete ekleyebileceği ek ürünleri tanımlayın. Ürün adını yazarak arayın.', 'hub-entegrasyon' ); ?></p>
		<table class="widefat" id="hub-addon-table">
			<thead>
				<tr>
					<th style="width:40px"></th>
					<th><?php esc_html_e( 'Ürün', 'hub-entegrasyon' ); ?></th>
					<th><?php esc_html_e( 'Özel etiket (opsiyonel)', 'hub-entegrasyon' ); ?></th>
					<th><?php esc_html_e( 'Fiyat geçersiz kılma', 'hub-entegrasyon' ); ?></th>
					<th style="width:50px"></th>
				</tr>
			</thead>
			<tbody>
			<?php foreach ( $items as $i => $item ) :
				$addon_product = wc_get_product( $item['product_id'] );
				$addon_name    = $addon_product ? $addon_product->get_formatted_name() : ( '#' . $item['product_id'] );
			?>
				<tr>
					<td><span class="hub-addon-handle" style="cursor:move;font-size:16px">☰</span></td>
					<td>
						<select class="wc-product-search" name="hub_addon[<?php echo $i; ?>][product_id]" data-placeholder="<?php esc_attr_e( 'Ürün ara…', 'hub-entegrasyon' ); ?>" data-action="woocommerce_json_search_products" data-exclude="<?php echo esc_attr( $post->ID ); ?>" style="width:100%">
							<option value="<?php echo esc_attr( $item['product_id'] ); ?>" selected><?php echo esc_html( wp_strip_all_tags( $addon_name ) ); ?></option>
						</select>
					</td>
					<td><input type="text" name="hub_addon[<?php echo $i; ?>][label]" value="<?php echo esc_attr( $item['label'] ); ?>" placeholder="<?php esc_attr_e( 'Boş = ürün adı', 'hub-entegrasyon' ); ?>" style="width:100%" /></td>
					<td><input type="text" name="hub_addon[<?php echo $i; ?>][price]" value="<?php echo esc_attr( $item['price'] ); ?>" placeholder="<?php esc_attr_e( 'Boş = ürün fiyatı', 'hub-entegrasyon' ); ?>" style="width:100px" /></td>
					<td><button type="button" class="button hub-addon-del">&times;</button></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p><button type="button" class="button" id="hub-addon-add">+ <?php esc_html_e( 'Ek Ürün Ekle', 'hub-entegrasyon' ); ?></button></p>
		<script>
		(function(){
			var idx = <?php echo count( $items ); ?>;
			var excludeId = <?php echo (int) $post->ID; ?>;

			function initSearch(row) {
				jQuery(row).find('select.wc-product-search').each(function(){
					jQuery(this).selectWoo({
						allowClear: true,
						placeholder: jQuery(this).data('placeholder') || '',
						minimumInputLength: 2,
						ajax: {
							url: woocommerce_admin_meta_boxes.ajax_url,
							dataType: 'json',
							delay: 300,
							data: function(params) {
								return {
									term: params.term,
									action: 'woocommerce_json_search_products',
									security: woocommerce_admin_meta_boxes.search_products_nonce,
									exclude: [excludeId]
								};
							},
							processResults: function(data) {
								var results = [];
								if (data) {
									jQuery.each(data, function(id, text) {
										results.push({id: id, text: text.replace(/&amp;/g,'&').replace(/&lt;/g,'<').replace(/&gt;/g,'>').replace(/&quot;/g,'"')});
									});
								}
								return {results: results};
							},
							cache: true
						}
					});
				});
			}

			jQuery('#hub-addon-table tbody tr').each(function(){ initSearch(this); });

			document.getElementById('hub-addon-add').addEventListener('click', function(){
				var tbody = document.querySelector('#hub-addon-table tbody');
				var tr = document.createElement('tr');
				tr.innerHTML =
					'<td><span class="hub-addon-handle" style="cursor:move;font-size:16px">☰</span></td>'+
					'<td><select class="wc-product-search" name="hub_addon['+idx+'][product_id]" data-placeholder="Ürün ara…" data-action="woocommerce_json_search_products" data-exclude="'+excludeId+'" style="width:100%"></select></td>'+
					'<td><input type="text" name="hub_addon['+idx+'][label]" value="" placeholder="Boş = ürün adı" style="width:100%" /></td>'+
					'<td><input type="text" name="hub_addon['+idx+'][price]" value="" placeholder="Boş = ürün fiyatı" style="width:100px" /></td>'+
					'<td><button type="button" class="button hub-addon-del">&times;</button></td>';
				tbody.appendChild(tr);
				initSearch(tr);
				idx++;
			});

			document.getElementById('hub-addon-table').addEventListener('click', function(e){
				if (e.target.classList.contains('hub-addon-del')) {
					e.target.closest('tr').remove();
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * @param int $product_id Product ID.
	 */
	public static function save( $product_id ) {
		if ( ! isset( $_POST['hub_addon_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hub_addon_nonce'] ) ), 'hub_addon_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		$raw   = isset( $_POST['hub_addon'] ) ? wp_unslash( $_POST['hub_addon'] ) : array();
		$clean = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $item ) {
				$pid = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
				if ( $pid < 1 ) {
					continue;
				}
				$clean[] = array(
					'product_id' => $pid,
					'label'      => isset( $item['label'] ) ? sanitize_text_field( $item['label'] ) : '',
					'price'      => isset( $item['price'] ) && '' !== trim( (string) $item['price'] ) ? wc_format_decimal( sanitize_text_field( $item['price'] ) ) : '',
				);
			}
		}
		update_post_meta( $product_id, self::META, $clean );
	}

	/**
	 * @param int $product_id Product ID.
	 * @return array
	 */
	public static function stored( $product_id ) {
		$saved = get_post_meta( (int) $product_id, self::META, true );
		return is_array( $saved ) ? $saved : array();
	}

	/* ───────── Frontend ───────── */

	public static function assets() {
		$load = false;
		if ( function_exists( 'is_product' ) && is_product() ) {
			$load = true;
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			$load = true;
		}
		if ( ! $load ) {
			return;
		}
		wp_enqueue_style( 'hub-addon', HUB_URL . 'public/css/addon.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-addon', HUB_URL . 'public/js/addon.js', array(), HUB_VERSION, true );
		wp_localize_script( 'hub-addon', 'hubAddon', array(
			'ajax' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'hub_addon_cart' ),
		) );
	}

	/**
	 * Render add-on cards on single product page (inside form).
	 */
	public static function render_product() {
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$cards = self::build_cards( $product->get_id() );
		if ( empty( $cards ) ) {
			return;
		}
		self::render_html( $cards, 'product' );
	}

	/**
	 * Render add-on suggestions after the cart table.
	 */
	public static function render_cart() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$all_cards  = array();
		$in_cart    = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			$in_cart[] = (int) $item['product_id'];
		}
		foreach ( $in_cart as $pid ) {
			$cards = self::build_cards( $pid );
			foreach ( $cards as $card ) {
				if ( in_array( $card['id'], $in_cart, true ) ) {
					continue;
				}
				if ( isset( $all_cards[ $card['id'] ] ) ) {
					continue;
				}
				$all_cards[ $card['id'] ] = $card;
			}
		}
		if ( empty( $all_cards ) ) {
			return;
		}
		self::render_html( array_values( $all_cards ), 'cart' );
	}

	/**
	 * Build card data for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array
	 */
	private static function build_cards( $product_id ) {
		$items = self::stored( $product_id );
		if ( empty( $items ) ) {
			return array();
		}
		$cards = array();
		foreach ( $items as $item ) {
			$addon = wc_get_product( $item['product_id'] );
			if ( ! $addon || ! $addon->is_purchasable() ) {
				continue;
			}
			$label = ! empty( $item['label'] ) ? $item['label'] : $addon->get_name();
			$img   = $addon->get_image( 'thumbnail' );
			$raw_price = isset( $item['price'] ) ? trim( $item['price'] ) : '';
			if ( '' !== $raw_price ) {
				$price_val   = (float) str_replace( ',', '.', $raw_price );
				$price_label = $price_val > 0 ? '+' . wc_price( $price_val ) : __( 'Ücretsiz', 'hub-entegrasyon' );
			} else {
				$price_val   = (float) $addon->get_price();
				$price_label = $price_val > 0 ? '+' . wc_price( $price_val ) : __( 'Ücretsiz', 'hub-entegrasyon' );
			}
			$cards[] = array(
				'id'          => $addon->get_id(),
				'label'       => $label,
				'img'         => $img,
				'price_label' => $price_label,
			);
		}
		return $cards;
	}

	/**
	 * Render the HTML block.
	 *
	 * @param array  $cards Card data.
	 * @param string $context 'product' or 'cart'.
	 */
	private static function render_html( $cards, $context = 'product' ) {
		echo '<div class="hub-addon" data-context="' . esc_attr( $context ) . '">';
		echo '<h3 class="hub-addon__title">' . esc_html__( 'Siparişinize Eklemek İster Misiniz?', 'hub-entegrasyon' ) . '</h3>';
		echo '<p class="hub-addon__desc">' . esc_html__( 'Özel ürünlerle siparişinizi tamamlayın', 'hub-entegrasyon' ) . '</p>';
		echo '<div class="hub-addon__grid">';
		foreach ( $cards as $card ) {
			if ( 'cart' === $context ) {
				echo '<div class="hub-addon__card hub-addon__card--cart" data-addon-id="' . esc_attr( $card['id'] ) . '">';
				echo '<div class="hub-addon__inner">';
				echo '<div class="hub-addon__img">' . $card['img'] . '</div>';
				echo '<div class="hub-addon__info">';
				echo '<span class="hub-addon__name">' . esc_html( $card['label'] ) . '</span>';
				echo '<span class="hub-addon__price">' . $card['price_label'] . '</span>';
				echo '</div>';
				echo '<button type="button" class="hub-addon__add-btn">' . esc_html__( 'Ekle', 'hub-entegrasyon' ) . '</button>';
				echo '</div>';
				echo '</div>';
			} else {
				echo '<label class="hub-addon__card">';
				echo '<input type="checkbox" name="hub_addon_ids[]" value="' . esc_attr( $card['id'] ) . '" class="hub-addon__check" />';
				echo '<div class="hub-addon__inner">';
				echo '<div class="hub-addon__img">' . $card['img'] . '</div>';
				echo '<div class="hub-addon__info">';
				echo '<span class="hub-addon__name">' . esc_html( $card['label'] ) . '</span>';
				echo '<span class="hub-addon__price">' . $card['price_label'] . '</span>';
				echo '</div>';
				echo '<span class="hub-addon__tick">&#10004;</span>';
				echo '</div>';
				echo '</label>';
			}
		}
		echo '</div>';
		echo '</div>';
	}

	/**
	 * AJAX: add addon product to cart from cart page.
	 */
	public static function ajax_cart_add() {
		check_ajax_referer( 'hub_addon_cart', 'nonce' );
		$addon_id  = isset( $_POST['addon_id'] ) ? absint( $_POST['addon_id'] ) : 0;
		if ( $addon_id < 1 ) {
			wp_send_json_error( __( 'Geçersiz ürün.', 'hub-entegrasyon' ) );
		}
		$addon = wc_get_product( $addon_id );
		if ( ! $addon || ! $addon->is_purchasable() || ! $addon->is_in_stock() ) {
			wp_send_json_error( __( 'Bu ürün eklenemiyor.', 'hub-entegrasyon' ) );
		}
		$override = self::find_price_override( $addon_id );
		$extra    = null !== $override ? array( 'hub_addon_price' => $override ) : array();
		$key = WC()->cart->add_to_cart( $addon_id, 1, 0, array(), $extra );
		if ( ! $key ) {
			wp_send_json_error( __( 'Sepete eklenemedi.', 'hub-entegrasyon' ) );
		}
		wp_send_json_success( array(
			'message' => sprintf( __( '%s sepete eklendi!', 'hub-entegrasyon' ), $addon->get_name() ),
		) );
	}

	/**
	 * When main product is added to cart, also add ticked addons.
	 */
	public static function maybe_add_addons( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
		static $busy = false;
		if ( $busy ) {
			return;
		}
		if ( empty( $_POST['hub_addon_ids'] ) || ! is_array( $_POST['hub_addon_ids'] ) ) {
			return;
		}
		$items = self::stored( $product_id );
		if ( empty( $items ) ) {
			return;
		}
		$price_map = array();
		foreach ( $items as $item ) {
			$raw = isset( $item['price'] ) ? trim( $item['price'] ) : '';
			if ( '' !== $raw ) {
				$price_map[ (int) $item['product_id'] ] = (float) str_replace( ',', '.', $raw );
			}
		}
		$allowed = wp_list_pluck( $items, 'product_id' );
		// Adding an add-on fires this hook again.
		$busy = true;
		foreach ( array_unique( array_map( 'absint', array_filter( wp_unslash( $_POST['hub_addon_ids'] ), 'is_scalar' ) ) ) as $addon_id ) {
			$addon_id = absint( $addon_id );
			if ( ! in_array( $addon_id, $allowed, true ) ) {
				continue;
			}
			$addon = wc_get_product( $addon_id );
			if ( ! $addon || ! $addon->is_purchasable() || ! $addon->is_in_stock() ) {
				continue;
			}
			$extra = isset( $price_map[ $addon_id ] ) ? array( 'hub_addon_price' => $price_map[ $addon_id ] ) : array();
			WC()->cart->add_to_cart( $addon_id, 1, 0, array(), $extra );
		}
		$busy = false;
	}

	/**
	 * Inject addon price override when adding to cart via form submission.
	 *
	 * @param array $cart_item_data Cart item data.
	 * @param int   $product_id Product ID.
	 * @return array
	 */
	public static function inject_price( $cart_item_data, $product_id ) {
		if ( isset( $cart_item_data['hub_addon_price'] ) ) {
			$cart_item_data['hub_addon_price'] = (float) $cart_item_data['hub_addon_price'];
		}
		return $cart_item_data;
	}

	/**
	 * Restore hub_addon_price from session.
	 *
	 * @param array $cart_item Cart item.
	 * @param array $values Session values.
	 * @return array
	 */
	public static function restore_price_session( $cart_item, $values ) {
		if ( isset( $values['hub_addon_price'] ) ) {
			$cart_item['hub_addon_price'] = (float) $values['hub_addon_price'];
		}
		return $cart_item;
	}

	/**
	 * Apply custom price to cart items that have hub_addon_price set.
	 *
	 * @param WC_Cart $cart Cart.
	 */
	public static function apply_custom_price( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}
		$used = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( ! isset( $item['hub_addon_price'] ) ) {
				continue;
			}
			$addon_id = (int) $item['product_id'];
			$qty      = max( 1, (int) $item['quantity'] );
			$fresh    = wc_get_product( ! empty( $item['variation_id'] ) ? $item['variation_id'] : $addon_id );
			if ( ! $fresh ) {
				continue;
			}
			$normal   = (float) $fresh->get_price( 'edit' );
			$override = self::find_price_override( $addon_id );
			$price    = $normal;
			if ( null !== $override ) {
				// One special price per main product; the rest costs the normal price.
				$left  = max( 0, self::parent_qty( $cart, $addon_id ) - ( $used[ $addon_id ] ?? 0 ) );
				$cheap = min( $qty, $left );
				$used[ $addon_id ] = ( $used[ $addon_id ] ?? 0 ) + $cheap;
				$price = ( $cheap * $override + ( $qty - $cheap ) * $normal ) / $qty;
			}
			$item['data']->set_price( $price );
			if ( $price === $normal ) {
				$item['data']->set_sale_price( $fresh->get_sale_price( 'edit' ) );
				$item['data']->set_regular_price( $fresh->get_regular_price( 'edit' ) );
			} else {
				$item['data']->set_sale_price( $price );
				$item['data']->set_regular_price( $price );
			}
		}
	}

	/**
	 * How many main products in the cart offer this add-on.
	 *
	 * @param WC_Cart $cart     Cart.
	 * @param int     $addon_id Add-on product id.
	 * @return int
	 */
	private static function parent_qty( $cart, $addon_id ) {
		$total = 0;
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item['hub_addon_price'] ) ) {
				continue;
			}
			if ( in_array( $addon_id, array_map( 'intval', wp_list_pluck( self::stored( $item['product_id'] ), 'product_id' ) ), true ) ) {
				$total += (int) $item['quantity'];
			}
		}
		return $total;
	}

	/**
	 * Display the override price in the cart instead of product default price.
	 *
	 * @param string $price_html Price HTML.
	 * @param array  $cart_item Cart item.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public static function display_cart_price( $price_html, $cart_item, $cart_item_key ) {
		if ( isset( $cart_item['hub_addon_price'], $cart_item['data'] ) && (float) $cart_item['data']->get_price() <= 0 ) {
			return '<span class="woocommerce-Price-amount">' . esc_html__( 'Ücretsiz', 'hub-entegrasyon' ) . '</span>';
		}
		return $price_html;
	}

	/**
	 * Special price of an add-on, taken from the main products that are really in the cart.
	 *
	 * @param int $addon_id Addon product ID.
	 * @return float|null Override price or null if none.
	 */
	private static function find_price_override( $addon_id ) {
		$search = array();
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! isset( $item['hub_addon_price'] ) ) {
				$search[] = (int) $item['product_id'];
			}
		}
		foreach ( $search as $pid ) {
			$items = self::stored( $pid );
			foreach ( $items as $item ) {
				if ( (int) $item['product_id'] !== $addon_id ) {
					continue;
				}
				$raw = isset( $item['price'] ) ? trim( $item['price'] ) : '';
				if ( '' !== $raw ) {
					return (float) str_replace( ',', '.', $raw );
				}
			}
		}
		return null;
	}
}
