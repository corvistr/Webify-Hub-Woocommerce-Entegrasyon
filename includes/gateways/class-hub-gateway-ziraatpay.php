<?php
/**
 * ZiraatPay gateway — Direct POST 3D / HPP.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Ziraatpay
 */
class Hub_Gateway_Ziraatpay extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_ziraatpay';
		$this->method_title       = __( 'ZiraatPay', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — ZiraatPay sanal POS.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$s                 = Hub_Settings::get( 'ziraatpay' );
		$this->enabled     = Hub_Settings::is_enabled( 'ziraatpay' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (ZiraatPay)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'ziraatpay', 'ziraatpay.jpg' );

		add_action( 'woocommerce_api_hub_ziraatpay', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
		add_action( 'wp_ajax_hub_zp_installments', array( $this, 'ajax_installments' ) );
		add_action( 'wp_ajax_nopriv_hub_zp_installments', array( $this, 'ajax_installments' ) );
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
	 * HPP redirect or Direct POST form.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		require_once HUB_PATH . 'includes/api/class-hub-api-ziraatpay.php';
		$s   = Hub_Settings::get( 'ziraatpay' );
		$cb  = WC()->api_request_url( 'hub_ziraatpay' );
		$session = Hub_API_Ziraatpay::session_token( $s, $order, $cb );

		if ( is_wp_error( $session ) ) {
			echo '<div class="woocommerce-error">' . esc_html( $session->get_error_message() ) . '</div>';
			return;
		}

		$token = $session['sessionToken'];
		$mode  = $s['pay_mode'] ?? 'direct3d';

		if ( 'hpp' === $mode ) {
			$hpp = Hub_API_Ziraatpay::hpp_url( $s, $token );
			echo '<p>' . esc_html__( 'ZiraatPay ödeme sayfasına yönlendiriliyorsunuz…', 'hub-entegrasyon' ) . '</p>';
			echo '<script>window.location.href=' . wp_json_encode( $hpp ) . ';</script>';
			echo '<p><a href="' . esc_url( $hpp ) . '">' . esc_html__( 'Devam et', 'hub-entegrasyon' ) . '</a></p>';
			return;
		}

		$action   = Hub_API_Ziraatpay::sale3d_url( $s, $token );
		$inst_on  = 'yes' === ( $s['installment_mode'] ?? 'no' );
		$logo     = Hub_Assets::logo_url( 'ziraatpay', 'ziraatpay.jpg' );

		wp_enqueue_style( 'hub-zp-pay', HUB_URL . 'assets/css/pay-ziraatpay.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-zp-pay', HUB_URL . 'assets/js/pay-ziraatpay.js', array(), HUB_VERSION, true );
		wp_localize_script(
			'hub-zp-pay',
			'hubZpPay',
			array(
				'ajax'        => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'hub_zp_inst' ),
				'installment' => $inst_on ? 'on' : 'off',
			)
		);

		include HUB_PATH . 'includes/gateways/views/pay-ziraatpay.php';
	}

	/**
	 * BIN installment lookup.
	 */
	public function ajax_installments() {
		check_ajax_referer( 'hub_zp_inst', 'nonce' );
		require_once HUB_PATH . 'includes/api/class-hub-api-ziraatpay.php';
		$bin = preg_replace( '/\D+/', '', wp_unslash( $_POST['bin'] ?? '' ) ); // phpcs:ignore
		if ( strlen( $bin ) < 6 ) {
			wp_send_json_success( array( 'counts' => array( 1 ) ) );
		}
		$counts = Hub_API_Ziraatpay::installments( Hub_Settings::get( 'ziraatpay' ), $bin );
		wp_send_json_success( array( 'counts' => $counts ) );
	}

	/**
	 * 3D / HPP return.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-ziraatpay.php';
		$s      = Hub_Pay_Guard::settings_or_die( 'ziraatpay', array( 'secret_key' ) );
		$posted = self::posted();
		$mpid   = $posted['merchantpaymentid'] ?? '';
		$order  = Hub_Pay_Guard::find( '_hub_zp_payment_id', $mpid, $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_API_Ziraatpay::verify_hash( $posted, $s['secret_key'] ) ) {
			Hub_Pay_Guard::back( __( 'Ödeme doğrulanamadı.', 'hub-entegrasyon' ), $order->is_paid() ? null : $order );
		}
		if ( $order->is_paid() ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}

		$code = $posted['responsecode'] ?? '';
		if ( '00' !== $code ) {
			$q = Hub_API_Ziraatpay::query_transaction( $s, $mpid );
			if ( ! is_wp_error( $q ) && self::query_approved( $q ) ) {
				self::complete( $order, $posted, $q );
				wp_safe_redirect( $order->get_checkout_order_received_url() );
				exit;
			}
			$msg = $posted['errormsg'] ?? $posted['pgtranerrortext'] ?? $posted['responsemsg'] ?? __( 'Ödeme reddedildi.', 'hub-entegrasyon' );
			Hub_Pay_Guard::back( $msg, $order );
		}

		self::complete( $order, $posted, array() );
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}

	/**
	 * WooCommerce refund.
	 *
	 * @param int        $order_id Order id.
	 * @param float|null $amount Amount.
	 * @param string     $reason Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_zp', __( 'Sipariş yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-ziraatpay.php';
		$res = Hub_API_Ziraatpay::refund(
			Hub_Settings::get( 'ziraatpay' ),
			(string) $order->get_meta( '_hub_zp_pg_tran_id' ),
			(string) $order->get_meta( '_hub_zp_payment_id' ),
			$amount ? $amount : $order->get_total(),
			$order->get_currency()
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$order->add_order_note( sprintf( __( 'ZiraatPay iade: %s', 'hub-entegrasyon' ), Hub_API_Ziraatpay::amount( $amount ) ) );
		return true;
	}

	/**
	 * Mark paid.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $posted Callback.
	 * @param array    $query Query payload.
	 */
	protected static function complete( $order, $posted, $query ) {
		$pg = $posted['pgtranid'] ?? '';
		if ( ! $pg && ! empty( $query['transactionList'][0]['pgTranId'] ) ) {
			$pg = $query['transactionList'][0]['pgTranId'];
		}
		if ( $pg ) {
			$order->update_meta_data( '_hub_zp_pg_tran_id', $pg );
		}
		if ( ! empty( $posted['sessiontoken'] ) ) {
			$order->update_meta_data( '_hub_zp_session', $posted['sessiontoken'] );
		}
		$order->add_order_note(
			sprintf(
				__( 'ZiraatPay ödeme tamamlandı. %1$s / %2$s', 'hub-entegrasyon' ),
				$posted['merchantpaymentid'] ?? '',
				$pg
			)
		);
		Hub_Pay_Guard::complete( $order, $pg );
	}

	/**
	 * QUERYTRANSACTION approved?
	 *
	 * @param array $res Query.
	 * @return bool
	 */
	protected static function query_approved( $res ) {
		foreach ( ( $res['transactionList'] ?? array() ) as $row ) {
			$type = strtoupper( (string) ( $row['transactionType'] ?? 'SALE' ) );
			if ( 'AP' === ( $row['transactionStatus'] ?? '' ) && ! in_array( $type, array( 'REFUND', 'VOID' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Flatten GET+POST (case-insensitive keys).
	 *
	 * @return array<string,string>
	 */
	protected static function posted() {
		$raw = array_merge( wp_unslash( $_GET ), wp_unslash( $_POST ) ); // phpcs:ignore
		$out = array();
		foreach ( $raw as $key => $value ) {
			if ( is_array( $value ) ) {
				continue;
			}
			$out[ strtolower( (string) $key ) ] = sanitize_text_field( (string) $value );
		}
		return $out;
	}
}
