<?php
/**
 * Florist delivery: province, district, date and time on the product.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Cicekci
 */
class Hub_Cicekci {

	const META = '_hub_cicekci';
	const USER = 'hub_cicekci_loc';

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'front_assets' ) );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'picker' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 10, 2 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'cart_data' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_display' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_item' ), 10, 4 );
		add_action( 'wp_ajax_hub_cicekci_remember', array( __CLASS__, 'remember' ) );
		add_action( 'wp_ajax_nopriv_hub_cicekci_remember', array( __CLASS__, 'remember' ) );
	}

	/**
	 * @return bool
	 */
	public static function on() {
		return Hub_Settings::is_enabled( 'cicekci' );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function test() {
		$places = self::places();
		if ( count( $places ) < 81 ) {
			return new WP_Error( 'hub_cicekci', __( 'İl listesi eksik.', 'hub-entegrasyon' ) );
		}
		return array(
			'message' => __( '81 il ve ilçeleri hazır.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * @return array<string,array<int,string>>
	 */
	public static function places() {
		static $cache = null;
		if ( is_array( $cache ) ) {
			return $cache;
		}
		$file = HUB_PATH . 'includes/data/turkiye-ilce.json';
		$raw  = is_readable( $file ) ? file_get_contents( $file ) : '';
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$cache = is_array( $data ) ? $data : array();
		return $cache;
	}

	/**
	 * @param int $product_id Product.
	 * @return array{areas:array<int,array{il:string,ilce:string}>,slots:array<string,array<int,array{0:string,1:string}>>}
	 */
	public static function stored( $product_id ) {
		$saved = get_post_meta( (int) $product_id, self::META, true );
		$areas = array();
		$slots = array();
		if ( is_array( $saved ) ) {
			if ( isset( $saved['areas'] ) && is_array( $saved['areas'] ) ) {
				$areas = $saved['areas'];
			}
			if ( isset( $saved['slots'] ) && is_array( $saved['slots'] ) ) {
				$slots = $saved['slots'];
			}
		}
		return array(
			'areas' => self::clean_areas( $areas ),
			'slots' => self::clean_slots( $slots ),
		);
	}

	/**
	 * @param string $hook Screen.
	 * @return void
	 */
	public static function admin_assets( $hook ) {
		if ( ! self::on() || ( 'post.php' !== $hook && 'post-new.php' !== $hook ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}
		wp_enqueue_style( 'hub-cicekci', HUB_URL . 'public/css/cicekci.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-cicekci-admin', HUB_URL . 'public/js/cicekci-admin.js', array(), HUB_VERSION, true );
		wp_localize_script(
			'hub-cicekci-admin',
			'hubCicekciPlaces',
			array(
				'places' => self::places(),
			)
		);
	}

	/**
	 * @return void
	 */
	public static function front_assets() {
		if ( ! self::on() || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		wp_enqueue_style( 'hub-cicekci', HUB_URL . 'public/css/cicekci.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-cicekci', HUB_URL . 'public/js/cicekci.js', array(), HUB_VERSION, true );
	}

	/**
	 * @return void
	 */
	public static function metabox() {
		if ( ! self::on() ) {
			return;
		}
		add_meta_box(
			'hub-cicekci',
			__( 'Çiçekçi teslimat', 'hub-entegrasyon' ),
			array( __CLASS__, 'render_box' ),
			'product',
			'normal',
			'default'
		);
	}

	/**
	 * @param WP_Post $post Product.
	 * @return void
	 */
	public static function render_box( $post ) {
		$row    = self::stored( $post->ID );
		$places = self::places();
		wp_nonce_field( 'hub_cicekci_save', 'hub_cicekci_nonce' );
		$days = array(
			'1' => __( 'Pazartesi', 'hub-entegrasyon' ),
			'2' => __( 'Salı', 'hub-entegrasyon' ),
			'3' => __( 'Çarşamba', 'hub-entegrasyon' ),
			'4' => __( 'Perşembe', 'hub-entegrasyon' ),
			'5' => __( 'Cuma', 'hub-entegrasyon' ),
			'6' => __( 'Cumartesi', 'hub-entegrasyon' ),
			'7' => __( 'Pazar', 'hub-entegrasyon' ),
		);
		echo '<div class="hub-flower-admin">';
		echo '<h3>' . esc_html__( 'Teslimat bölgesi', 'hub-entegrasyon' ) . '</h3>';
		echo '<p>' . esc_html__( 'Müşterinin seçebileceği il ve ilçeleri ekleyin.', 'hub-entegrasyon' ) . '</p>';
		echo '<p><label>' . esc_html__( 'İl', 'hub-entegrasyon' ) . ' <select id="hub-cicek-il">';
		echo '<option value="">' . esc_html__( 'Seçin', 'hub-entegrasyon' ) . '</option>';
		foreach ( array_keys( $places ) as $il ) {
			echo '<option value="' . esc_attr( $il ) . '">' . esc_html( $il ) . '</option>';
		}
		echo '</select></label> ';
		echo '<label>' . esc_html__( 'İlçe', 'hub-entegrasyon' ) . ' <select id="hub-cicek-ilce" multiple size="6"></select></label> ';
		echo '<button type="button" class="button" id="hub-cicek-add">' . esc_html__( 'Ekle', 'hub-entegrasyon' ) . '</button> ';
		echo '<button type="button" class="button" id="hub-cicek-all">' . esc_html__( 'İlin tüm ilçeleri', 'hub-entegrasyon' ) . '</button></p>';
		echo '<ul id="hub-cicek-chips">';
		foreach ( $row['areas'] as $area ) {
			echo '<li data-il="' . esc_attr( $area['il'] ) . '" data-ilce="' . esc_attr( $area['ilce'] ) . '"><span>' . esc_html( $area['ilce'] . '/' . $area['il'] ) . '</span> <button type="button" class="button-link hub-cicek-drop">' . esc_html__( 'Kaldır', 'hub-entegrasyon' ) . '</button></li>';
		}
		echo '</ul>';
		echo '<input type="hidden" name="hub_cicek_areas" id="hub-cicek-areas" value="' . esc_attr( wp_json_encode( $row['areas'] ) ) . '" />';
		$picked = array();
		foreach ( $row['slots'] as $list ) {
			foreach ( $list as $pair ) {
				$picked[ $pair[0] . '-' . $pair[1] ] = true;
			}
		}
		echo '<h3>' . esc_html__( 'Teslimat günleri', 'hub-entegrasyon' ) . '</h3>';
		echo '<p>' . esc_html__( 'Teslimat yapılacak günleri işaretleyin.', 'hub-entegrasyon' ) . '</p>';
		echo '<p class="hub-cicek-days">';
		foreach ( $days as $key => $label ) {
			echo '<label class="hub-cicek-day"><input type="checkbox" class="hub-cicek-day-input" value="' . esc_attr( $key ) . '"' . checked( isset( $row['slots'][ $key ] ), true, false ) . ' /> ' . esc_html( $label ) . '</label>';
		}
		echo '</p>';
		echo '<h3>' . esc_html__( 'Teslimat saatleri', 'hub-entegrasyon' ) . '</h3>';
		echo '<p>' . esc_html__( 'Müşterinin göreceği saat aralıklarını işaretleyin. Örnek: 09:00–10:00.', 'hub-entegrasyon' ) . '</p>';
		echo '<p class="hub-cicek-hours">';
		for ( $hour = 9; $hour <= 21; $hour++ ) {
			$from = sprintf( '%02d:00', $hour );
			$to   = sprintf( '%02d:00', $hour + 1 );
			$key  = $from . '-' . $to;
			echo '<label class="hub-cicek-hour"><input type="checkbox" class="hub-cicek-hour-input" value="' . esc_attr( $key ) . '"' . checked( isset( $picked[ $key ] ), true, false ) . ' /> ' . esc_html( $from . '–' . $to ) . '</label>';
		}
		echo '</p>';
		echo '<input type="hidden" name="hub_cicek_slots" id="hub-cicek-slots" value="' . esc_attr( wp_json_encode( $row['slots'] ) ) . '" />';
		echo '</div>';
	}

	/**
	 * @param int $product_id Product.
	 * @return void
	 */
	public static function save_product( $product_id ) {
		if ( ! isset( $_POST['hub_cicekci_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hub_cicekci_nonce'] ) ), 'hub_cicekci_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}
		$areas = isset( $_POST['hub_cicek_areas'] ) ? json_decode( wp_unslash( $_POST['hub_cicek_areas'] ), true ) : array();
		$slots = isset( $_POST['hub_cicek_slots'] ) ? json_decode( wp_unslash( $_POST['hub_cicek_slots'] ), true ) : array();
		update_post_meta(
			$product_id,
			self::META,
			array(
				'areas' => self::clean_areas( is_array( $areas ) ? $areas : array() ),
				'slots' => self::clean_slots( is_array( $slots ) ? $slots : array() ),
			)
		);
	}

	/**
	 * @return void
	 */
	public static function picker() {
		if ( ! self::on() ) {
			return;
		}
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$row = self::stored( $product->get_id() );
		if ( ! $row['areas'] || ! $row['slots'] ) {
			return;
		}
		$settings = Hub_Settings::get( 'cicekci' );
		$max      = isset( $settings['note_max'] ) ? absint( $settings['note_max'] ) : 200;
		if ( $max < 1 ) {
			$max = 200;
		}
		if ( $max > 1000 ) {
			$max = 1000;
		}
		$horizon = isset( $settings['horizon'] ) ? absint( $settings['horizon'] ) : 14;
		if ( $horizon < 1 ) {
			$horizon = 14;
		}
		if ( $horizon > 60 ) {
			$horizon = 60;
		}
		$cutoff   = isset( $settings['cutoff'] ) ? sanitize_text_field( $settings['cutoff'] ) : '';
		$min_lead = isset( $settings['min_lead'] ) ? absint( $settings['min_lead'] ) : 0;
		$capacity = isset( $settings['slot_capacity'] ) ? absint( $settings['slot_capacity'] ) : 0;
		$closed   = self::parse_closed_dates( isset( $settings['closed_dates'] ) ? $settings['closed_dates'] : '' );

		$booked = array();
		if ( $capacity > 0 ) {
			$booked = self::slot_counts( $product->get_id(), $horizon );
		}

		$saved = self::remembered();
		$match = $saved && self::area_ok( $row['areas'], $saved['il'], $saved['ilce'] );
		$cfg   = array(
			'areas'    => $row['areas'],
			'slots'    => $row['slots'],
			'horizon'  => $horizon,
			'noteMax'  => $max,
			'cutoff'   => $cutoff,
			'minLead'  => $min_lead,
			'capacity' => $capacity,
			'closed'   => $closed,
			'booked'   => $booked,
			'saved'    => $match ? $saved : null,
			'other'    => ( $saved && ! $match ) ? $saved : null,
		);
		echo '<div class="hub-flower" id="hub-flower">';

		/* ── Bölge çubuğu ── */
		echo '<div class="hub-flower__loc" hidden>';
		echo '<span class="hub-flower__pin">&#9737;</span>';
		echo '<span class="hub-flower__where"></span>';
		echo '<button type="button" class="hub-flower__clear">&#10005;</button>';
		echo '</div>';

		/* ── İl / İlçe seçimi ── */
		$ils = array();
		foreach ( $row['areas'] as $area ) {
			if ( ! in_array( $area['il'], $ils, true ) ) {
				$ils[] = $area['il'];
			}
		}
		echo '<div class="hub-flower__pick">';
		echo '<label class="hub-flower__label">' . esc_html__( 'Teslimat Bölgesi', 'hub-entegrasyon' ) . '</label>';
		echo '<select class="hub-flower__il"><option value="">' . esc_html__( 'İl seçin', 'hub-entegrasyon' ) . '</option>';
		foreach ( $ils as $il ) {
			echo '<option value="' . esc_attr( $il ) . '">' . esc_html( $il ) . '</option>';
		}
		echo '</select>';
		echo '<select class="hub-flower__ilce"><option value="">' . esc_html__( 'İlçe seçin', 'hub-entegrasyon' ) . '</option></select>';
		echo '<button type="button" class="hub-flower__save">' . esc_html__( 'Bu bölgeyi kullan', 'hub-entegrasyon' ) . '</button>';
		echo '<p class="hub-flower__warn" hidden></p>';
		echo '</div>';

		echo '<div class="hub-flower__fee" style="display:none"></div>';

		echo '<div class="hub-flower__when" hidden>';
		echo '<div class="hub-flower__days"></div>';
		echo '<div class="hub-flower__times"></div>';
		echo '</div>';

		/* ── Teslimat notu ── */
		echo '<div class="hub-flower__note" style="display:none">';
		echo '<label>' . esc_html__( 'Teslimat notu', 'hub-entegrasyon' ) . '</label>';
		echo '<textarea name="hub_cicek_note" maxlength="' . esc_attr( (string) $max ) . '"></textarea>';
		echo '<span class="hub-flower__count">0 / ' . esc_html( $max ) . '</span>';
		echo '</div>';

		/* ── Gizli alanlar ── */
		echo '<input type="hidden" name="hub_cicek_il" value="" />';
		echo '<input type="hidden" name="hub_cicek_ilce" value="" />';
		echo '<input type="hidden" name="hub_cicek_date" value="" />';
		echo '<input type="hidden" name="hub_cicek_slot" value="" />';

		echo '</div>';

		/* ── İnline veri ── */
		echo '<script>window.hubFlowerCfg=' . wp_json_encode( $cfg ) . ';window.hubFlowerAjax=' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';window.hubFlowerNonce=' . wp_json_encode( wp_create_nonce( 'hub_cicekci_remember' ) ) . ';</script>';
		wp_enqueue_script( 'hub-cicekci', HUB_URL . 'public/js/cicekci.js', array(), HUB_VERSION, true );
	}

	/**
	 * @param bool $ok Valid.
	 * @param int  $product_id Product.
	 * @return bool
	 */
	public static function validate( $ok, $product_id ) {
		if ( ! $ok || ! self::on() ) {
			return $ok;
		}
		$row = self::stored( $product_id );
		if ( ! $row['areas'] || ! $row['slots'] ) {
			return $ok;
		}
		$choice = self::posted( $product_id );
		if ( is_wp_error( $choice ) ) {
			wc_add_notice( $choice->get_error_message(), 'error' );
			return false;
		}
		return $ok;
	}

	/**
	 * @param array<string,mixed> $data Cart data.
	 * @param int                 $product_id Product.
	 * @return array<string,mixed>
	 */
	public static function cart_data( $data, $product_id ) {
		if ( ! self::on() ) {
			return $data;
		}
		$row = self::stored( $product_id );
		if ( ! $row['areas'] ) {
			return $data;
		}
		$choice = self::posted( $product_id );
		if ( is_wp_error( $choice ) ) {
			return $data;
		}
		$data['hub_cicek'] = $choice;
		return $data;
	}

	/**
	 * @param array<int,array<string,string>> $rows Rows.
	 * @param array<string,mixed>             $item Cart item.
	 * @return array<int,array<string,string>>
	 */
	public static function cart_display( $rows, $item ) {
		if ( empty( $item['hub_cicek'] ) || ! is_array( $item['hub_cicek'] ) ) {
			return $rows;
		}
		foreach ( self::lines( $item['hub_cicek'] ) as $line ) {
			$rows[] = $line;
		}
		return $rows;
	}

	/**
	 * @param WC_Order_Item_Product $item Item.
	 * @param string                $key Key.
	 * @param array<string,mixed>   $values Values.
	 * @param WC_Order              $order Order.
	 * @return void
	 */
	public static function order_item( $item, $key, $values, $order ) {
		unset( $key, $order );
		if ( empty( $values['hub_cicek'] ) || ! is_array( $values['hub_cicek'] ) ) {
			return;
		}
		foreach ( self::lines( $values['hub_cicek'] ) as $line ) {
			$item->add_meta_data( $line['name'], $line['value'], true );
		}
		// Plain values for the capacity count: the visible ones are translated dates.
		$item->add_meta_data( '_hub_cicek_date', (string) ( $values['hub_cicek']['date'] ?? '' ), true );
		$item->add_meta_data( '_hub_cicek_slot', (string) ( $values['hub_cicek']['slot'] ?? '' ), true );
	}

	/**
	 * @return void
	 */
	public static function remember() {
		check_ajax_referer( 'hub_cicekci_remember', 'nonce' );
		$il   = isset( $_POST['il'] ) ? sanitize_text_field( wp_unslash( $_POST['il'] ) ) : '';
		$ilce = isset( $_POST['ilce'] ) ? sanitize_text_field( wp_unslash( $_POST['ilce'] ) ) : '';
		if ( '' === $il || '' === $ilce || ! self::known( $il, $ilce ) ) {
			if ( is_user_logged_in() ) {
				delete_user_meta( get_current_user_id(), self::USER );
			}
			wp_send_json_success();
		}
		if ( is_user_logged_in() ) {
			update_user_meta(
				get_current_user_id(),
				self::USER,
				array(
					'il'   => $il,
					'ilce' => $ilce,
				)
			);
		}
		wp_send_json_success();
	}

	/**
	 * @param array<string,array<int,array{0:string,1:string}>> $slots Slots.
	 * @param int                                               $horizon Days.
	 * @return array<int,array<string,mixed>>
	 */
	protected static function dates( $slots, $horizon ) {
		$tz    = wp_timezone();
		$start = new DateTimeImmutable( 'today', $tz );
		$out   = array();
		for ( $i = 0; $i < $horizon; $i++ ) {
			$day = $start->modify( '+' . $i . ' days' );
			$n     = $day->format( 'N' );
			$pairs = isset( $slots[ $n ] ) && is_array( $slots[ $n ] ) ? $slots[ $n ] : array();
			$stamp = $day->getTimestamp();
			if ( 0 === $i ) {
				$week = __( 'Bugün', 'hub-entegrasyon' );
			} elseif ( 1 === $i ) {
				$week = __( 'Yarın', 'hub-entegrasyon' );
			} else {
				$week = wp_date( 'l', $stamp );
			}
			$out[] = array(
				'date'   => $day->format( 'Y-m-d' ),
				'num'    => wp_date( 'j', $stamp ),
				'month'  => wp_date( 'F', $stamp ),
				'week'   => $week,
				'slots'  => $pairs,
				'closed' => empty( $pairs ),
			);
		}
		return $out;
	}

	/**
	 * @param int $product_id Product.
	 * @return array{il:string,ilce:string,date:string,slot:string,note:string}|WP_Error
	 */
	protected static function posted( $product_id ) {
		$row  = self::stored( $product_id );
		$il   = isset( $_POST['hub_cicek_il'] ) ? sanitize_text_field( wp_unslash( $_POST['hub_cicek_il'] ) ) : '';
		$ilce = isset( $_POST['hub_cicek_ilce'] ) ? sanitize_text_field( wp_unslash( $_POST['hub_cicek_ilce'] ) ) : '';
		$date = isset( $_POST['hub_cicek_date'] ) ? sanitize_text_field( wp_unslash( $_POST['hub_cicek_date'] ) ) : '';
		$slot = isset( $_POST['hub_cicek_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['hub_cicek_slot'] ) ) : '';
		$note = isset( $_POST['hub_cicek_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['hub_cicek_note'] ) ) : '';
		if ( ! self::area_ok( $row['areas'], $il, $ilce ) ) {
			return new WP_Error( 'hub_cicekci', __( 'Teslimat için il ve ilçe seçin.', 'hub-entegrasyon' ) );
		}
		$found = null;
		$settings = Hub_Settings::get( 'cicekci' );
		$horizon  = isset( $settings['horizon'] ) ? absint( $settings['horizon'] ) : 14;
		if ( $horizon < 1 ) {
			$horizon = 14;
		}
		$horizon  = min( 60, $horizon );
		$now      = new DateTimeImmutable( 'now', wp_timezone() );
		$today    = $now->format( 'Y-m-d' );
		$lead     = isset( $settings['min_lead'] ) ? absint( $settings['min_lead'] ) : 0;
		$cutoff   = self::clock( isset( $settings['cutoff'] ) ? (string) $settings['cutoff'] : '' );
		$capacity = isset( $settings['slot_capacity'] ) ? absint( $settings['slot_capacity'] ) : 0;
		$shut     = self::parse_closed_dates( isset( $settings['closed_dates'] ) ? $settings['closed_dates'] : '' );
		foreach ( self::dates( $row['slots'], $horizon ) as $day ) {
			if ( $day['date'] === $date ) {
				$found = $day;
				break;
			}
		}
		$early = $now->modify( 'today' )->modify( '+' . $lead . ' days' )->format( 'Y-m-d' );
		if ( ! $found || ! empty( $found['closed'] ) || $date < $early || in_array( $date, $shut, true ) ) {
			return new WP_Error( 'hub_cicekci', __( 'Bu gün teslimata kapalı.', 'hub-entegrasyon' ) );
		}
		$ok_slot = false;
		foreach ( $found['slots'] as $pair ) {
			if ( $pair[0] . '-' . $pair[1] === $slot ) {
				$ok_slot = true;
				break;
			}
		}
		if ( ! $ok_slot ) {
			return new WP_Error( 'hub_cicekci', __( 'Teslimat saati seçin.', 'hub-entegrasyon' ) );
		}
		if ( $date === $today ) {
			$clock = $now->format( 'H:i' );
			$end   = substr( $slot, -5 );
			if ( '' !== $cutoff ? $clock >= $cutoff : $clock >= $end ) {
				return new WP_Error( 'hub_cicekci', __( 'Bu saat için bugünkü teslimat kapandı. Başka bir gün veya saat seçin.', 'hub-entegrasyon' ) );
			}
		}
		if ( $capacity > 0 ) {
			$booked = self::slot_counts( (int) $product_id, $horizon );
			if ( ( $booked[ $date . '|' . $slot ] ?? 0 ) >= $capacity ) {
				return new WP_Error( 'hub_cicekci', __( 'Bu teslimat saati doldu. Başka bir saat seçin.', 'hub-entegrasyon' ) );
			}
		}
		$max = isset( $settings['note_max'] ) ? absint( $settings['note_max'] ) : 200;
		if ( $max < 1 || $max > 1000 ) {
			$max = 200;
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $note, 'UTF-8' ) : strlen( $note );
		if ( $len > $max ) {
			return new WP_Error( 'hub_cicekci', sprintf( __( 'Not en fazla %d karakter olabilir.', 'hub-entegrasyon' ), $max ) );
		}
		return array(
			'il'   => $il,
			'ilce' => $ilce,
			'date' => $date,
			'slot' => $slot,
			'note' => $note,
		);
	}

	/**
	 * @param array<string,string> $choice Choice.
	 * @return array<int,array{name:string,value:string}>
	 */
	protected static function lines( $choice ) {
		$date = isset( $choice['date'] ) ? $choice['date'] : '';
		$stamp = strtotime( $date . ' 12:00:00' );
		$when  = $stamp ? wp_date( 'j F Y', $stamp ) : $date;
		$rows  = array(
			array(
				'name'  => __( 'Teslimat bölgesi', 'hub-entegrasyon' ),
				'value' => $choice['ilce'] . '/' . $choice['il'],
			),
			array(
				'name'  => __( 'Teslimat tarihi', 'hub-entegrasyon' ),
				'value' => $when,
			),
			array(
				'name'  => __( 'Teslimat saati', 'hub-entegrasyon' ),
				'value' => $choice['slot'],
			),
		);
		if ( ! empty( $choice['note'] ) ) {
			$rows[] = array(
				'name'  => __( 'Teslimat notu', 'hub-entegrasyon' ),
				'value' => $choice['note'],
			);
		}
		return $rows;
	}

	/**
	 * @return array{il:string,ilce:string}|null
	 */
	protected static function remembered() {
		$saved = null;
		if ( is_user_logged_in() ) {
			$meta = get_user_meta( get_current_user_id(), self::USER, true );
			if ( is_array( $meta ) ) {
				$saved = $meta;
			}
		}
		if ( ! is_array( $saved ) && isset( $_COOKIE['hub_cicekci_loc'] ) ) {
			$cookie = json_decode( wp_unslash( $_COOKIE['hub_cicekci_loc'] ), true );
			if ( is_array( $cookie ) ) {
				$saved = $cookie;
			}
		}
		if ( ! is_array( $saved ) || empty( $saved['il'] ) || empty( $saved['ilce'] ) ) {
			return null;
		}
		$il   = sanitize_text_field( (string) $saved['il'] );
		$ilce = sanitize_text_field( (string) $saved['ilce'] );
		if ( ! self::known( $il, $ilce ) ) {
			return null;
		}
		return array(
			'il'   => $il,
			'ilce' => $ilce,
		);
	}

	/**
	 * @param array<int,array{il:string,ilce:string}> $areas Areas.
	 * @param string                                  $il Province.
	 * @param string                                  $ilce District.
	 * @return bool
	 */
	protected static function area_ok( $areas, $il, $ilce ) {
		foreach ( $areas as $area ) {
			if ( $area['il'] === $il && $area['ilce'] === $ilce ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $il Province.
	 * @param string $ilce District.
	 * @return bool
	 */
	protected static function known( $il, $ilce ) {
		$places = self::places();
		return isset( $places[ $il ] ) && in_array( $ilce, $places[ $il ], true );
	}

	/**
	 * @param array<int,mixed> $areas Raw.
	 * @return array<int,array{il:string,ilce:string}>
	 */
	protected static function clean_areas( $areas ) {
		$out = array();
		$seen = array();
		foreach ( $areas as $area ) {
			if ( ! is_array( $area ) ) {
				continue;
			}
			$il   = isset( $area['il'] ) ? sanitize_text_field( (string) $area['il'] ) : '';
			$ilce = isset( $area['ilce'] ) ? sanitize_text_field( (string) $area['ilce'] ) : '';
			$key  = $il . '|' . $ilce;
			if ( isset( $seen[ $key ] ) || ! self::known( $il, $ilce ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'il'   => $il,
				'ilce' => $ilce,
			);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $slots Raw.
	 * @return array<string,array<int,array{0:string,1:string}>>
	 */
	protected static function clean_slots( $slots ) {
		$out = array();
		foreach ( array( '1', '2', '3', '4', '5', '6', '7' ) as $day ) {
			if ( empty( $slots[ $day ] ) || ! is_array( $slots[ $day ] ) ) {
				continue;
			}
			$list = array();
			foreach ( $slots[ $day ] as $pair ) {
				if ( ! is_array( $pair ) || ! isset( $pair[0], $pair[1] ) ) {
					continue;
				}
				$from = self::clock( (string) $pair[0] );
				$to   = self::clock( (string) $pair[1] );
				if ( '' === $from || '' === $to || $from >= $to ) {
					continue;
				}
				$list[] = array( $from, $to );
			}
			if ( $list ) {
				$out[ $day ] = $list;
			}
		}
		return $out;
	}

	/**
	 * @param string $value Time.
	 * @return string
	 */
	protected static function clock( $value ) {
		$value = trim( $value );
		if ( ! preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $value ) ) {
			return '';
		}
		return $value;
	}

	/**
	 * Parse closed dates textarea into array.
	 *
	 * @param string $raw Newline-separated YYYY-MM-DD dates.
	 * @return array<int,string>
	 */
	protected static function parse_closed_dates( $raw ) {
		$out = array();
		if ( '' === $raw ) {
			return $out;
		}
		$lines = preg_split( '/[\r\n]+/', $raw );
		foreach ( $lines as $line ) {
			$d = trim( $line );
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
				$out[] = $d;
			}
		}
		return $out;
	}

	/**
	 * Count existing orders per date+slot for capacity checking.
	 *
	 * @param int $product_id Product ID.
	 * @param int $horizon Days ahead.
	 * @return array<string,int> "YYYY-MM-DD|HH:MM-HH:MM" => count.
	 */
	protected static function slot_counts( $product_id, $horizon ) {
		$counts = array();
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return $counts;
		}
		$tz    = wp_timezone();
		$start = new DateTimeImmutable( 'today', $tz );
		$end   = $start->modify( '+' . $horizon . ' days' );

		$orders = wc_get_orders( array(
			'limit'        => -1,
			'status'       => array( 'processing', 'on-hold', 'pending', 'completed' ),
			'date_created' => '>=' . $start->modify( '-60 days' )->format( 'Y-m-d' ),
		) );
		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item ) {
				if ( (int) $item->get_product_id() !== $product_id ) {
					continue;
				}
				$date = (string) $item->get_meta( '_hub_cicek_date' );
				$slot = (string) $item->get_meta( '_hub_cicek_slot' );
				if ( '' === $date || '' === $slot ) {
					continue;
				}
				$key = $date . '|' . $slot;
				if ( ! isset( $counts[ $key ] ) ) {
					$counts[ $key ] = 0;
				}
				$counts[ $key ]++;
			}
		}
		return $counts;
	}
}
