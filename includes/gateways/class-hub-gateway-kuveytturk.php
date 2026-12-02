<?php
/**
 * Kuveyt Türk KTPay gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Kuveytturk
 */
class Hub_Gateway_Kuveytturk extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_kuveytturk';
		$this->method_title       = __( 'Kuveyt Türk KTPay', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Kuveyt Türk sanal POS.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$s                 = Hub_Settings::get( 'kuveytturk' );
		$this->enabled     = Hub_Settings::is_enabled( 'kuveytturk' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (Kuveyt Türk)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'kuveytturk', 'kuveytturk.jpg' );

		add_action( 'woocommerce_api_hub_kuveytturk', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
		add_action( 'wp_ajax_hub_kt_onus', array( $this, 'ajax_onus' ) );
		add_action( 'wp_ajax_nopriv_hub_kt_onus', array( $this, 'ajax_onus' ) );
	}

	/**
	 * Admin.
	 */
	public function admin_options() {
		echo '<h2>' . esc_html( $this->method_title ) . '</h2>';
		echo '<p>' . esc_html__( 'Ayarlar Entegrasyon Merkezi panelinden yönetilir.', 'hub-entegrasyon' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=hub-entegrasyon' ) ) . '">' . esc_html__( 'Panele git', 'hub-entegrasyon' ) . '</a></p>';
	}

	/**
	 * Start payment.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		return array(
			'result'   => 'success',
			'redirect' => $order->get_checkout_payment_url( true ),
		);
	}

	/**
	 * Card form + pay.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		if ( ! empty( $_POST['hub_kt_pay'] ) && (int) ( $_POST['order-id'] ?? 0 ) === (int) $order_id ) { // phpcs:ignore
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hub_kt_nonce'] ?? '' ) ), 'hub_kt_pay_' . $order_id ) ) { // phpcs:ignore
				wc_add_notice( __( 'Güvenlik doğrulaması başarısız.', 'hub-entegrasyon' ), 'error' );
			} else {
				$this->pay( $order );
				return;
			}
		}

		require_once HUB_PATH . 'includes/api/class-hub-api-kuveytturk.php';
		$s          = Hub_Settings::get( 'kuveytturk' );
		$inst_on    = 'yes' === ( $s['installment_mode'] ?? 'no' );
		$rates      = $inst_on ? Hub_API_Kuveytturk::price_table( (float) $order->get_total() ) : array();
		$has_rates  = $inst_on && count( $rates ) > 1;

		wp_enqueue_style( 'hub-kt-pay', HUB_URL . 'assets/css/pay-kuveytturk.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-kt-pay', HUB_URL . 'assets/js/pay-kuveytturk.js', array(), HUB_VERSION, true );
		wp_localize_script(
			'hub-kt-pay',
			'hubKtPay',
			array(
				'ajax'          => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'hub_kt_onus' ),
				'installment'   => $has_rates ? 'on' : 'off',
				'needOnus'      => $has_rates,
			)
		);

		include HUB_PATH . 'includes/gateways/views/pay-kuveytturk.php';
	}

	/**
	 * On-us card check.
	 */
	public function ajax_onus() {
		check_ajax_referer( 'hub_kt_onus', 'nonce' );
		require_once HUB_PATH . 'includes/api/class-hub-api-kuveytturk.php';
		$card = preg_replace( '/\D+/', '', wp_unslash( $_POST['card'] ?? '' ) ); // phpcs:ignore
		if ( strlen( $card ) < 8 ) {
			wp_send_json_success( array( 'onus' => false ) );
		}
		$onus = Hub_API_Kuveytturk::is_onus( Hub_Settings::get( 'kuveytturk' ), $card );
		wp_send_json_success( array( 'onus' => $onus ) );
	}

	/**
	 * Process posted card.
	 *
	 * @param WC_Order $order Order.
	 */
	protected function pay( $order ) {
		require_once HUB_PATH . 'includes/api/class-hub-api-kuveytturk.php';
		$s = Hub_Settings::get( 'kuveytturk' );

		$holder  = sanitize_text_field( wp_unslash( $_POST['card-holder'] ?? '' ) ); // phpcs:ignore
		$pan     = preg_replace( '/\D+/', '', wp_unslash( $_POST['card-number'] ?? '' ) ); // phpcs:ignore
		$exp     = sanitize_text_field( wp_unslash( $_POST['card-expire-date'] ?? '' ) ); // phpcs:ignore
		$cvv     = sanitize_text_field( wp_unslash( $_POST['card-cvv'] ?? '' ) ); // phpcs:ignore
		$inst    = max( 1, absint( $_POST['installment'] ?? 1 ) ); // phpcs:ignore
		$parts   = explode( '/', $exp );
		$month   = isset( $parts[0] ) ? preg_replace( '/\D+/', '', $parts[0] ) : '';
		$year    = isset( $parts[1] ) ? preg_replace( '/\D+/', '', $parts[1] ) : '';

		if ( strlen( $pan ) < 15 || strlen( $month ) !== 2 || strlen( $year ) !== 2 || strlen( $cvv ) < 3 || ! $holder ) {
			wc_add_notice( __( 'Kart bilgilerini kontrol edin.', 'hub-entegrasyon' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		if ( $order->is_paid() ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}

		// A retry must not stack the installment fee of the previous attempt.
		$removed = false;
		foreach ( $order->get_items( 'fee' ) as $item_id => $item ) {
			if ( 'yes' === $item->get_meta( '_hub_kt_fee' ) ) {
				$order->remove_item( $item_id );
				$removed = true;
			}
		}
		if ( $removed ) {
			$order->calculate_totals( false );
		}
		$order->delete_meta_data( '_hub_kt_installment' );

		$base  = (float) $order->get_total();
		if ( $inst > 1 ) {
			$table = 'yes' === ( $s['installment_mode'] ?? 'no' ) ? Hub_API_Kuveytturk::price_table( $base ) : array();
			if ( empty( $table[ $inst ]['active'] ) ) {
				wc_add_notice( __( 'Seçilen taksit kullanılamıyor.', 'hub-entegrasyon' ), 'error' );
				wp_safe_redirect( wc_get_checkout_url() );
				exit;
			}
		}
		$total = Hub_API_Kuveytturk::total_with_rate( $base, $inst );
		if ( $inst > 1 && (float) $total > $base ) {
			$diff = (float) $total - $base;
			$fee  = new WC_Order_Item_Fee();
			$fee->set_name( sprintf( __( 'Taksit (%s)', 'hub-entegrasyon' ), $inst ) );
			$fee->set_amount( $diff );
			$fee->set_total( $diff );
			$fee->set_tax_status( 'none' );
			$fee->add_meta_data( '_hub_kt_fee', 'yes', true );
			$order->add_item( $fee );
			$order->calculate_totals( false );
			$order->update_meta_data( '_hub_kt_installment', $inst );
		}
		$order->update_meta_data( '_hub_kt_started', 'yes' );
		$order->save();

		$threshold = (float) ( $s['td_overamount'] ?? 0 );
		$force_3d  = 'yes' === ( $s['td_mode'] ?? 'yes' );
		$use_3d    = $force_3d || ( $threshold > 0 && (float) $total > $threshold );

		$cb = WC()->api_request_url( 'hub_kuveytturk' );
		$params = array(
			'merchant_id'        => $s['merchant_id'],
			'customer_id'        => $s['customer_id'],
			'api_user_name'      => $s['api_username'],
			'api_user_password'  => $s['api_password'],
			'success_url'        => $use_3d ? add_query_arg( 'action', 'success', $cb ) : '',
			'fail_url'           => $use_3d ? add_query_arg( 'action', 'fail', $cb ) : '',
			'merchant_order_id'  => 'WC-' . $order->get_id(),
			'amount'             => $total,
			'installment_count'  => $inst,
			'currency_code'      => Hub_API_Kuveytturk::currency_code( $order->get_currency() ),
			'customer_ip'        => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
			'customer_mail'      => $order->get_billing_email(),
			'phone_number'       => $order->get_billing_phone(),
			'card_holder_name'   => $holder,
			'card_number'        => $pan,
			'card_expire_month'  => $month,
			'card_expire_year'   => $year,
			'card_cvv'           => $cvv,
		);

		if ( $use_3d ) {
			$result = Hub_API_Kuveytturk::pay_3d( $params, $s );
			if ( is_wp_error( $result ) ) {
				$order->add_order_note( $result->get_error_message() );
				wc_add_notice( $result->get_error_message(), 'error' );
				wp_safe_redirect( wc_get_checkout_url() );
				exit;
			}
			$html = $result['html'];
			if ( 0 === strpos( ltrim( $html ), '{' ) ) {
				$json = json_decode( $html, true );
				if ( is_array( $json ) && empty( $json['Success'] ) ) {
					$msg = $json['ResponseMessage'] ?? __( '3D başlatılamadı.', 'hub-entegrasyon' );
					$order->add_order_note( $msg );
					wc_add_notice( $msg, 'error' );
					wp_safe_redirect( wc_get_checkout_url() );
					exit;
				}
			}
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		$result = Hub_API_Kuveytturk::pay_non3d( $params, $s );
		if ( is_wp_error( $result ) ) {
			$order->add_order_note( $result->get_error_message() );
			wc_add_notice( $result->get_error_message(), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		$order->add_order_note( sprintf( __( 'Kuveyt Türk ödeme tamamlandı. %s', 'hub-entegrasyon' ), $params['merchant_order_id'] ) );
		Hub_Pay_Guard::complete( $order );
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}

	/**
	 * 3D return / provision.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-kuveytturk.php';
		$s      = Hub_Pay_Guard::settings_or_die( 'kuveytturk', array( 'api_password' ) );
		$action = sanitize_text_field( wp_unslash( $_GET['action'] ?? 'fail' ) ); // phpcs:ignore
		$moid   = sanitize_text_field( wp_unslash( $_POST['Result_MerchantOrderId'] ?? '' ) ); // phpcs:ignore
		$order  = preg_match( '/^WC-(\d+)$/', $moid, $m ) ? wc_get_order( (int) $m[1] ) : false;

		if ( ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( $order->is_paid() ) {
			Hub_Pay_Guard::already_paid( $order );
		}
		// One answer per started payment, so the public URL cannot flood the order notes.
		if ( 'yes' !== $order->get_meta( '_hub_kt_started' ) ) {
			Hub_Pay_Guard::back( __( 'Ödeme oturumu bulunamadı. Yeniden deneyin.', 'hub-entegrasyon' ) );
		}

		if ( 'success' !== $action ) {
			$order->delete_meta_data( '_hub_kt_started' );
			$order->save();
			$msg = sanitize_text_field( wp_unslash( $_POST['ResponseMessage'] ?? __( '3D doğrulama başarısız.', 'hub-entegrasyon' ) ) ); // phpcs:ignore
			$order->add_order_note( $msg );
			wc_add_notice( $msg, 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		$prov = Hub_API_Kuveytturk::provision(
			array(
				'environment'        => Hub_API_Kuveytturk::is_live( $s ) ? 'PROD' : 'TEST',
				'md'                 => sanitize_text_field( wp_unslash( $_POST['Result_MD'] ?? '' ) ), // phpcs:ignore
				'merchant_id'        => $s['merchant_id'],
				'customer_id'        => $s['customer_id'],
				'amount'             => $order->get_total(),
				'order_id'           => sanitize_text_field( wp_unslash( $_POST['Result_OrderId'] ?? '' ) ), // phpcs:ignore
				'merchant_order_id'  => $moid,
				'api_user_name'      => $s['api_username'],
				'api_user_password'  => $s['api_password'],
			),
			$s
		);

		if ( is_wp_error( $prov ) ) {
			$order->add_order_note( $prov->get_error_message() );
			wc_add_notice( $prov->get_error_message(), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}

		$order->add_order_note( sprintf( __( 'Kuveyt Türk 3D ödeme tamamlandı. %s', 'hub-entegrasyon' ), $moid ) );
		Hub_Pay_Guard::complete( $order );
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}
}
