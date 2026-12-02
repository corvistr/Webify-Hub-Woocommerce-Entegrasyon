<?php
/**
 * Webify Fiyat Ayarlama — bulk category-based price increase / decrease.
 *
 * Permanently updates product prices in the database by category.
 * Keeps a log of every operation for potential rollback.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Price_Adjust
 */
class Hub_Price_Adjust {

	const LOG_OPTION = 'hub_price_adjust_log';

	/**
	 * Hooks.
	 */
	public static function register() {
		if ( ! Hub_Settings::is_enabled( 'fiyat_ayar' ) ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'wp_ajax_hub_price_adjust_run', array( __CLASS__, 'ajax_run' ) );
		add_action( 'wp_ajax_hub_price_adjust_undo', array( __CLASS__, 'ajax_undo' ) );
	}

	/**
	 * @return true|WP_Error|array<string,string>
	 */
	public static function test() {
		$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'count' ) );
		if ( is_wp_error( $cats ) || ! $cats ) {
			return new WP_Error( 'hub_price', __( 'Ürün kategorisi bulunamadı.', 'hub-entegrasyon' ) );
		}
		return array(
			'message' => sprintf( __( '%d kategori mevcut. Fiyat ayarlama hazır.', 'hub-entegrasyon' ), $cats ),
		);
	}

	/**
	 * Register hidden admin page.
	 */
	public static function admin_menu() {
		add_submenu_page(
			'',
			__( 'Webify Fiyat Ayarlama', 'hub-entegrasyon' ),
			'',
			'manage_woocommerce',
			'hub-price-adjust',
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * AJAX — run price adjustment.
	 */
	public static function ajax_run() {
		check_ajax_referer( 'hub_price_adjust', '_nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Yetki yok.', 'hub-entegrasyon' ), 403 );
		}

		$cat_id    = isset( $_POST['cat_id'] ) ? absint( $_POST['cat_id'] ) : 0;
		$direction = isset( $_POST['direction'] ) ? sanitize_text_field( $_POST['direction'] ) : '';
		$mode      = isset( $_POST['mode'] ) ? sanitize_text_field( $_POST['mode'] ) : '';
		$value     = isset( $_POST['value'] ) ? (float) str_replace( ',', '.', $_POST['value'] ) : 0;
		$round     = isset( $_POST['round'] ) ? sanitize_text_field( $_POST['round'] ) : 'none';

		if ( $cat_id < 1 ) {
			wp_send_json_error( __( 'Kategori seçin.', 'hub-entegrasyon' ) );
		}
		if ( ! in_array( $direction, array( 'up', 'down' ), true ) ) {
			wp_send_json_error( __( 'Yön seçin: artır veya azalt.', 'hub-entegrasyon' ) );
		}
		if ( ! in_array( $mode, array( 'percent', 'fixed' ), true ) ) {
			wp_send_json_error( __( 'Tip seçin: % veya TL.', 'hub-entegrasyon' ) );
		}
		if ( $value <= 0 ) {
			wp_send_json_error( __( 'Değer sıfırdan büyük olmalı.', 'hub-entegrasyon' ) );
		}

		$term = get_term( $cat_id, 'product_cat' );
		if ( ! $term || is_wp_error( $term ) ) {
			wp_send_json_error( __( 'Kategori bulunamadı.', 'hub-entegrasyon' ) );
		}

		$product_ids = wc_get_products( array(
			'category' => array( $term->slug ),
			'limit'    => -1,
			'return'   => 'ids',
			'status'   => 'publish',
		) );

		if ( empty( $product_ids ) ) {
			wp_send_json_error( __( 'Bu kategoride ürün yok.', 'hub-entegrasyon' ) );
		}

		$changes  = array();
		$updated  = 0;

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			$ids_to_update = array( $product );

			if ( $product->is_type( 'variable' ) ) {
				$children = $product->get_children();
				foreach ( $children as $child_id ) {
					$var = wc_get_product( $child_id );
					if ( $var ) {
						$ids_to_update[] = $var;
					}
				}
			}

			foreach ( $ids_to_update as $p ) {
				$old_regular = (float) $p->get_regular_price( 'edit' );
				$old_sale    = $p->get_sale_price( 'edit' );
				$has_sale    = '' !== $old_sale && (float) $old_sale > 0;

				if ( $old_regular <= 0 ) {
					continue;
				}

				$new_regular = self::calc( $old_regular, $direction, $mode, $value );
				$new_regular = self::round_price( $new_regular, $round );

				if ( $new_regular <= 0 ) {
					continue; // Never turn a product into a free one.
				}

				$new_sale = '';
				if ( $has_sale ) {
					$new_sale = self::calc( (float) $old_sale, $direction, $mode, $value );
					$new_sale = self::round_price( $new_sale, $round );
					if ( $new_sale >= $new_regular || $new_sale <= 0 ) {
						$new_sale = '';
					}
				}

				$change = array(
					'id'           => $p->get_id(),
					'old_regular'  => $old_regular,
					'old_sale'     => $has_sale ? (float) $old_sale : '',
					'new_regular'  => $new_regular,
					'new_sale'     => $new_sale,
				);
				$changes[] = $change;

				$p->set_regular_price( $new_regular );
				if ( '' !== $new_sale ) {
					$p->set_sale_price( $new_sale );
					$p->set_price( $new_sale );
				} else {
					if ( $has_sale ) {
						$p->set_sale_price( '' );
					}
					$p->set_price( $new_regular );
				}
				$p->save();
				$updated++;
			}
		}

		$log_entry = array(
			'time'      => current_time( 'mysql' ),
			'cat_id'    => $cat_id,
			'cat_name'  => $term->name,
			'direction' => $direction,
			'mode'      => $mode,
			'value'     => $value,
			'round'     => $round,
			'count'     => $updated,
			'changes'   => $changes,
		);
		self::add_log( $log_entry );

		wp_send_json_success( array(
			'message' => sprintf(
				__( '%s kategorisinde %d ürün fiyatı güncellendi.', 'hub-entegrasyon' ),
				$term->name,
				$updated
			),
		) );
	}

	/**
	 * AJAX — undo last operation.
	 */
	public static function ajax_undo() {
		check_ajax_referer( 'hub_price_adjust', '_nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( __( 'Yetki yok.', 'hub-entegrasyon' ), 403 );
		}

		$index = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;
		$logs  = self::get_logs();
		if ( ! isset( $logs[ $index ] ) ) {
			wp_send_json_error( __( 'İşlem bulunamadı.', 'hub-entegrasyon' ) );
		}

		$entry   = $logs[ $index ];
		if ( ! empty( $entry['undone'] ) ) {
			wp_send_json_error( __( 'Bu işlem zaten geri alındı.', 'hub-entegrasyon' ) );
		}
		$reverted = 0;

		foreach ( $entry['changes'] as $change ) {
			$product = wc_get_product( $change['id'] );
			if ( ! $product ) {
				continue;
			}
			$product->set_regular_price( $change['old_regular'] );
			if ( '' !== $change['old_sale'] && $change['old_sale'] > 0 ) {
				$product->set_sale_price( $change['old_sale'] );
				$product->set_price( $change['old_sale'] );
			} else {
				$product->set_sale_price( '' );
				$product->set_price( $change['old_regular'] );
			}
			$product->save();
			$reverted++;
		}

		$logs[ $index ]['undone'] = true;
		update_option( self::LOG_OPTION, wp_json_encode( $logs ), false );

		wp_send_json_success( array(
			'message' => sprintf( __( '%d ürün eski fiyatına döndürüldü.', 'hub-entegrasyon' ), $reverted ),
		) );
	}

	/* ───────── Helpers ───────── */

	/**
	 * @param float  $price Original price.
	 * @param string $direction 'up' or 'down'.
	 * @param string $mode 'percent' or 'fixed'.
	 * @param float  $value Amount.
	 * @return float
	 */
	private static function calc( $price, $direction, $mode, $value ) {
		if ( 'percent' === $mode ) {
			$diff = $price * ( $value / 100 );
		} else {
			$diff = $value;
		}
		$new = 'up' === $direction ? $price + $diff : $price - $diff;
		return max( 0, $new );
	}

	/**
	 * @param float  $price Price.
	 * @param string $round Round mode.
	 * @return float
	 */
	private static function round_price( $price, $round ) {
		switch ( $round ) {
			case 'round_99':
				return floor( $price ) + 0.99;
			case 'round_90':
				return floor( $price ) + 0.90;
			case 'round_int':
				return round( $price );
			default:
				return round( $price, wc_get_price_decimals() );
		}
	}

	/**
	 * @return array
	 */
	private static function get_logs() {
		$raw = get_option( self::LOG_OPTION, '[]' );
		$data = json_decode( $raw, true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * @param array $entry Log entry.
	 */
	private static function add_log( $entry ) {
		$logs = self::get_logs();
		array_unshift( $logs, $entry );
		if ( count( $logs ) > 50 ) {
			$logs = array_slice( $logs, 0, 50 );
		}
		update_option( self::LOG_OPTION, wp_json_encode( $logs ), false );
	}

	/* ───────── Admin Page ───────── */

	public static function render_page() {
		$categories = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'orderby'    => 'name',
		) );
		if ( is_wp_error( $categories ) ) {
			$categories = array();
		}
		$logs = self::get_logs();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Webify Fiyat Ayarlama', 'hub-entegrasyon' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Kategori seçin, yön ve oran belirleyin. Fiyatlar kalıcı olarak güncellenir. Geri almak için geçmiş işlemlerden "Geri Al" butonunu kullanın.', 'hub-entegrasyon' ); ?></p>

			<table class="form-table" id="hub-pa-form">
				<tr>
					<th><?php esc_html_e( 'Kategori', 'hub-entegrasyon' ); ?></th>
					<td>
						<select id="hub-pa-cat">
							<option value=""><?php esc_html_e( 'Kategori seçin', 'hub-entegrasyon' ); ?></option>
							<?php foreach ( $categories as $cat ) : ?>
								<option value="<?php echo esc_attr( $cat->term_id ); ?>"><?php echo esc_html( $cat->name ); ?> (<?php echo esc_html( $cat->count ); ?>)</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'İşlem', 'hub-entegrasyon' ); ?></th>
					<td>
						<label><input type="radio" name="hub_pa_dir" value="up" checked /> <?php esc_html_e( 'Fiyat Artır (Zam)', 'hub-entegrasyon' ); ?></label><br>
						<label><input type="radio" name="hub_pa_dir" value="down" /> <?php esc_html_e( 'Fiyat Düşür (İndirim)', 'hub-entegrasyon' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Tip', 'hub-entegrasyon' ); ?></th>
					<td>
						<label><input type="radio" name="hub_pa_mode" value="percent" checked /> <?php esc_html_e( 'Yüzde (%)', 'hub-entegrasyon' ); ?></label>
						<label style="margin-left:16px"><input type="radio" name="hub_pa_mode" value="fixed" /> <?php esc_html_e( 'Sabit (TL)', 'hub-entegrasyon' ); ?></label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Değer', 'hub-entegrasyon' ); ?></th>
					<td><input type="number" id="hub-pa-value" step="0.01" min="0.01" style="width:120px" /></td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Yuvarlama', 'hub-entegrasyon' ); ?></th>
					<td>
						<select id="hub-pa-round">
							<option value="none"><?php esc_html_e( 'Yuvarlama yok', 'hub-entegrasyon' ); ?></option>
							<option value="round_99"><?php esc_html_e( 'X,99 TL yap', 'hub-entegrasyon' ); ?></option>
							<option value="round_90"><?php esc_html_e( 'X,90 TL yap', 'hub-entegrasyon' ); ?></option>
							<option value="round_int"><?php esc_html_e( 'Tam sayıya yuvarla', 'hub-entegrasyon' ); ?></option>
						</select>
					</td>
				</tr>
			</table>

			<p>
				<button type="button" class="button button-primary button-hero" id="hub-pa-run"><?php esc_html_e( 'Fiyatları Güncelle', 'hub-entegrasyon' ); ?></button>
				<span id="hub-pa-status" style="margin-left:12px;font-weight:600"></span>
			</p>

			<?php if ( ! empty( $logs ) ) : ?>
			<h2 style="margin-top:32px"><?php esc_html_e( 'Geçmiş İşlemler', 'hub-entegrasyon' ); ?></h2>
			<table class="widefat striped" style="max-width:800px">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Tarih', 'hub-entegrasyon' ); ?></th>
						<th><?php esc_html_e( 'Kategori', 'hub-entegrasyon' ); ?></th>
						<th><?php esc_html_e( 'İşlem', 'hub-entegrasyon' ); ?></th>
						<th><?php esc_html_e( 'Ürün', 'hub-entegrasyon' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $logs as $i => $log ) :
					$dir_label  = 'up' === $log['direction'] ? '↑ Artırıldı' : '↓ Düşürüldü';
					$mode_label = 'percent' === $log['mode'] ? '%' . $log['value'] : $log['value'] . ' TL';
					$undone     = ! empty( $log['undone'] );
				?>
					<tr<?php echo $undone ? ' style="opacity:.5"' : ''; ?>>
						<td><?php echo esc_html( $log['time'] ); ?></td>
						<td><?php echo esc_html( $log['cat_name'] ); ?></td>
						<td><?php echo esc_html( $dir_label . ' ' . $mode_label ); ?></td>
						<td><?php echo esc_html( $log['count'] ); ?></td>
						<td>
							<?php if ( ! $undone ) : ?>
								<button type="button" class="button hub-pa-undo" data-index="<?php echo esc_attr( $i ); ?>"><?php esc_html_e( 'Geri Al', 'hub-entegrasyon' ); ?></button>
							<?php else : ?>
								<em><?php esc_html_e( 'Geri alındı', 'hub-entegrasyon' ); ?></em>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>

		<script>
		(function(){
			var nonce   = <?php echo wp_json_encode( wp_create_nonce( 'hub_price_adjust' ) ); ?>;
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var stat    = document.getElementById('hub-pa-status');

			document.getElementById('hub-pa-run').addEventListener('click', function(){
				var cat = document.getElementById('hub-pa-cat').value;
				var dir = document.querySelector('input[name="hub_pa_dir"]:checked');
				var mode = document.querySelector('input[name="hub_pa_mode"]:checked');
				var val = document.getElementById('hub-pa-value').value;
				var round = document.getElementById('hub-pa-round').value;

				if (!cat){ stat.textContent='Kategori seçin'; return; }
				if (!val || parseFloat(val)<=0){ stat.textContent='Değer girin'; return; }

				if (!confirm('Bu kategorideki TÜM ürün fiyatları kalıcı olarak değişecek. Devam?')) return;

				stat.textContent = 'Güncelleniyor…';
				this.disabled = true;
				var btn = this;

				var fd = new FormData();
				fd.append('action','hub_price_adjust_run');
				fd.append('_nonce', nonce);
				fd.append('cat_id', cat);
				fd.append('direction', dir ? dir.value : 'up');
				fd.append('mode', mode ? mode.value : 'percent');
				fd.append('value', val);
				fd.append('round', round);

				fetch(ajaxUrl,{method:'POST',body:fd,credentials:'same-origin'})
					.then(function(r){return r.json()})
					.then(function(d){
						stat.textContent = d.success ? '✓ ' + d.data.message : '✗ ' + (d.data || 'Hata');
						btn.disabled = false;
						if (d.success) setTimeout(function(){ location.reload(); }, 1500);
					})
					.catch(function(){ stat.textContent='Bağlantı hatası'; btn.disabled=false; });
			});

			document.querySelectorAll('.hub-pa-undo').forEach(function(btn){
				btn.addEventListener('click', function(){
					if (!confirm('Bu işlem geri alınacak ve ürünler eski fiyatına dönecek. Devam?')) return;
					var idx = this.getAttribute('data-index');
					this.disabled = true;
					this.textContent = 'Geri alınıyor…';
					var el = this;

					var fd = new FormData();
					fd.append('action','hub_price_adjust_undo');
					fd.append('_nonce', nonce);
					fd.append('index', idx);

					fetch(ajaxUrl,{method:'POST',body:fd,credentials:'same-origin'})
						.then(function(r){return r.json()})
						.then(function(d){
							if (d.success) {
								el.textContent = '✓ ' + d.data.message;
								setTimeout(function(){ location.reload(); }, 1000);
							} else {
								el.textContent = d.data || 'Hata';
								el.disabled = false;
							}
						})
						.catch(function(){ el.textContent='Hata'; el.disabled=false; });
				});
			});
		})();
		</script>
		<?php
	}
}
