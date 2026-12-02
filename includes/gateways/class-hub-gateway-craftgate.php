<?php
/**
 * Craftgate hosted checkout gateway.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_Gateway_Craftgate extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'hub_craftgate';
		$this->method_title       = 'Craftgate';
		$this->method_description = __( 'Craftgate ortak ödeme sayfası.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );
		$this->init_form_fields();
		$this->init_settings();
		$settings          = Hub_Settings::get( 'craftgate' );
		$this->enabled     = Hub_Settings::is_enabled( 'craftgate' ) ? 'yes' : 'no';
		$this->title       = $settings['title'] ? $settings['title'] : 'Craftgate';
		$this->description = $settings['description'];
		$this->icon        = Hub_Assets::logo_url( 'craftgate' );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt' ) );
		add_action( 'woocommerce_api_' . $this->id, array( $this, 'handle_return' ) );
	}

	public function init_form_fields() {
		$this->form_fields = array();
	}

	public function admin_options() {
		echo '<p>' . esc_html__( 'Bu ödeme yöntemi Entegrasyon Merkezi üzerinden yönetilir.', 'hub-entegrasyon' ) . '</p>';
	}

	/**
	 * @param int $order_id Order.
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
	 * @param int $order_id Order.
	 */
	public function receipt( $order_id ) {
		require_once HUB_PATH . 'includes/api/class-hub-api-craftgate.php';
		$order    = wc_get_order( $order_id );
		$settings = Hub_Settings::get( 'craftgate' );
		$currency = Hub_API_Craftgate::currency( $order->get_currency() );
		if ( is_wp_error( $currency ) ) {
			wc_add_notice( $currency->get_error_message(), 'error' );
			return;
		}
		$conversation = Hub_API_Craftgate::conversation( $order->get_id() );
		$amount       = number_format( (float) $order->get_total(), 2, '.', '' );
		$order->update_meta_data( '_hub_craftgate_conversation', $conversation );
		$order->update_meta_data( '_hub_craftgate_amount', $amount );
		$order->update_meta_data( '_hub_craftgate_currency', $currency );
		$order->save();
		$started = Hub_API_Craftgate::start(
			$settings,
			array(
				'amount'       => $amount,
				'currency'     => $currency,
				'conversation' => $conversation,
				'callback'     => WC()->api_request_url( $this->id ),
				'name'         => substr( 'Sipariş ' . $order->get_order_number(), 0, 100 ),
			)
		);
		if ( is_wp_error( $started ) ) {
			wc_add_notice( $started->get_error_message(), 'error' );
			return;
		}
		$order->update_meta_data( '_hub_craftgate_token', $started['token'] );
		$order->save();
		$url = $started['url'];
		include HUB_PATH . 'includes/gateways/views/pay-craftgate.php';
	}

	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-craftgate.php';
		$settings = Hub_Pay_Guard::settings_or_die( 'craftgate' );
		$posted   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$token    = isset( $posted['token'] ) && is_scalar( $posted['token'] ) ? sanitize_text_field( $posted['token'] ) : '';
		if ( '' === $token && isset( $_GET['token'] ) && is_scalar( $_GET['token'] ) ) {
			$token = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		}
		$order = Hub_Pay_Guard::find( '_hub_craftgate_token', $token, $this->id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( $order->is_paid() ) {
			Hub_Pay_Guard::already_paid( $order );
		}
		$result = Hub_API_Craftgate::finish(
			$settings,
			$token,
			(string) $order->get_meta( '_hub_craftgate_conversation' ),
			(string) $order->get_meta( '_hub_craftgate_amount' )
		);
		if ( is_wp_error( $result ) ) {
			// The return itself is unsigned, so it must not change the order status.
			Hub_Pay_Guard::back( $result->get_error_message(), $order );
		}
		$order->update_meta_data( '_hub_craftgate_payment_id', $result['payment_id'] );
		$order->update_meta_data( '_hub_craftgate_transaction_id', $result['transaction_id'] );
		$order->save();
		Hub_Pay_Guard::complete( $order, $result['payment_id'], (float) $order->get_meta( '_hub_craftgate_amount' ) );
		$order->add_order_note( __( 'Craftgate ödemeyi onayladı.', 'hub-entegrasyon' ) );
		wp_safe_redirect( $this->get_return_url( $order ) );
		exit;
	}

	/**
	 * @param int    $order_id Order.
	 * @param float  $amount   Amount.
	 * @param string $reason   Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		require_once HUB_PATH . 'includes/api/class-hub-api-craftgate.php';
		unset( $reason );
		$order  = wc_get_order( $order_id );
		$stored = (float) $order->get_meta( '_hub_craftgate_amount' );
		$full   = abs( (float) $amount - $stored ) < 0.02;
		return Hub_API_Craftgate::refund(
			Hub_Settings::get( 'craftgate' ),
			(string) $order->get_meta( '_hub_craftgate_payment_id' ),
			(string) $order->get_meta( '_hub_craftgate_transaction_id' ),
			number_format( (float) $amount, 2, '.', '' ),
			$full
		);
	}
}
