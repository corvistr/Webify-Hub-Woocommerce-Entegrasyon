<?php
/**
 * Marketplace product create, approval poll, and content update.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Product_Push
 */
class Hub_Product_Push {

	/**
	 * Channels whose content can be updated after create.
	 *
	 * @param string $channel Channel id.
	 * @return bool
	 */
	public static function can_update( $channel ) {
		return in_array( $channel, array( 'trendyol', 'n11', 'ciceksepeti', 'shopier' ), true );
	}

	/**
	 * WooCommerce tax percent. The rate is not snapped.
	 *
	 * @param WC_Product $product Product.
	 * @return float
	 */
	public static function vat_rate( $product ) {
		if ( ! $product || 'taxable' !== $product->get_tax_status() || ! class_exists( 'WC_Tax' ) ) {
			return 0.0;
		}
		$rates = WC_Tax::get_base_tax_rates( $product->get_tax_class() );
		if ( ! $rates ) {
			$rates = WC_Tax::get_rates( $product->get_tax_class() );
		}
		if ( ! $rates ) {
			return 0.0;
		}
		$first = reset( $rates );
		return is_array( $first ) && isset( $first['rate'] ) ? (float) $first['rate'] : 0.0;
	}

	/**
	 * Integer VAT when the rate has no fraction.
	 *
	 * @param float $rate Rate.
	 * @return int|null
	 */
	public static function vat_int( $rate ) {
		$int = (int) $rate;
		if ( abs( (float) $rate - $int ) > 0.001 ) {
			return null;
		}
		return $int;
	}

	/**
	 * Queue complete channels from the product save.
	 *
	 * @param int $product_id Product id.
	 */
	public static function consider( $product_id ) {
		if ( empty( $_POST['hub_product_box_nonce'] ) ) {
			return;
		}
		$send   = isset( $_POST['hub_send'] ) && is_array( $_POST['hub_send'] ) ? wp_unslash( $_POST['hub_send'] ) : array();
		$update = isset( $_POST['hub_update'] ) && is_array( $_POST['hub_update'] ) ? wp_unslash( $_POST['hub_update'] ) : array();
		foreach ( Hub_Product_Box::channels() as $channel => $label ) {
			unset( $label );
			$do_send   = ! empty( $send[ $channel ] );
			$do_update = ! empty( $update[ $channel ] );
			if ( ! $do_send && ! $do_update ) {
				continue;
			}
			if ( $do_update && 'idefix' === $channel ) {
				self::write_status( $product_id, $channel, 'fail', null, __( 'idefix ürün içeriği API ile güncellenmez. Stok ve fiyat mevcut kuyrukta kalır.', 'hub-entegrasyon' ) );
				if ( ! $do_send ) {
					continue;
				}
			}
			$missing = self::missing( $product_id, $channel );
			if ( $missing ) {
				self::write_status( $product_id, $channel, 'fail', null, sprintf( __( 'Eksik: %s', 'hub-entegrasyon' ), implode( ', ', $missing ) ) );
				continue;
			}
			$row    = Hub_Product_Box::channel_row( Hub_Product_Box::listing( $product_id ), $channel );
			$action = 'create';
			if ( $do_update && ! $do_send ) {
				if ( ! self::can_update( $channel ) ) {
					continue;
				}
				if ( 'ok' !== $row['status'] ) {
					self::write_status( $product_id, $channel, 'fail', null, __( 'İçerik güncellemesi için önce ürün açılmalı.', 'hub-entegrasyon' ) );
					continue;
				}
				$action = 'update';
			}
			self::write_status( $product_id, $channel, 'queued', $row['batch'], '' );
			self::enqueue( $product_id, $channel, $action );
		}
		self::schedule();
	}

	/**
	 * Send queued jobs and poll open tasks.
	 */
	public static function cron() {
		$jobs = get_option( 'hub_product_jobs', array() );
		if ( ! is_array( $jobs ) || ! $jobs ) {
			return;
		}
		$batch = array_slice( $jobs, 0, 6, true );
		$left  = array();
		foreach ( $batch as $key => $job ) {
			if ( self::run_job( $job ) ) {
				$left[ $key ] = $job;
			}
		}
		// Jobs added while these ran (status polls, for example) must survive.
		wp_cache_delete( 'hub_product_jobs', 'options' );
		$now = get_option( 'hub_product_jobs', array() );
		$now = is_array( $now ) ? $now : array();
		foreach ( $batch as $key => $job ) {
			if ( isset( $now[ $key ] ) && $now[ $key ] === $job ) {
				unset( $now[ $key ] );
			}
		}
		foreach ( $left as $key => $job ) {
			if ( is_int( $key ) ) {
				$now[] = $job;
			} elseif ( ! isset( $now[ $key ] ) ) {
				$now[ $key ] = $job;
			}
		}
		update_option( 'hub_product_jobs', is_int( key( $batch ) ) ? array_values( $now ) : $now, false );
	}

	/**
	 * @param array<string,mixed> $job Job.
	 * @return bool True when the job should stay queued.
	 */
	private static function run_job( $job ) {
		$product_id = isset( $job['product'] ) ? (int) $job['product'] : 0;
		$channel    = isset( $job['channel'] ) ? (string) $job['channel'] : '';
		$action     = isset( $job['action'] ) ? (string) $job['action'] : '';
		if ( ! $product_id || ! isset( Hub_Product_Box::channels()[ $channel ] ) ) {
			return false;
		}
		if ( 'poll' === $action ) {
			return self::poll( $product_id, $channel );
		}
		$sent = self::send( $product_id, $channel, $action );
		if ( is_wp_error( $sent ) ) {
			self::write_status( $product_id, $channel, 'fail', null, $sent->get_error_message() );
			return false;
		}
		$batch = isset( $sent['batch'] ) ? (string) $sent['batch'] : '';
		if ( '' === $batch ) {
			self::write_status( $product_id, $channel, 'ok', '', '' );
			return false;
		}
		self::write_status( $product_id, $channel, 'pending', $batch, '' );
		self::enqueue( $product_id, $channel, 'poll' );
		return false;
	}

	/**
	 * @param int    $product_id Product id.
	 * @param string $channel    Channel id.
	 * @param string $action     create or update.
	 * @return array|WP_Error
	 */
	private static function send( $product_id, $channel, $action ) {
		if ( 'shopier' === $channel ) {
			return self::send_shopier( $product_id, $action );
		}
		$items = self::build( $product_id, $channel, $action );
		if ( is_wp_error( $items ) ) {
			return $items;
		}
		if ( ! $items ) {
			return new WP_Error( 'hub_offer', __( 'Gönderilecek satır yok.', 'hub-entegrasyon' ) );
		}
		$settings = Hub_Settings::get( $channel );
		if ( 'trendyol' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-trendyol.php';
			return 'update' === $action ? Hub_API_Trendyol::update_content( $settings, $items ) : Hub_API_Trendyol::create_products( $settings, $items );
		}
		if ( 'n11' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-n11.php';
			return 'update' === $action ? Hub_API_N11::update_products( $settings, $items ) : Hub_API_N11::create_products( $settings, $items );
		}
		if ( 'idefix' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-idefix.php';
			return Hub_API_Idefix::create_products( $settings, $items );
		}
		if ( 'ciceksepeti' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-ciceksepeti.php';
			return 'update' === $action ? Hub_API_Ciceksepeti::update_products( $settings, $items ) : Hub_API_Ciceksepeti::create_products( $settings, $items );
		}
		if ( 'hepsiburada' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-hepsiburada.php';
			return Hub_API_Hepsiburada::import_products( $settings, $items );
		}
		return new WP_Error( 'hub_offer', __( 'Kanal yok.', 'hub-entegrasyon' ) );
	}

	/**
	 * @param int    $product_id Product id.
	 * @param string $channel    Channel id.
	 * @return bool True while the task is still open.
	 */
	private static function poll( $product_id, $channel ) {
		$row   = Hub_Product_Box::channel_row( Hub_Product_Box::listing( $product_id ), $channel );
		$batch = (string) $row['batch'];
		if ( '' === $batch ) {
			self::write_status( $product_id, $channel, 'fail', '', __( 'Görev kimliği yok.', 'hub-entegrasyon' ) );
			return false;
		}
		$settings = Hub_Settings::get( $channel );
		if ( 'trendyol' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-trendyol.php';
			$data = Hub_API_Trendyol::batch_result( $settings, $batch );
		} elseif ( 'n11' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-n11.php';
			$data = Hub_API_N11::task_detail( $settings, $batch );
		} elseif ( 'idefix' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-idefix.php';
			$data = Hub_API_Idefix::batch_result( $settings, $batch );
		} elseif ( 'ciceksepeti' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-ciceksepeti.php';
			$data = Hub_API_Ciceksepeti::batch_status( $settings, $batch );
		} elseif ( 'hepsiburada' === $channel ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-hepsiburada.php';
			$data = Hub_API_Hepsiburada::import_status( $settings, $batch );
		} else {
			return false;
		}
		if ( is_wp_error( $data ) ) {
			self::write_status( $product_id, $channel, 'pending', $batch, $data->get_error_message() );
			return true;
		}
		$state = self::interpret( $channel, is_array( $data ) ? $data : array() );
		self::write_status( $product_id, $channel, $state['status'], $batch, $state['error'], $state['remote'] );
		return 'pending' === $state['status'];
	}

	/**
	 * @param string              $channel Channel id.
	 * @param array<string,mixed> $data    Status payload.
	 * @return array{status:string,error:string,remote:string}
	 */
	private static function interpret( $channel, $data ) {
		if ( 'trendyol' === $channel ) {
			$status = isset( $data['status'] ) ? (string) $data['status'] : '';
			if ( 'COMPLETED' !== $status ) {
				return array( 'status' => 'pending', 'error' => '', 'remote' => $status );
			}
			return self::item_result( isset( $data['items'] ) ? $data['items'] : array(), array( 'SUCCESS' ), array( 'FAILED' ) );
		}
		if ( 'n11' === $channel ) {
			$status = isset( $data['status'] ) ? (string) $data['status'] : '';
			if ( 'REJECT' === $status ) {
				$reason = isset( $data['reasons'][0] ) ? (string) $data['reasons'][0] : __( 'n11 görevi reddedildi.', 'hub-entegrasyon' );
				return array( 'status' => 'fail', 'error' => $reason, 'remote' => $status );
			}
			if ( 'PROCESSED' !== $status ) {
				return array( 'status' => 'pending', 'error' => '', 'remote' => $status );
			}
			$content = isset( $data['skus']['content'] ) && is_array( $data['skus']['content'] ) ? $data['skus']['content'] : array();
			return self::item_result( $content, array( 'SUCCESS' ), array( 'FAIL', 'FAILED' ) );
		}
		if ( 'hepsiburada' === $channel ) {
			return self::hb_result( $data );
		}
		$items = array();
		foreach ( array( 'items', 'products', 'batchRequestResult' ) as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$items = $data[ $key ];
				break;
			}
		}
		if ( ! $items ) {
			return array( 'status' => 'pending', 'error' => '', 'remote' => '' );
		}
		return self::item_result( $items, array( 'SUCCESS', 'APPROVED', 'MATCHED', 'READY' ), array( 'FAILED', 'FAIL', 'DECLINE', 'DECLINED', 'REJECTED' ) );
	}

	/**
	 * @param array<int,mixed>  $items   Rows.
	 * @param array<int,string> $ok_set  Success statuses.
	 * @param array<int,string> $bad_set Failure statuses.
	 * @return array{status:string,error:string,remote:string}
	 */
	private static function item_result( $items, $ok_set, $bad_set ) {
		$fail    = array();
		$waiting = false;
		$remote  = '';
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$status = '';
			foreach ( array( 'status', 'itemStatus', 'productStatus', 'importStatus' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$status = strtoupper( (string) $item[ $key ] );
					break;
				}
			}
			if ( '' === $remote && '' !== $status ) {
				$remote = $status;
			}
			if ( in_array( $status, $bad_set, true ) ) {
				$reason = '';
				if ( isset( $item['failureReasons'][0] ) ) {
					$reason = is_array( $item['failureReasons'][0] ) ? wp_json_encode( $item['failureReasons'][0] ) : (string) $item['failureReasons'][0];
				} elseif ( isset( $item['reasons'][0] ) ) {
					$reason = (string) $item['reasons'][0];
				} elseif ( isset( $item['message'] ) ) {
					$reason = (string) $item['message'];
				}
				$fail[] = '' !== $reason ? $reason : $status;
				continue;
			}
			if ( '' === $status || ! in_array( $status, $ok_set, true ) ) {
				$waiting = true;
			}
		}
		if ( $fail ) {
			return array( 'status' => 'fail', 'error' => implode( ' ', $fail ), 'remote' => $remote );
		}
		if ( $waiting ) {
			return array( 'status' => 'pending', 'error' => '', 'remote' => $remote );
		}
		return array( 'status' => 'ok', 'error' => '', 'remote' => $remote );
	}

	/**
	 * @param array<string,mixed> $data Status payload.
	 * @return array{status:string,error:string,remote:string}
	 */
	private static function hb_result( $data ) {
		$rows = array();
		if ( isset( $data['data'] ) && is_array( $data['data'] ) && isset( $data['data'][0] ) ) {
			$rows = $data['data'];
		} elseif ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
			$rows = $data['items'];
		} elseif ( isset( $data[0] ) ) {
			$rows = $data;
		}
		if ( ! $rows ) {
			return array( 'status' => 'pending', 'error' => __( 'Onay bekliyor.', 'hub-entegrasyon' ), 'remote' => '' );
		}
		$fail   = array();
		$remote = '';
		$live   = true;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$import  = isset( $row['importStatus'] ) ? strtoupper( (string) $row['importStatus'] ) : '';
			$product = isset( $row['productStatus'] ) ? strtoupper( (string) $row['productStatus'] ) : '';
			$remote  = '' !== $product ? $product : $import;
			$reason  = isset( $row['message'] ) ? (string) $row['message'] : ( isset( $row['rejectReason'] ) ? (string) $row['rejectReason'] : '' );
			if ( in_array( $import, array( 'FAILED', 'FAIL' ), true ) || in_array( $product, array( 'REJECTED', 'DECLINED', 'FAILED' ), true ) ) {
				$fail[] = '' !== $reason ? $reason : $remote;
				continue;
			}
			$approved = in_array( $product, array( 'APPROVED', 'MATCHED', 'PRE_MATCHED', 'COMPLETED', 'WAITING_FOR_SALE' ), true );
			if ( ! $approved ) {
				$live = false;
			}
		}
		if ( $fail ) {
			return array( 'status' => 'fail', 'error' => implode( ' ', $fail ), 'remote' => $remote );
		}
		if ( ! $live ) {
			return array( 'status' => 'pending', 'error' => __( 'Onay bekliyor.', 'hub-entegrasyon' ), 'remote' => $remote );
		}
		return array( 'status' => 'ok', 'error' => '', 'remote' => $remote );
	}

	/**
	 * Missing required labels. Empty means the channel can be sent.
	 *
	 * @param int    $product_id Product id.
	 * @param string $channel    Channel id.
	 * @return array<int,string>
	 */
	private static function missing( $product_id, $channel ) {
		$missing = array();
		if ( ! Hub_Settings::is_enabled( $channel ) ) {
			return array( __( 'kanal kapalı', 'hub-entegrasyon' ) );
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array( __( 'ürün', 'hub-entegrasyon' ) );
		}
		if ( 'shopier' === $channel ) {
			return self::shopier_missing( $product, $product_id );
		}
		$maps = Hub_Catalog::product_maps( $product_id );
		if ( ! isset( $maps[ $channel ] ) ) {
			return array( __( 'Katalog eşleşmesi', 'hub-entegrasyon' ) );
		}
		$schema = Hub_Catalog_Attrs::schema( $channel, $maps[ $channel ]['id'] );
		if ( is_wp_error( $schema ) ) {
			return array( $schema->get_error_message() );
		}
		$row   = Hub_Product_Box::channel_row( Hub_Product_Box::listing( $product_id ), $channel );
		$title = self::title( $product );
		if ( '' === trim( $title ) ) {
			$missing[] = __( 'başlık', 'hub-entegrasyon' );
		}
		if ( 'trendyol' === $channel && self::length( $title ) > 100 ) {
			$missing[] = __( 'başlık (100 karakter)', 'hub-entegrasyon' );
		}
		$desc = self::description( $product );
		if ( '' === trim( wp_strip_tags( $desc ) ) ) {
			$missing[] = __( 'açıklama', 'hub-entegrasyon' );
		}
		$vat = self::vat_int( self::vat_rate( $product ) );
		if ( null === $vat ) {
			$missing[] = __( 'KDV oranı', 'hub-entegrasyon' );
		} elseif ( in_array( $channel, array( 'trendyol', 'n11' ), true ) && ! in_array( $vat, array( 0, 1, 10, 20 ), true ) ) {
			$missing[] = sprintf( __( 'KDV %d', 'hub-entegrasyon' ), $vat );
		}
		$main = self::main_id( $product, $row );
		if ( '' === $main ) {
			$missing[] = __( 'ana ürün kodu', 'hub-entegrasyon' );
		} elseif ( 'trendyol' === $channel && self::length( $main ) > 40 ) {
			$missing[] = __( 'ana ürün kodu (40 karakter)', 'hub-entegrasyon' );
		}
		if ( ( 'trendyol' === $channel || 'idefix' === $channel ) && '' === trim( (string) $row['brand_id'] ) ) {
			$missing[] = __( 'marka', 'hub-entegrasyon' );
		}
		if ( 'n11' === $channel ) {
			if ( '' === trim( (string) $row['template'] ) ) {
				$missing[] = __( 'kargo şablonu', 'hub-entegrasyon' );
			}
			if ( '' === trim( (string) $row['preparing'] ) ) {
				$missing[] = __( 'hazırlık günü', 'hub-entegrasyon' );
			}
		}
		if ( 'ciceksepeti' === $channel ) {
			if ( '' === trim( (string) $row['delivery_type'] ) ) {
				$missing[] = __( 'teslimat tipi', 'hub-entegrasyon' );
			}
			if ( '' === trim( (string) $row['delivery_message'] ) ) {
				$missing[] = __( 'teslimat mesajı', 'hub-entegrasyon' );
			}
		}
		if ( 'idefix' === $channel ) {
			foreach ( array( 'desi' => __( 'desi', 'hub-entegrasyon' ), 'cargo_id' => __( 'kargo firması', 'hub-entegrasyon' ), 'ship_address' => __( 'sevkiyat adresi', 'hub-entegrasyon' ), 'return_address' => __( 'iade adresi', 'hub-entegrasyon' ) ) as $key => $label ) {
				if ( '' === trim( (string) $row[ $key ] ) ) {
					$missing[] = $label;
				}
			}
		}
		$units = self::units( $product );
		if ( ! $units ) {
			$missing[] = __( 'varyasyon', 'hub-entegrasyon' );
		}
		foreach ( $units as $unit ) {
			if ( ! self::images( $unit, 'hepsiburada' === $channel ? 5 : 8 ) ) {
				$missing[] = __( 'https görsel', 'hub-entegrasyon' );
			}
			list( $sale, $list ) = self::prices( $unit );
			if ( $sale <= 0 ) {
				$missing[] = __( 'satış fiyatı', 'hub-entegrasyon' );
			}
			if ( $list + 0.0001 < $sale ) {
				$missing[] = __( 'liste fiyatı satıştan küçük', 'hub-entegrasyon' );
			}
			$sku = Hub_Market_Kit::sku( $unit );
			$who = $unit->is_type( 'variation' ) ? $sku : '';
			if ( '' === $sku ) {
				$missing[] = $unit->is_type( 'variation' ) ? __( 'varyasyon stok kodu', 'hub-entegrasyon' ) : __( 'stok kodu', 'hub-entegrasyon' );
			} elseif ( 'trendyol' === $channel && self::length( $sku ) > 40 ) {
				$missing[] = trim( __( 'barkod (40 karakter)', 'hub-entegrasyon' ) . ' ' . $who );
			} elseif ( 'n11' === $channel && self::length( $sku ) > 255 ) {
				$missing[] = __( 'stok kodu (255 karakter)', 'hub-entegrasyon' );
			}
			if ( 'n11' === $channel && self::qty( $unit ) > 999999 ) {
				$missing[] = __( 'adet', 'hub-entegrasyon' );
			}
			if ( 'ciceksepeti' === $channel && '' === self::barcode( $unit, $row ) ) {
				$missing[] = __( 'barkod', 'hub-entegrasyon' );
			}
			foreach ( $schema as $attr ) {
				if ( empty( $attr['required'] ) ) {
					continue;
				}
				if ( ! empty( $attr['variant'] ) && $product->is_type( 'variable' ) && ! $unit->is_type( 'variation' ) ) {
					continue;
				}
				list( $value, $custom ) = self::saved_attr( $row, $unit, $channel, $attr['id'] );
				$filled = ! empty( $attr['allowCustom'] ) ? '' !== trim( $custom ) : '' !== trim( $value );
				if ( ! $filled ) {
					$missing[] = $attr['name'] . ( '' !== $who ? ' (' . $who . ')' : '' );
				}
			}
		}
		return array_values( array_unique( $missing ) );
	}

	/**
	 * @param int    $product_id Product id.
	 * @param string $channel    Channel id.
	 * @param string $action     create or update.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	/**
	 * @param WC_Product $product    Product.
	 * @param int        $product_id Product id.
	 * @return array<int,string>
	 */
	private static function shopier_missing( $product, $product_id ) {
		$missing = array();
		$maps    = Hub_Catalog::product_maps( $product_id );
		if ( ! isset( $maps['shopier'] ) ) {
			return array( __( 'Katalog eşleşmesi', 'hub-entegrasyon' ) );
		}
		if ( '' === trim( self::title( $product ) ) ) {
			$missing[] = __( 'başlık', 'hub-entegrasyon' );
		}
		$vat = self::vat_int( self::vat_rate( $product ) );
		if ( null === $vat || ! in_array( $vat, array( 0, 1, 10, 20 ), true ) ) {
			$missing[] = __( 'KDV 0, 1, 10 veya 20', 'hub-entegrasyon' );
		}
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'TRY';
		if ( ! in_array( $currency, array( 'TRY', 'USD', 'EUR' ), true ) ) {
			$missing[] = __( 'para birimi', 'hub-entegrasyon' );
		}
		if ( ! self::images( $product, 5 ) ) {
			$missing[] = __( 'https görsel', 'hub-entegrasyon' );
		}
		if ( $product->is_type( 'variable' ) && count( $product->get_variation_attributes() ) > 2 ) {
			$missing[] = __( 'en fazla iki varyasyon özelliği', 'hub-entegrasyon' );
		}
		foreach ( self::units( $product ) as $unit ) {
			list( $sale, $list ) = self::prices( $unit );
			unset( $list );
			if ( $sale <= 0 ) {
				$missing[] = __( 'satış fiyatı', 'hub-entegrasyon' );
			}
		}
		return array_values( array_unique( $missing ) );
	}

	/**
	 * @param int    $product_id Product id.
	 * @param string $action     create or update.
	 * @return array|WP_Error
	 */
	private static function send_shopier( $product_id, $action ) {
		$product = wc_get_product( $product_id );
		$maps    = Hub_Catalog::product_maps( $product_id );
		if ( ! $product || ! isset( $maps['shopier'] ) ) {
			return new WP_Error( 'hub_offer', __( 'Katalog eşleşmesi yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-shopier.php';
		$row      = Hub_Product_Box::channel_row( Hub_Product_Box::listing( $product_id ), 'shopier' );
		$settings = Hub_Settings::get( 'shopier' );
		$currency = get_woocommerce_currency();
		$vat      = (string) self::vat_int( self::vat_rate( $product ) );
		$type     = 'digital' === ( $row['shopier_type'] ?? '' ) ? 'digital' : 'physical';
		$payer    = 'buyerPays' === ( $row['shopier_payer'] ?? '' ) ? 'buyerPays' : 'sellerPays';
		$days     = isset( $row['shopier_days'] ) ? (int) $row['shopier_days'] : 1;
		if ( $days < 1 ) {
			$days = 1;
		}
		if ( $days > 3 ) {
			$days = 3;
		}
		$media = array();
		$place = 1;
		foreach ( self::images( $product, 5 ) as $url ) {
			$media[] = array(
				'type'      => 'image',
				'url'       => $url,
				'placement' => $place,
			);
			$place++;
		}
		$variants = array();
		$picks    = array();
		$stock    = 0;
		$price    = '0.00';
		if ( $product->is_type( 'variable' ) ) {
			$attrs = array_slice( array_keys( $product->get_variation_attributes() ), 0, 2 );
			$var_ids = array();
			foreach ( $attrs as $tax ) {
				$vid = Hub_API_Shopier::ensure_variation( $settings, wc_attribute_label( $tax ) );
				if ( is_wp_error( $vid ) ) {
					return $vid;
				}
				$var_ids[ $tax ] = $vid;
			}
			$first = true;
			foreach ( self::units( $product ) as $unit ) {
				$selected = array();
				foreach ( $var_ids as $tax => $vid ) {
					$value = $unit->get_attribute( $tax );
					if ( '' === $value ) {
						return new WP_Error( 'hub_offer', __( 'Varyasyonda özellik değeri eksik.', 'hub-entegrasyon' ) );
					}
					$sid = Hub_API_Shopier::ensure_selection( $settings, $vid, $value );
					if ( is_wp_error( $sid ) ) {
						return $sid;
					}
					$selected[] = $sid;
				}
				list( $sale, $regular ) = self::prices( $unit );
				$unit_price = $regular > $sale ? $regular : $sale;
				$one        = array(
					'selectionId'   => $selected,
					'stockQuantity' => self::qty( $unit ),
					'priceData'     => array(
						'currency' => $currency,
						'price'    => number_format( $unit_price, 2, '.', '' ),
					),
					'primary'       => $first,
				);
				if ( $regular > $sale && $sale > 0 ) {
					$one['priceData']['discount']        = true;
					$one['priceData']['discountedPrice'] = number_format( $sale, 2, '.', '' );
				}
				$shot = self::images( $unit, 1 );
				if ( $shot ) {
					$one['media'] = array(
						array(
							'type' => 'image',
							'url'  => $shot[0],
						),
					);
				}
				$variants[]           = $one;
				$picks[ $unit->get_id() ] = $selected;
				$stock               += self::qty( $unit );
				if ( $first ) {
					$price = number_format( $unit_price, 2, '.', '' );
				}
				$first = false;
			}
		} else {
			list( $sale, $regular ) = self::prices( $product );
			$unit_price = $regular > $sale ? $regular : $sale;
			$price      = number_format( $unit_price, 2, '.', '' );
			$stock      = self::qty( $product );
		}
		$body = array(
			'title'            => self::title( $product ),
			'description'      => wp_strip_all_tags( self::description( $product ) ),
			'type'             => $type,
			'media'            => $media,
			'priceData'        => array(
				'currency'   => $currency,
				'price'      => $price,
				'vatPercent' => $vat,
			),
			'stockQuantity'    => $stock,
			'shippingPayer'    => $payer,
			'categories'       => array(
				array( 'categoryId' => (string) $maps['shopier']['id'] ),
			),
			'dispatchDuration' => $days,
		);
		if ( ! $product->is_type( 'variable' ) ) {
			list( $sale, $regular ) = self::prices( $product );
			if ( $regular > $sale && $sale > 0 ) {
				$body['priceData']['discount']        = true;
				$body['priceData']['discountedPrice'] = number_format( $sale, 2, '.', '' );
			}
		}
		if ( $variants ) {
			$body['variants'] = $variants;
		}
		$remote = trim( (string) $row['shopier_id'] );
		if ( '' === $remote ) {
			$remote = (string) get_post_meta( $product_id, '_hub_shopier_id', true );
		}
		if ( 'update' === $action || '' !== $remote ) {
			if ( '' === $remote ) {
				return new WP_Error( 'hub_offer', __( 'Güncellemek için Shopier ürün kimliği yok.', 'hub-entegrasyon' ) );
			}
			$result = Hub_API_Shopier::update_product( $settings, $remote, $body );
		} else {
			$result = Hub_API_Shopier::create_product( $settings, $body );
			if ( ! is_wp_error( $result ) && ! empty( $result['id'] ) ) {
				$remote = (string) $result['id'];
			}
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( '' === $remote && ! empty( $result['id'] ) ) {
			$remote = (string) $result['id'];
		}
		update_post_meta( $product_id, '_hub_shopier_id', $remote );
		if ( $picks ) {
			update_post_meta( $product_id, '_hub_shopier_picks', $picks );
		}
		$listing = Hub_Product_Box::listing( $product_id );
		$row['shopier_id']   = $remote;
		$row['status']       = 'ok';
		$row['error']        = '';
		$row['remote']       = $remote;
		$listing['shopier']  = $row;
		update_post_meta( $product_id, '_hub_listing', $listing );
		return array();
	}

	private static function build( $product_id, $channel, $action ) {
		$product = wc_get_product( $product_id );
		$maps    = Hub_Catalog::product_maps( $product_id );
		if ( ! $product || ! isset( $maps[ $channel ] ) ) {
			return new WP_Error( 'hub_offer', __( 'Katalog eşleşmesi yok.', 'hub-entegrasyon' ) );
		}
		$schema = Hub_Catalog_Attrs::schema( $channel, $maps[ $channel ]['id'] );
		if ( is_wp_error( $schema ) ) {
			return $schema;
		}
		$row   = Hub_Product_Box::channel_row( Hub_Product_Box::listing( $product_id ), $channel );
		$items = array();
		foreach ( self::units( $product ) as $unit ) {
			$items[] = self::item( $channel, $action, $product, $unit, $row, $schema, $maps[ $channel ]['id'] );
		}
		return $items;
	}

	/**
	 * @param string              $channel Channel id.
	 * @param string              $action  create or update.
	 * @param WC_Product          $parent  Parent product.
	 * @param WC_Product          $unit    Sellable unit.
	 * @param array<string,mixed> $row     Saved row.
	 * @param array<int,mixed>    $schema  Attributes.
	 * @param string              $remote  Leaf id.
	 * @return array<string,mixed>
	 */
	private static function item( $channel, $action, $parent, $unit, $row, $schema, $remote ) {
		$sku   = Hub_Market_Kit::sku( $unit );
		$title = self::title( $parent );
		$desc  = self::description( $parent );
		$main  = self::main_id( $parent, $row );
		list( $sale, $list ) = self::prices( $unit );
		$sale = round( $sale, 2 );
		$list = round( $list, 2 );
		$vat   = (int) self::vat_int( self::vat_rate( $parent ) );
		$qty   = self::qty( $unit );
		$limit = 'hepsiburada' === $channel ? 5 : 8;
		$urls  = self::images( $unit, $limit );
		$attrs = self::attr_payload( $channel, $schema, $row, $unit );
		if ( 'trendyol' === $channel ) {
			$images = array();
			foreach ( $urls as $url ) {
				$images[] = array( 'url' => $url );
			}
			if ( 'update' === $action ) {
				return array(
					'barcode'     => $sku,
					'title'       => $title,
					'description' => $desc,
					'images'      => $images,
					'attributes'  => $attrs,
				);
			}
			return array(
				'barcode'           => $sku,
				'title'             => $title,
				'description'       => $desc,
				'productMainId'     => $main,
				'brandId'           => (int) $row['brand_id'],
				'categoryId'        => (int) $remote,
				'quantity'          => $qty,
				'stockCode'         => $sku,
				'dimensionalWeight' => (float) $row['desi'],
				'currencyType'      => 'TRY',
				'listPrice'         => $list,
				'salePrice'         => $sale,
				'vatRate'           => $vat,
				'images'            => $images,
				'attributes'        => $attrs,
			);
		}
		if ( 'n11' === $channel ) {
			$images = array();
			$order  = 0;
			foreach ( $urls as $url ) {
				$images[] = array(
					'url'   => $url,
					'order' => $order,
				);
				$order++;
			}
			$item = array(
				'title'            => $title,
				'description'      => $desc,
				'categoryId'       => (int) $remote,
				'currencyType'     => 'TL',
				'productMainId'    => $main,
				'preparingDay'     => (int) $row['preparing'],
				'shipmentTemplate' => (string) $row['template'],
				'stockCode'        => $sku,
				'images'           => $images,
				'attributes'       => $attrs,
			);
			if ( 'update' !== $action ) {
				$item['quantity']  = $qty;
				$item['salePrice'] = $sale;
				$item['listPrice'] = $list;
				$item['vatRate']   = $vat;
			}
			return $item;
		}
		if ( 'idefix' === $channel ) {
			$images = array();
			foreach ( $urls as $url ) {
				$images[] = array( 'url' => $url );
			}
			$settings = Hub_Settings::get( 'idefix' );
			$duration = '' !== trim( (string) $row['duration'] ) ? (int) $row['duration'] : (int) ( isset( $settings['dispatch_time'] ) ? $settings['dispatch_time'] : 2 );
			return array(
				'barcode'           => $sku,
				'title'             => $title,
				'productMainId'     => $main,
				'brandId'           => (int) $row['brand_id'],
				'categoryId'        => (int) $remote,
				'inventoryQuantity' => $qty,
				'vendorStockCode'   => $sku,
				'desi'              => (float) $row['desi'],
				'description'       => $desc,
				'price'             => $sale,
				'comparePrice'      => $list > $sale ? $list : 0,
				'vatRate'           => $vat,
				'deliveryDuration'  => $duration,
				'deliveryType'      => 'regular',
				'cargoCompanyId'    => (int) $row['cargo_id'],
				'shipmentAddressId' => (int) $row['ship_address'],
				'returnAddressId'   => (int) $row['return_address'],
				'images'            => $images,
				'attributes'        => $attrs,
			);
		}
		if ( 'ciceksepeti' === $channel ) {
			$item = array(
				'productName'         => $title,
				'mainProductCode'     => $main,
				'stockCode'           => $sku,
				'categoryId'          => (int) $remote,
				'description'         => $desc,
				'deliveryType'        => (string) $row['delivery_type'],
				'deliveryMessageType' => (string) $row['delivery_message'],
				'salesPrice'          => $sale,
				'listPrice'           => $list,
				'barcode'             => self::barcode( $unit, $row ),
				'images'              => $urls,
				'attributes'          => $attrs,
			);
			if ( 'update' !== $action ) {
				$item['stockQuantity'] = $qty;
			}
			return $item;
		}
		$bag = array(
			'merchantSku'     => $sku,
			'VaryantGroupID'  => $main,
			'Barcode'         => self::barcode( $unit, $row ),
			'UrunAdi'         => $title,
			'UrunAciklamasi'  => wp_strip_tags( $desc ),
			'tax_vat_rate'    => (string) $vat,
			'price'           => (string) $sale,
			'stock'           => (string) $qty,
		);
		$index = 1;
		foreach ( $urls as $url ) {
			$bag[ 'Image' . $index ] = $url;
			$index++;
		}
		foreach ( $attrs as $key => $value ) {
			$bag[ $key ] = $value;
		}
		$settings = Hub_Settings::get( 'hepsiburada' );
		return array(
			'categoryId' => (int) $remote,
			'merchant'   => isset( $settings['merchant_id'] ) ? (string) $settings['merchant_id'] : '',
			'attributes' => $bag,
		);
	}

	/**
	 * @param string              $channel Channel id.
	 * @param array<int,mixed>    $schema  Attributes.
	 * @param array<string,mixed> $row     Parent row.
	 * @param WC_Product          $unit    Unit.
	 * @return array<int|string,mixed>
	 */
	private static function attr_payload( $channel, $schema, $row, $unit ) {
		$out = 'hepsiburada' === $channel ? array() : array();
		foreach ( $schema as $attr ) {
			if ( empty( $attr['required'] ) ) {
				continue;
			}
			list( $value, $custom ) = self::saved_attr( $row, $unit, $channel, $attr['id'] );
			if ( 'hepsiburada' === $channel ) {
				$display = trim( $custom );
				if ( '' === $display ) {
					$display = $value;
					foreach ( $attr['values'] as $option ) {
						if ( (string) $option['id'] === (string) $value ) {
							$display = (string) $option['name'];
							break;
						}
					}
				}
				$out[ (string) $attr['id'] ] = $display;
				continue;
			}
			if ( 'trendyol' === $channel ) {
				$piece = array( 'attributeId' => (int) $attr['id'] );
				if ( ! empty( $attr['allowCustom'] ) ) {
					$piece['customAttributeValue'] = $custom;
				} else {
					$piece['attributeValueId'] = (int) $value;
				}
				$out[] = $piece;
				continue;
			}
			if ( 'n11' === $channel ) {
				$piece = array( 'id' => (int) $attr['id'] );
				if ( ! empty( $attr['allowCustom'] ) ) {
					$piece['customValue'] = $custom;
				} else {
					$piece['valueId'] = (int) $value;
				}
				$out[] = $piece;
				continue;
			}
			if ( 'idefix' === $channel ) {
				$out[] = array(
					'attributeId'          => (int) $attr['id'],
					'attributeValueId'     => ! empty( $attr['allowCustom'] ) ? null : (int) $value,
					'customAttributeValue' => ! empty( $attr['allowCustom'] ) ? $custom : null,
				);
				continue;
			}
			$piece = array(
				'id'         => (int) $attr['id'],
				'valueId'    => ! empty( $attr['allowCustom'] ) ? 0 : (int) $value,
				'textLength' => ! empty( $attr['allowCustom'] ) ? self::length( $custom ) : 0,
			);
			if ( ! empty( $attr['allowCustom'] ) ) {
				$piece['attributeValue'] = $custom;
			}
			$out[] = $piece;
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $row     Parent row.
	 * @param WC_Product          $unit    Unit.
	 * @param string              $channel Channel id.
	 * @param string              $attr_id Attribute id.
	 * @return array{0:string,1:string}
	 */
	private static function saved_attr( $row, $unit, $channel, $attr_id ) {
		$value  = '';
		$custom = '';
		if ( isset( $row['attrs'][ $attr_id ] ) && is_array( $row['attrs'][ $attr_id ] ) ) {
			$value  = isset( $row['attrs'][ $attr_id ]['value'] ) ? (string) $row['attrs'][ $attr_id ]['value'] : '';
			$custom = isset( $row['attrs'][ $attr_id ]['custom'] ) ? (string) $row['attrs'][ $attr_id ]['custom'] : '';
		}
		if ( $unit->is_type( 'variation' ) ) {
			$saved = Hub_Product_Box::variation_row( $unit->get_id() );
			if ( isset( $saved['channels'][ $channel ][ $attr_id ] ) && is_array( $saved['channels'][ $channel ][ $attr_id ] ) ) {
				$slot = $saved['channels'][ $channel ][ $attr_id ];
				if ( '' !== (string) $slot['value'] ) {
					$value = (string) $slot['value'];
				}
				if ( '' !== (string) $slot['custom'] ) {
					$custom = (string) $slot['custom'];
				}
			}
		}
		return array( $value, $custom );
	}

	/**
	 * @param WC_Product $product Product.
	 * @return array<int,WC_Product>
	 */
	private static function units( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$out = array();
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child ) {
					$out[] = $child;
				}
			}
			return $out;
		}
		return array( $product );
	}

	/**
	 * @param WC_Product          $product Product.
	 * @param array<string,mixed> $row     Saved row.
	 * @return string
	 */
	private static function main_id( $product, $row ) {
		$main = trim( (string) $row['main_id'] );
		if ( '' !== $main ) {
			return $main;
		}
		$main = trim( (string) $product->get_sku() );
		if ( '' === $main ) {
			$main = 'woo-' . $product->get_id();
		}
		return $main;
	}

	/**
	 * @param WC_Product          $unit Unit.
	 * @param array<string,mixed> $row  Parent row.
	 * @return string
	 */
	private static function barcode( $unit, $row ) {
		if ( $unit->is_type( 'variation' ) ) {
			$saved = Hub_Product_Box::variation_row( $unit->get_id() );
			if ( '' !== trim( (string) $saved['barcode'] ) ) {
				return trim( (string) $saved['barcode'] );
			}
		}
		if ( '' !== trim( (string) $row['barcode'] ) ) {
			return trim( (string) $row['barcode'] );
		}
		return Hub_Market_Kit::sku( $unit );
	}

	/**
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private static function title( $product ) {
		return html_entity_decode( wp_strip_tags( $product->get_name() ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private static function description( $product ) {
		$html = (string) $product->get_description();
		if ( '' === trim( wp_strip_tags( $html ) ) ) {
			$html = (string) $product->get_short_description();
		}
		return $html;
	}

	/**
	 * @param WC_Product $product Product.
	 * @return array{0:float,1:float}
	 */
	private static function prices( $product ) {
		$sale    = (float) $product->get_price();
		$regular = (float) $product->get_regular_price();
		if ( $regular <= 0 ) {
			$regular = $sale;
		}
		return array( $sale, $regular );
	}

	/**
	 * @param WC_Product $product Product.
	 * @return int
	 */
	private static function qty( $product ) {
		if ( ! $product->managing_stock() ) {
			return $product->is_in_stock() ? 1 : 0;
		}
		return max( 0, (int) $product->get_stock_quantity() );
	}

	/**
	 * @param WC_Product $product Product.
	 * @param int        $limit   Max images.
	 * @return array<int,string>
	 */
	private static function images( $product, $limit ) {
		$ids  = array();
		$main = $product->get_image_id();
		if ( $main ) {
			$ids[] = (int) $main;
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				if ( $parent->get_image_id() ) {
					$ids[] = (int) $parent->get_image_id();
				}
				foreach ( $parent->get_gallery_image_ids() as $id ) {
					$ids[] = (int) $id;
				}
			}
		}
		foreach ( $product->get_gallery_image_ids() as $id ) {
			$ids[] = (int) $id;
		}
		$urls = array();
		foreach ( array_unique( $ids ) as $id ) {
			$url = wp_get_attachment_url( $id );
			if ( $url && 0 === strpos( $url, 'https://' ) ) {
				$urls[] = $url;
			}
			if ( count( $urls ) >= $limit ) {
				break;
			}
		}
		return $urls;
	}

	/**
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $text ) : strlen( $text );
	}

	/**
	 * @param int         $product_id Product id.
	 * @param string      $channel    Channel id.
	 * @param string      $status     Status.
	 * @param string|null $batch      Batch id, null keeps the saved one.
	 * @param string      $error      Error text.
	 * @param string|null $remote     Remote status text.
	 */
	private static function write_status( $product_id, $channel, $status, $batch, $error, $remote = null ) {
		$listing = Hub_Product_Box::listing( $product_id );
		$row     = Hub_Product_Box::channel_row( $listing, $channel );
		$row['status']      = $status;
		$row['error']       = $error;
		if ( null !== $batch ) {
			$row['batch'] = $batch;
		}
		if ( null !== $remote ) {
			$row['remote'] = $remote;
		}
		$listing[ $channel ] = $row;
		update_post_meta( $product_id, '_hub_listing', $listing );
	}

	/**
	 * @param int    $product_id Product id.
	 * @param string $channel    Channel id.
	 * @param string $action     Action.
	 */
	private static function enqueue( $product_id, $channel, $action ) {
		$jobs = get_option( 'hub_product_jobs', array() );
		if ( ! is_array( $jobs ) ) {
			$jobs = array();
		}
		foreach ( $jobs as $job ) {
			if ( (int) $job['product'] === (int) $product_id && (string) $job['channel'] === $channel && (string) $job['action'] === $action ) {
				return;
			}
		}
		$jobs[] = array(
			'product' => (int) $product_id,
			'channel' => $channel,
			'action'  => $action,
		);
		update_option( 'hub_product_jobs', $jobs, false );
	}

	/**
	 * Run soon, and also from the hourly tracking cron.
	 */
	private static function schedule() {
		if ( ! wp_next_scheduled( 'hub_product_flush' ) ) {
			wp_schedule_single_event( time() + 20, 'hub_product_flush' );
		}
	}
}
