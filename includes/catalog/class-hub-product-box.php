<?php
/**
 * WooCommerce product box for marketplace required fields.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Product_Box
 */
class Hub_Product_Box {

	/**
	 * Product id waiting to be queued after variation meta is stored.
	 *
	 * @var int
	 */
	private static $queue_id = 0;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save' ), 20 );
		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'variation_fields' ), 20, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_ajax_hub_brand_search', array( __CLASS__, 'ajax_brands' ) );
		add_action( 'wp_ajax_hub_attr_refresh', array( __CLASS__, 'ajax_refresh' ) );
		add_action( 'shutdown', array( __CLASS__, 'queue_saved' ) );
	}

	/**
	 * Channel labels. Amazon stays out of this step.
	 *
	 * @return array<string,string>
	 */
	public static function channels() {
		return array(
			'trendyol'     => 'Trendyol',
			'hepsiburada'  => 'Hepsiburada',
			'ciceksepeti'  => 'Çiçeksepeti',
			'n11'          => 'n11',
			'idefix'       => 'idefix',
			'shopier'      => 'Shopier',
		);
	}

	/**
	 * @param int $product_id Product id.
	 * @return array<string,mixed>
	 */
	public static function listing( $product_id ) {
		$saved = get_post_meta( (int) $product_id, '_hub_listing', true );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * @param array<string,mixed> $listing Saved listing.
	 * @param string              $channel Channel id.
	 * @return array<string,mixed>
	 */
	public static function channel_row( $listing, $channel ) {
		$row = isset( $listing[ $channel ] ) && is_array( $listing[ $channel ] ) ? $listing[ $channel ] : array();
		return array_merge( self::blank(), $row );
	}

	/**
	 * @param int $variation_id Variation id.
	 * @return array<string,mixed>
	 */
	public static function variation_row( $variation_id ) {
		$saved = get_post_meta( (int) $variation_id, '_hub_listing_var', true );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		if ( ! isset( $saved['barcode'] ) ) {
			$saved['barcode'] = '';
		}
		if ( ! isset( $saved['channels'] ) || ! is_array( $saved['channels'] ) ) {
			$saved['channels'] = array();
		}
		return $saved;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function blank() {
		return array(
			'brand_id'         => '',
			'main_id'          => '',
			'barcode'          => '',
			'template'         => '',
			'preparing'        => '2',
			'delivery_type'    => 'with_cargo',
			'delivery_message' => 'gift_cargo_same_day',
			'desi'             => '1',
			'cargo_id'         => '',
			'ship_address'     => '',
			'return_address'   => '',
			'duration'         => '',
			'attrs'            => array(),
			'batch'            => '',
			'status'           => '',
			'error'            => '',
			'remote'           => '',
			'shopier_id'       => '',
			'shopier_type'     => 'physical',
			'shopier_payer'    => 'sellerPays',
			'shopier_days'     => '1',
		);
	}

	/**
	 * @param string $status Status key.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'queued'  => __( 'Kuyrukta', 'hub-entegrasyon' ),
			'pending' => __( 'Pazaryeri işliyor', 'hub-entegrasyon' ),
			'ok'      => __( 'Tamam', 'hub-entegrasyon' ),
			'fail'    => __( 'Gönderilmedi', 'hub-entegrasyon' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Meta box.
	 */
	public static function metabox() {
		add_meta_box( 'hub_product_markets', __( 'Pazaryeri', 'hub-entegrasyon' ), array( __CLASS__, 'render' ), 'product', 'normal', 'high' );
	}

	/**
	 * @param string $hook Hook.
	 */
	public static function assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}
		wp_enqueue_style( 'hub-product-box', HUB_URL . 'admin/css/product-box.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-product-box', HUB_URL . 'admin/js/product-box.js', array( 'jquery' ), HUB_VERSION, true );
		wp_localize_script(
			'hub-product-box',
			'hubProductBox',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'hub_product_box' ),
			)
		);
	}

	/**
	 * @param WP_Post $post Product post.
	 */
	public static function render( $post ) {
		wp_nonce_field( 'hub_product_box', 'hub_product_box_nonce' );
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;
		$maps    = class_exists( 'Hub_Catalog' ) ? Hub_Catalog::product_maps( $post->ID ) : array();
		$listing = self::listing( $post->ID );
		echo '<div class="hub-offer">';
		echo '<p class="hub-offer__lead">' . esc_html__( 'Ad, fiyat, stok, açıklama ve galeri WooCommerce alanlarından okunur. Burada yalnızca kanalın zorunlu ekstra alanları durur.', 'hub-entegrasyon' ) . '</p>';
		if ( $product ) {
			$vat = Hub_Product_Push::vat_rate( $product );
			$bad = null === Hub_Product_Push::vat_int( $vat ) || ! in_array( (int) $vat, array( 0, 1, 10, 20 ), true );
			if ( $bad ) {
				echo '<p class="hub-offer__warn">' . esc_html( sprintf( __( 'KDV oranı %s. Trendyol ve n11 yalnızca 0, 1, 10 ve 20 kabul eder. Oran uymuyorsa o kanallar gönderilmez.', 'hub-entegrasyon' ), self::trim_num( $vat ) ) ) . '</p>';
			}
		}
		if ( ! $maps ) {
			echo '<p class="hub-offer__warn">' . esc_html__( 'Önce Katalog’da bu ürünün WooCommerce kategorisini bir yaprak kategorisiyle eşleştirin.', 'hub-entegrasyon' ) . '</p>';
		}
		echo '<div class="hub-offer__tabs">';
		$first = true;
		foreach ( self::channels() as $channel => $label ) {
			echo '<button type="button" class="hub-offer__tab' . ( $first ? ' is-on' : '' ) . '" data-hub-tab="' . esc_attr( $channel ) . '">' . esc_html( $label ) . '</button>';
			$first = false;
		}
		echo '</div>';
		$first = true;
		foreach ( self::channels() as $channel => $label ) {
			echo '<section class="hub-offer__pane' . ( $first ? ' is-on' : '' ) . '" data-hub-pane="' . esc_attr( $channel ) . '">';
			self::pane( $post->ID, $channel, $label, isset( $maps[ $channel ] ) ? $maps[ $channel ] : null, self::channel_row( $listing, $channel ) );
			echo '</section>';
			$first = false;
		}
		echo '</div>';
	}

	/**
	 * @param int                              $product_id Product id.
	 * @param string                           $channel    Channel id.
	 * @param string                           $label      Label.
	 * @param array{id:string,label:string}|null $map      Category map.
	 * @param array<string,mixed>              $row        Saved row.
	 */
	private static function pane( $product_id, $channel, $label, $map, $row ) {
		echo '<header class="hub-offer__head"><strong>' . esc_html( $label ) . '</strong>';
		if ( '' !== $row['status'] ) {
			echo '<span class="hub-offer__status is-' . esc_attr( $row['status'] ) . '">' . esc_html( self::status_label( $row['status'] ) ) . '</span>';
		}
		echo '</header>';
		if ( '' !== $row['batch'] ) {
			echo '<p class="hub-offer__meta">' . esc_html( sprintf( __( 'Görev %s', 'hub-entegrasyon' ), $row['batch'] ) ) . '</p>';
		}
		if ( '' !== $row['remote'] ) {
			echo '<p class="hub-offer__meta">' . esc_html( $row['remote'] ) . '</p>';
		}
		if ( '' !== $row['error'] ) {
			echo '<p class="hub-offer__warn">' . esc_html( $row['error'] ) . '</p>';
		}
		if ( ! $map ) {
			echo '<p class="hub-offer__warn">' . esc_html__( 'Önce Katalog’da eşleştirin. Eşleşme yoksa bu kanal gönderilmez.', 'hub-entegrasyon' ) . '</p>';
			return;
		}
		echo '<p class="hub-offer__meta">' . esc_html( $map['label'] ) . '</p>';
		if ( ! Hub_Settings::is_enabled( $channel ) ) {
			echo '<p class="hub-offer__warn">' . esc_html__( 'Kanal panelde kapalı. Alanlar kayıt olur, gönderim yapılmaz.', 'hub-entegrasyon' ) . '</p>';
		}
		self::extra_fields( $channel, $row );
		if ( 'shopier' === $channel ) {
			echo '<p class="hub-offer__meta">' . esc_html__( 'Shopier kategori özelliği sormaz. En fazla iki varyasyon özelliği ve beş https görsel gider.', 'hub-entegrasyon' ) . '</p>';
			echo '<label class="hub-offer__check"><input type="checkbox" name="hub_send[' . esc_attr( $channel ) . ']" value="yes" /> ' . esc_html__( 'Bu kanala gönder', 'hub-entegrasyon' ) . '</label>';
			echo '<label class="hub-offer__check"><input type="checkbox" name="hub_update[' . esc_attr( $channel ) . ']" value="yes" /> ' . esc_html__( 'İçeriği güncelle', 'hub-entegrasyon' ) . '</label>';
			return;
		}
		$schema = Hub_Settings::is_enabled( $channel ) ? Hub_Catalog_Attrs::schema( $channel, $map['id'] ) : array();
		if ( is_wp_error( $schema ) ) {
			echo '<p class="hub-offer__warn">' . esc_html( $schema->get_error_message() ) . '</p>';
			$schema = array();
		}
		$product = wc_get_product( $product_id );
		$simple  = ! $product || ! $product->is_type( 'variable' );
		echo '<div class="hub-offer__grid">';
		foreach ( $schema as $attr ) {
			if ( empty( $attr['required'] ) ) {
				continue;
			}
			if ( ! $simple && ! empty( $attr['variant'] ) ) {
				continue;
			}
			self::attr_input( 'hub_attr[' . $channel . '][' . $attr['id'] . ']', $attr, isset( $row['attrs'][ $attr['id'] ] ) ? $row['attrs'][ $attr['id'] ] : array() );
		}
		echo '</div>';
		if ( ! $simple ) {
			echo '<p class="hub-offer__meta">' . esc_html__( 'Varyant özelliği her varyasyon satırında sorulur. Ana ürün kodu üst üründen gider.', 'hub-entegrasyon' ) . '</p>';
		}
		echo '<p class="hub-offer__actions">';
		echo '<button type="button" class="button hub-attr-refresh" data-channel="' . esc_attr( $channel ) . '" data-remote="' . esc_attr( $map['id'] ) . '">' . esc_html__( 'Özellikleri yenile', 'hub-entegrasyon' ) . '</button>';
		echo '</p>';
		echo '<label class="hub-offer__check"><input type="checkbox" name="hub_send[' . esc_attr( $channel ) . ']" value="yes" /> ' . esc_html__( 'Bu kanala gönder', 'hub-entegrasyon' ) . '</label>';
		if ( Hub_Product_Push::can_update( $channel ) ) {
			echo '<label class="hub-offer__check"><input type="checkbox" name="hub_update[' . esc_attr( $channel ) . ']" value="yes" /> ' . esc_html__( 'İçeriği güncelle', 'hub-entegrasyon' ) . '</label>';
		} elseif ( 'idefix' === $channel ) {
			echo '<p class="hub-offer__meta">' . esc_html__( 'idefix ürün içeriği API ile güncellenmez. Açılıştan sonra yalnızca stok ve fiyat gider.', 'hub-entegrasyon' ) . '</p>';
		} else {
			echo '<p class="hub-offer__meta">' . esc_html__( 'Hepsiburada sonucu hemen yayın değildir. Onay durumu bu kutuda güncellenir. Fiyat ve stok mevcut kuyrukta kalır.', 'hub-entegrasyon' ) . '</p>';
		}
	}

	/**
	 * @param string              $channel Channel id.
	 * @param array<string,mixed> $row     Saved row.
	 */
	private static function extra_fields( $channel, $row ) {
		echo '<div class="hub-offer__grid">';
		self::text_field( 'hub_listing[' . $channel . '][main_id]', __( 'Ana ürün kodu', 'hub-entegrasyon' ), $row['main_id'], __( 'Boşsa üst ürünün stok kodu kullanılır.', 'hub-entegrasyon' ) );
		if ( 'trendyol' === $channel || 'idefix' === $channel ) {
			echo '<label class="hub-offer__field"><span>' . esc_html__( 'Marka', 'hub-entegrasyon' ) . '</span>';
			echo '<span class="hub-offer__brand"><input type="text" class="hub-offer__input hub-brand-q" placeholder="' . esc_attr__( 'Marka ara', 'hub-entegrasyon' ) . '" />';
			echo '<button type="button" class="button hub-brand-find" data-channel="' . esc_attr( $channel ) . '">' . esc_html__( 'Ara', 'hub-entegrasyon' ) . '</button></span>';
			echo '<input type="text" class="hub-offer__input hub-brand-id" name="hub_listing[' . esc_attr( $channel ) . '][brand_id]" value="' . esc_attr( $row['brand_id'] ) . '" placeholder="' . esc_attr__( 'Marka kimliği', 'hub-entegrasyon' ) . '" />';
			echo '<span class="hub-offer__hint hub-brand-hint"></span></label>';
		}
		if ( 'ciceksepeti' === $channel ) {
			self::text_field( 'hub_listing[' . $channel . '][barcode]', __( 'Barkod', 'hub-entegrasyon' ), $row['barcode'], __( 'Boşsa stok kodu yazılır. Stok güncellemesi stok koduna gider.', 'hub-entegrasyon' ) );
			self::choice_field(
				'hub_listing[' . $channel . '][delivery_type]',
				__( 'Teslimat tipi', 'hub-entegrasyon' ),
				$row['delivery_type'],
				array(
					'with_cargo'             => __( 'Kargo', 'hub-entegrasyon' ),
					'with_service'           => __( 'Servis', 'hub-entegrasyon' ),
					'with_service_and_cargo' => __( 'Servis ve kargo', 'hub-entegrasyon' ),
				)
			);
			self::choice_field(
				'hub_listing[' . $channel . '][delivery_message]',
				__( 'Teslimat mesajı', 'hub-entegrasyon' ),
				$row['delivery_message'],
				array(
					'gift_cargo_same_day' => __( 'Aynı gün', 'hub-entegrasyon' ),
					'gift_cargo_1_2_days' => __( '1-2 gün', 'hub-entegrasyon' ),
					'gift_cargo_1_3_days' => __( '1-3 gün', 'hub-entegrasyon' ),
					'cicek_service'       => __( 'Çiçek servisi', 'hub-entegrasyon' ),
				)
			);
		}
		if ( 'n11' === $channel ) {
			self::text_field( 'hub_listing[' . $channel . '][template]', __( 'Kargo şablonu', 'hub-entegrasyon' ), $row['template'], __( 'n11 panelindeki kargo şablonu adı.', 'hub-entegrasyon' ) );
			self::text_field( 'hub_listing[' . $channel . '][preparing]', __( 'Hazırlık günü', 'hub-entegrasyon' ), $row['preparing'], '' );
		}
		if ( 'idefix' === $channel ) {
			self::text_field( 'hub_listing[' . $channel . '][desi]', __( 'Desi', 'hub-entegrasyon' ), $row['desi'], '' );
			self::text_field( 'hub_listing[' . $channel . '][cargo_id]', __( 'Kargo firması', 'hub-entegrasyon' ), $row['cargo_id'], __( 'idefix kargo firması kimliği.', 'hub-entegrasyon' ) );
			self::text_field( 'hub_listing[' . $channel . '][ship_address]', __( 'Sevkiyat adresi', 'hub-entegrasyon' ), $row['ship_address'], __( 'idefix sevkiyat adres kimliği.', 'hub-entegrasyon' ) );
			self::text_field( 'hub_listing[' . $channel . '][return_address]', __( 'İade adresi', 'hub-entegrasyon' ), $row['return_address'], __( 'idefix iade adres kimliği.', 'hub-entegrasyon' ) );
			self::text_field( 'hub_listing[' . $channel . '][duration]', __( 'Teslim süresi (gün)', 'hub-entegrasyon' ), $row['duration'], __( 'Boşsa kanal ayarındaki süre kullanılır.', 'hub-entegrasyon' ) );
		}
		if ( 'trendyol' === $channel ) {
			self::text_field( 'hub_listing[' . $channel . '][desi]', __( 'Desi', 'hub-entegrasyon' ), $row['desi'], '' );
			echo '<p class="hub-offer__meta">' . esc_html__( 'Trendyol barkodu stok kodudur. Stok güncellemesi bu barkoda gider.', 'hub-entegrasyon' ) . '</p>';
		}
		if ( 'hepsiburada' === $channel ) {
			self::text_field( 'hub_listing[' . $channel . '][barcode]', __( 'Barkod', 'hub-entegrasyon' ), $row['barcode'], __( 'Boşsa stok kodu yazılır. Stok güncellemesi stok koduna gider.', 'hub-entegrasyon' ) );
		}
		if ( 'shopier' === $channel ) {
			self::text_field( 'hub_listing[' . $channel . '][shopier_id]', __( 'Shopier ürün kimliği', 'hub-entegrasyon' ), $row['shopier_id'], __( 'Doluysa yeni ürün açılmaz, bu kayıt güncellenir.', 'hub-entegrasyon' ) );
			self::choice_field(
				'hub_listing[' . $channel . '][shopier_type]',
				__( 'Ürün tipi', 'hub-entegrasyon' ),
				$row['shopier_type'],
				array(
					'physical' => __( 'Fiziksel', 'hub-entegrasyon' ),
					'digital'  => __( 'Dijital', 'hub-entegrasyon' ),
				)
			);
			self::choice_field(
				'hub_listing[' . $channel . '][shopier_payer]',
				__( 'Kargo ödemesi', 'hub-entegrasyon' ),
				$row['shopier_payer'],
				array(
					'sellerPays' => __( 'Satıcı öder', 'hub-entegrasyon' ),
					'buyerPays'  => __( 'Alıcı öder', 'hub-entegrasyon' ),
				)
			);
			self::text_field( 'hub_listing[' . $channel . '][shopier_days]', __( 'Kargoya veriliş (gün)', 'hub-entegrasyon' ), $row['shopier_days'], __( '1 ile 3 arası.', 'hub-entegrasyon' ) );
		}
		echo '</div>';
	}

	/**
	 * Variation attributes.
	 *
	 * @param int     $loop           Loop index.
	 * @param array   $variation_data Variation data.
	 * @param WP_Post $variation      Variation post.
	 */
	public static function variation_fields( $loop, $variation_data, $variation ) {
		unset( $variation_data );
		$parent = (int) wp_get_post_parent_id( $variation->ID );
		$maps   = $parent ? Hub_Catalog::product_maps( $parent ) : array();
		$saved  = self::variation_row( $variation->ID );
		echo '<div class="hub-offer hub-offer--var"><p class="hub-offer__meta">' . esc_html__( 'Pazaryeri varyant alanları', 'hub-entegrasyon' ) . '</p>';
		echo '<label class="hub-offer__field"><span>' . esc_html__( 'Çiçeksepeti barkodu', 'hub-entegrasyon' ) . '</span>';
		echo '<input type="text" name="hub_var_barcode[' . esc_attr( (string) $loop ) . ']" value="' . esc_attr( $saved['barcode'] ) . '" /></label>';
		foreach ( self::channels() as $channel => $label ) {
			if ( ! isset( $maps[ $channel ] ) || ! Hub_Settings::is_enabled( $channel ) ) {
				continue;
			}
			$schema = Hub_Catalog_Attrs::schema( $channel, $maps[ $channel ]['id'] );
			if ( is_wp_error( $schema ) ) {
				continue;
			}
			$shown = false;
			foreach ( $schema as $attr ) {
				if ( empty( $attr['required'] ) || empty( $attr['variant'] ) ) {
					continue;
				}
				if ( ! $shown ) {
					echo '<p class="hub-offer__meta">' . esc_html( $label ) . '</p><div class="hub-offer__grid">';
					$shown = true;
				}
				$slot = isset( $saved['channels'][ $channel ][ $attr['id'] ] ) ? $saved['channels'][ $channel ][ $attr['id'] ] : array();
				self::attr_input( 'hub_var[' . $loop . '][' . $channel . '][' . $attr['id'] . ']', $attr, $slot );
			}
			if ( $shown ) {
				echo '</div>';
			}
		}
		echo '</div>';
	}

	/**
	 * @param int $post_id Product id.
	 */
	public static function save( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['hub_product_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hub_product_box_nonce'] ) ), 'hub_product_box' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$prev    = self::listing( $post_id );
		$posted  = isset( $_POST['hub_listing'] ) && is_array( $_POST['hub_listing'] ) ? wp_unslash( $_POST['hub_listing'] ) : array();
		$attrs   = isset( $_POST['hub_attr'] ) && is_array( $_POST['hub_attr'] ) ? wp_unslash( $_POST['hub_attr'] ) : array();
		$listing = array();
		foreach ( self::channels() as $channel => $label ) {
			unset( $label );
			$old  = self::channel_row( $prev, $channel );
			$in   = isset( $posted[ $channel ] ) && is_array( $posted[ $channel ] ) ? $posted[ $channel ] : array();
			$row  = $old;
			$row['brand_id']         = isset( $in['brand_id'] ) ? sanitize_text_field( $in['brand_id'] ) : $old['brand_id'];
			$row['main_id']          = isset( $in['main_id'] ) ? sanitize_text_field( $in['main_id'] ) : $old['main_id'];
			$row['barcode']          = isset( $in['barcode'] ) ? sanitize_text_field( $in['barcode'] ) : $old['barcode'];
			$row['template']         = isset( $in['template'] ) ? sanitize_text_field( $in['template'] ) : $old['template'];
			$row['preparing']        = isset( $in['preparing'] ) ? sanitize_text_field( $in['preparing'] ) : $old['preparing'];
			$row['delivery_type']    = isset( $in['delivery_type'] ) ? sanitize_text_field( $in['delivery_type'] ) : $old['delivery_type'];
			$row['delivery_message'] = isset( $in['delivery_message'] ) ? sanitize_text_field( $in['delivery_message'] ) : $old['delivery_message'];
			$row['desi']             = isset( $in['desi'] ) ? sanitize_text_field( $in['desi'] ) : $old['desi'];
			$row['cargo_id']         = isset( $in['cargo_id'] ) ? sanitize_text_field( $in['cargo_id'] ) : $old['cargo_id'];
			$row['ship_address']     = isset( $in['ship_address'] ) ? sanitize_text_field( $in['ship_address'] ) : $old['ship_address'];
			$row['return_address']   = isset( $in['return_address'] ) ? sanitize_text_field( $in['return_address'] ) : $old['return_address'];
			$row['duration']         = isset( $in['duration'] ) ? sanitize_text_field( $in['duration'] ) : $old['duration'];
			$row['shopier_id']       = isset( $in['shopier_id'] ) ? sanitize_text_field( $in['shopier_id'] ) : $old['shopier_id'];
			$row['shopier_type']     = isset( $in['shopier_type'] ) ? sanitize_text_field( $in['shopier_type'] ) : $old['shopier_type'];
			$row['shopier_payer']    = isset( $in['shopier_payer'] ) ? sanitize_text_field( $in['shopier_payer'] ) : $old['shopier_payer'];
			$row['shopier_days']     = isset( $in['shopier_days'] ) ? sanitize_text_field( $in['shopier_days'] ) : $old['shopier_days'];
			$row['attrs']            = isset( $attrs[ $channel ] ) && is_array( $attrs[ $channel ] ) ? self::clean_attrs( $attrs[ $channel ] ) : $old['attrs'];
			$listing[ $channel ]     = $row;
		}
		update_post_meta( $post_id, '_hub_listing', $listing );
		self::$queue_id = (int) $post_id;
	}

	/**
	 * @param int $variation_id Variation id.
	 * @param int $loop         Loop index.
	 */
	public static function save_variation( $variation_id, $loop ) {
		if ( ! current_user_can( 'edit_post', $variation_id ) ) {
			return;
		}
		if ( ! isset( $_POST['hub_var'] ) && ! isset( $_POST['hub_var_barcode'] ) ) {
			return;
		}
		$existing = self::variation_row( $variation_id );
		$barcode  = isset( $_POST['hub_var_barcode'][ $loop ] ) ? sanitize_text_field( wp_unslash( $_POST['hub_var_barcode'][ $loop ] ) ) : $existing['barcode'];
		$channels = $existing['channels'];
		$posted   = isset( $_POST['hub_var'][ $loop ] ) && is_array( $_POST['hub_var'][ $loop ] ) ? wp_unslash( $_POST['hub_var'][ $loop ] ) : array();
		foreach ( $posted as $channel => $attrs ) {
			$channel = sanitize_key( $channel );
			if ( ! isset( self::channels()[ $channel ] ) || ! is_array( $attrs ) ) {
				continue;
			}
			$channels[ $channel ] = self::clean_attrs( $attrs );
		}
		update_post_meta(
			$variation_id,
			'_hub_listing_var',
			array(
				'barcode'  => $barcode,
				'channels' => $channels,
			)
		);
	}

	/**
	 * Queue after the variation rows are stored.
	 */
	public static function queue_saved() {
		if ( ! self::$queue_id ) {
			return;
		}
		$id = self::$queue_id;
		self::$queue_id = 0;
		Hub_Product_Push::consider( $id );
	}

	/**
	 * Brand search.
	 */
	public static function ajax_brands() {
		check_ajax_referer( 'hub_product_box', 'nonce' );
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
		$query   = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$rows    = Hub_Catalog_Attrs::brands( $channel, $query );
		if ( is_wp_error( $rows ) ) {
			wp_send_json_error( array( 'message' => $rows->get_error_message() ) );
		}
		wp_send_json_success( array( 'brands' => $rows ) );
	}

	/**
	 * Forget a cached schema.
	 */
	public static function ajax_refresh() {
		check_ajax_referer( 'hub_product_box', 'nonce' );
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( $_POST['channel'] ) ) : '';
		$remote  = isset( $_POST['remote'] ) ? sanitize_text_field( wp_unslash( $_POST['remote'] ) ) : '';
		Hub_Catalog_Attrs::forget( $channel, $remote );
		wp_send_json_success();
	}

	/**
	 * @param array<string,mixed> $attrs Posted attrs.
	 * @return array<string,array{value:string,custom:string}>
	 */
	private static function clean_attrs( $attrs ) {
		$out = array();
		foreach ( $attrs as $id => $slot ) {
			if ( ! is_array( $slot ) ) {
				continue;
			}
			$out[ sanitize_text_field( (string) $id ) ] = array(
				'value'  => isset( $slot['value'] ) ? sanitize_text_field( $slot['value'] ) : '',
				'custom' => isset( $slot['custom'] ) ? sanitize_text_field( $slot['custom'] ) : '',
			);
		}
		return $out;
	}

	/**
	 * @param string              $name  Field prefix.
	 * @param array<string,mixed> $attr  Attribute.
	 * @param array<string,mixed> $slot  Saved value.
	 */
	private static function attr_input( $name, $attr, $slot ) {
		$value  = isset( $slot['value'] ) ? (string) $slot['value'] : '';
		$custom = isset( $slot['custom'] ) ? (string) $slot['custom'] : '';
		echo '<label class="hub-offer__field"><span>' . esc_html( $attr['name'] ) . '</span>';
		if ( ! empty( $attr['allowCustom'] ) ) {
			echo '<input type="text" name="' . esc_attr( $name ) . '[custom]" value="' . esc_attr( $custom ) . '" />';
		} elseif ( count( $attr['values'] ) > 250 ) {
			echo '<input type="text" name="' . esc_attr( $name ) . '[value]" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'Değer kimliği', 'hub-entegrasyon' ) . '" />';
		} else {
			echo '<select name="' . esc_attr( $name ) . '[value]"><option value="">' . esc_html__( 'Seçin', 'hub-entegrasyon' ) . '</option>';
			foreach ( $attr['values'] as $option ) {
				echo '<option value="' . esc_attr( $option['id'] ) . '" ' . selected( $value, (string) $option['id'], false ) . '>' . esc_html( $option['name'] ) . '</option>';
			}
			echo '</select>';
		}
		echo '</label>';
	}

	/**
	 * @param string $name  Input name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $hint  Hint.
	 */
	private static function text_field( $name, $label, $value, $hint ) {
		echo '<label class="hub-offer__field"><span>' . esc_html( $label ) . '</span>';
		echo '<input type="text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
		if ( '' !== $hint ) {
			echo '<span class="hub-offer__hint">' . esc_html( $hint ) . '</span>';
		}
		echo '</label>';
	}

	/**
	 * @param string              $name    Input name.
	 * @param string              $label   Label.
	 * @param string              $value   Value.
	 * @param array<string,string> $options Options.
	 */
	private static function choice_field( $name, $label, $value, $options ) {
		echo '<label class="hub-offer__field"><span>' . esc_html( $label ) . '</span><select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $key => $text ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $value, $key, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></label>';
	}

	/**
	 * @param float $number Number.
	 * @return string
	 */
	private static function trim_num( $number ) {
		$text = number_format( (float) $number, 2, '.', '' );
		$text = rtrim( rtrim( $text, '0' ), '.' );
		return '' === $text ? '0' : $text;
	}
}
