<?php
/**
 * iyzico Checkout Form gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Iyzico
 */
class Hub_Gateway_Iyzico extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_iyzico';
		$this->method_title       = __( 'iyzico', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — iyzico Checkout Form.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$s                 = Hub_Settings::get( 'iyzico' );
		$this->enabled     = Hub_Settings::is_enabled( 'iyzico' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (iyzico)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'iyzico', 'iyzico.jpg' );

		add_action( 'woocommerce_api_hub_iyzico', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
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
	 * Redirect to iyzico.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-iyzico.php';
		$s    = Hub_Settings::get( 'iyzico' );
		$conv = Hub_Pay_Guard::oid( $order->get_id() );
		$order->update_meta_data( '_hub_iyzico_conv', $conv );
		$order->save();
		$cb  = add_query_arg( 'hub_conv', $conv, WC()->api_request_url( 'hub_iyzico' ) );
		$res = Hub_API_Iyzico::initialize( $s, $order, $cb, $conv );
		if ( is_wp_error( $res ) ) {
			echo '<p>' . esc_html( $res->get_error_message() ) . '</p>';
			return;
		}
		$order->update_meta_data( '_hub_iyzico_token', (string) ( $res['token'] ?? '' ) );
		$order->save();
		$url    = $res['paymentPageUrl'];
		$fields = array();
		$method = 'get';
		$logo   = $this->icon;
		$title  = __( 'iyzico güvenli ödeme', 'hub-entegrasyon' );
		$brand  = '#2F6BFF';
		include HUB_PATH . 'includes/gateways/views/pay-iyzico.php';
	}

	/**
	 * Token callback.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-iyzico.php';
		$s      = Hub_Pay_Guard::settings_or_die( 'iyzico', array( 'secret_key' ) );
		$posted = self::posted();
		$token  = $posted['token'] ?? '';
		$conv   = $posted['hub_conv'] ?? ( $posted['conversationId'] ?? '' );
		$order  = Hub_Pay_Guard::find( '_hub_iyzico_conv', $conv, $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		// A token from another, cheaper payment must not complete this order.
		$known = (string) $order->get_meta( '_hub_iyzico_token' );
		if ( '' === $known || ! hash_equals( $known, $token ) ) {
			Hub_Pay_Guard::back( __( 'Ödeme doğrulanamadı.', 'hub-entegrasyon' ) );
		}
		if ( $order->is_paid() ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		$res = Hub_API_Iyzico::retrieve( $s, $token, $conv );
		if ( ! is_wp_error( $res ) && Hub_API_Iyzico::paid( $res ) && Hub_API_Iyzico::matches( $res, $order, $conv ) ) {
			$order->update_meta_data( '_hub_iyzico_payment_id', $res['paymentId'] ?? '' );
			$txn = $res['itemTransactions'][0]['paymentTransactionId'] ?? '';
			if ( $txn ) {
				$order->update_meta_data( '_hub_iyzico_txn_id', $txn );
			}
			$order->add_order_note( sprintf( __( 'iyzico ödemesi tamamlandı. %s', 'hub-entegrasyon' ), $res['paymentId'] ?? '' ) );
			Hub_Pay_Guard::complete( $order, $res['paymentId'] ?? '' );
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		$msg = is_wp_error( $res ) ? $res->get_error_message() : ( $res['errorMessage'] ?? __( 'Ödeme reddedildi.', 'hub-entegrasyon' ) );
		Hub_Pay_Guard::back( $msg, $order );
	}

	/**
	 * Refund.
	 *
	 * @param int        $order_id Order id.
	 * @param float|null $amount Amount.
	 * @param string     $reason Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_iyzico', __( 'Sipariş yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-iyzico.php';
		$amt  = $amount ? $amount : $order->get_total();
		$full = abs( (float) $amt - (float) $order->get_total() ) < 0.009;
		$res  = Hub_API_Iyzico::refund(
			Hub_Settings::get( 'iyzico' ),
			(string) $order->get_meta( '_hub_iyzico_payment_id' ),
			(string) $order->get_meta( '_hub_iyzico_txn_id' ),
			$amt,
			$order->get_currency(),
			$full
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$order->add_order_note( sprintf( __( 'iyzico iade: %s', 'hub-entegrasyon' ), Hub_API_Iyzico::money( $amt ) ) );
		return true;
	}

	/**
	 * Request bag.
	 *
	 * @return array<string,string>
	 */
	protected static function posted() {
		$raw = array_merge( wp_unslash( $_GET ), wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$out = array();
		foreach ( $raw as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$out[ (string) $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $out;
	}
}
