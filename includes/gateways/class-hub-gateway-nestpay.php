<?php
/**
 * NestPay hosted gateways.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_Gateway_Nestpay extends WC_Payment_Gateway {

	/**
	 * Registry and settings id.
	 *
	 * @var string
	 */
	protected $bank = '';

	public function __construct() {
		$this->id                 = 'hub_' . $this->bank;
		$meta                     = Hub_Registry::get( $this->bank );
		$this->method_title       = $meta ? $meta['name'] : $this->bank;
		$this->method_description = $meta ? $meta['description'] : '';
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );
		$this->init_form_fields();
		$this->init_settings();
		$settings       = Hub_Settings::get( $this->bank );
		$this->enabled  = Hub_Settings::is_enabled( $this->bank ) ? 'yes' : 'no';
		$this->title    = $settings['title'] ? $settings['title'] : $this->method_title;
		$this->description = $settings['description'];
		$this->icon     = Hub_Assets::logo_url( $this->bank );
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
		require_once HUB_PATH . 'includes/api/class-hub-api-nestpay.php';
		$order    = wc_get_order( $order_id );
		$settings = Hub_Settings::get( $this->bank );
		$currency = Hub_API_Nestpay::currency( $order->get_currency() );
		if ( is_wp_error( $currency ) ) {
			wc_add_notice( $currency->get_error_message(), 'error' );
			return;
		}
		$oid    = Hub_API_Nestpay::oid( $order->get_id() );
		$amount = number_format( (float) $order->get_total(), 2, '.', '' );
		$order->update_meta_data( '_hub_' . $this->bank . '_oid', $oid );
		$order->update_meta_data( '_hub_' . $this->bank . '_amount', $amount );
		$order->update_meta_data( '_hub_' . $this->bank . '_currency', $currency );
		$order->save();
		$back = WC()->api_request_url( $this->id );
		$form = Hub_API_Nestpay::fields(
			$settings,
			$this->bank,
			array(
				'oid'      => $oid,
				'amount'   => $amount,
				'currency' => $currency,
				'ok'       => $back,
				'fail'     => $back,
			)
		);
		if ( is_wp_error( $form ) ) {
			wc_add_notice( $form->get_error_message(), 'error' );
			return;
		}
		include HUB_PATH . 'includes/gateways/views/pay-nestpay.php';
	}

	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-nestpay.php';
		$settings = Hub_Pay_Guard::settings_or_die( $this->bank, array( 'store_key' ) );
		$posted   = array_filter( wp_unslash( $_POST ), 'is_scalar' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$oid      = isset( $posted['oid'] ) ? sanitize_text_field( $posted['oid'] ) : '';
		$order    = Hub_Pay_Guard::find( '_hub_' . $this->bank . '_oid', $oid, $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_API_Nestpay::signed( $settings, $posted ) ) {
			Hub_Pay_Guard::back( __( 'Banka dönüş imzası uyuşmuyor.', 'hub-entegrasyon' ), $order );
		}
		if ( $order->is_paid() ) {
			wp_safe_redirect( $this->get_return_url( $order ) );
			exit;
		}
		$amount = (string) $order->get_meta( '_hub_' . $this->bank . '_amount' );
		$result = Hub_API_Nestpay::finish( $settings, $posted, (string) $order->get_meta( '_hub_' . $this->bank . '_oid' ), $amount );
		if ( is_wp_error( $result ) ) {
			$order->update_status( 'failed', sanitize_text_field( $result->get_error_message() ) );
			Hub_Pay_Guard::back( $result->get_error_message() );
		}
		$order->add_order_note( __( 'Banka ödemeyi onayladı.', 'hub-entegrasyon' ) );
		Hub_Pay_Guard::complete( $order, isset( $posted['TransId'] ) ? sanitize_text_field( $posted['TransId'] ) : $oid, (float) $amount );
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
		require_once HUB_PATH . 'includes/api/class-hub-api-nestpay.php';
		unset( $reason );
		$order    = wc_get_order( $order_id );
		$settings = Hub_Settings::get( $this->bank );
		$oid      = (string) $order->get_meta( '_hub_' . $this->bank . '_oid' );
		$currency = (string) $order->get_meta( '_hub_' . $this->bank . '_currency' );
		$stored   = (string) $order->get_meta( '_hub_' . $this->bank . '_amount' );
		$paid     = $order->get_date_paid();
		$same_day = $paid && $paid->date_i18n( 'Y-m-d' ) === wp_date( 'Y-m-d' );
		$full     = abs( (float) $amount - (float) $stored ) < 0.001;
		return Hub_API_Nestpay::refund(
			$settings,
			$this->bank,
			$oid,
			number_format( (float) $amount, 2, '.', '' ),
			$currency,
			$same_day && $full
		);
	}
}

class Hub_Gateway_Isbank extends Hub_Gateway_Nestpay {
	protected $bank = 'isbank';
}

class Hub_Gateway_Teb extends Hub_Gateway_Nestpay {
	protected $bank = 'teb';
}

class Hub_Gateway_Turkiyefinans extends Hub_Gateway_Nestpay {
	protected $bank = 'turkiyefinans';
}

class Hub_Gateway_Ziraatbank extends Hub_Gateway_Nestpay {
	protected $bank = 'ziraatbank';
}
