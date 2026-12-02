<?php
/**
 * Moka United hosted payment.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_Gateway_Moka extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'hub_moka';
		$this->method_title       = 'Moka United';
		$this->method_description = __( 'Moka United ortak ödeme sayfası.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );
		$this->init_form_fields();
		$this->init_settings();
		$settings          = Hub_Settings::get( 'moka' );
		$this->enabled     = Hub_Settings::is_enabled( 'moka' ) ? 'yes' : 'no';
		$this->title       = $settings['title'] ? $settings['title'] : $this->method_title;
		$this->description = $settings['description'];
		$this->icon        = Hub_Assets::logo_url( 'moka' );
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
		require_once HUB_PATH . 'includes/api/class-hub-api-moka.php';
		$order    = wc_get_order( $order_id );
		$settings = Hub_Settings::get( 'moka' );
		$currency = Hub_API_Moka::currency( $order->get_currency() );
		if ( is_wp_error( $currency ) ) {
			wc_add_notice( $currency->get_error_message(), 'error' );
			return;
		}
		$oid    = Hub_API_Moka::oid( $order->get_id() );
		$amount = number_format( (float) $order->get_total(), 2, '.', '' );
		$order->update_meta_data( '_hub_moka_oid', $oid );
		$order->update_meta_data( '_hub_moka_amount', $amount );
		$order->delete_meta_data( '_hub_moka_code' );
		$order->save();
		$buyer = array(
			'BuyerFullName' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'BuyerAddress'  => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_city() ),
		);
		if ( is_email( $order->get_billing_email() ) ) {
			$buyer['BuyerEmail'] = $order->get_billing_email();
		}
		$phone = self::phone( $order->get_billing_phone() );
		if ( $phone ) {
			$buyer['BuyerGsmNumber'] = $phone;
		}
		$started = Hub_API_Moka::start(
			$settings,
			array(
				'amount'      => $amount,
				'currency'    => $currency,
				'oid'         => $oid,
				'redirect'    => WC()->api_request_url( $this->id ),
				'description' => substr( 'Sipariş ' . $order->get_order_number(), 0, 200 ),
				'buyer'       => $buyer,
			)
		);
		if ( is_wp_error( $started ) ) {
			wc_add_notice( $started->get_error_message(), 'error' );
			return;
		}
		$order->update_meta_data( '_hub_moka_code', $started['code'] );
		$order->save();
		$url = $started['url'];
		include HUB_PATH . 'includes/gateways/views/pay-moka.php';
	}

	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-moka.php';
		Hub_Pay_Guard::settings_or_die( 'moka' );
		$posted = array_filter( wp_unslash( $_POST ), 'is_scalar' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$oid    = isset( $posted['OtherTrxCode'] ) ? sanitize_text_field( $posted['OtherTrxCode'] ) : '';
		$order  = Hub_Pay_Guard::find( '_hub_moka_oid', $oid, $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		$result = Hub_API_Moka::finish(
			$posted,
			(string) $order->get_meta( '_hub_moka_code' ),
			(string) $order->get_meta( '_hub_moka_oid' )
		);
		if ( is_wp_error( $result ) ) {
			if ( $order->is_paid() ) {
				Hub_Pay_Guard::already_paid( $order );
			}
			// Only a signed decline may change the order.
			if ( 'hub_moka_declined' === $result->get_error_code() ) {
				$order->update_status( 'failed', sanitize_text_field( $result->get_error_message() ) );
			}
			Hub_Pay_Guard::back( $result->get_error_message() );
		}
		if ( $order->is_paid() ) {
			wp_safe_redirect( $this->get_return_url( $order ) );
			exit;
		}
		$trx = isset( $posted['trxCode'] ) ? sanitize_text_field( $posted['trxCode'] ) : '';
		$order->update_meta_data( '_hub_moka_trx', $trx );
		$order->add_order_note( __( 'Moka ödemeyi onayladı.', 'hub-entegrasyon' ) );
		Hub_Pay_Guard::complete( $order, $trx ? $trx : $oid, (float) $order->get_meta( '_hub_moka_amount' ) );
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
		require_once HUB_PATH . 'includes/api/class-hub-api-moka.php';
		unset( $reason );
		$order  = wc_get_order( $order_id );
		$trx    = (string) $order->get_meta( '_hub_moka_trx' );
		$stored = (string) $order->get_meta( '_hub_moka_amount' );
		$paid   = $order->get_date_paid();
		$full   = abs( (float) $amount - (float) $stored ) < 0.001;
		$void   = $paid && $paid->date_i18n( 'Y-m-d' ) === wp_date( 'Y-m-d' ) && (int) wp_date( 'G' ) < 22 && $full;
		return Hub_API_Moka::refund(
			Hub_Settings::get( 'moka' ),
			$trx,
			number_format( (float) $amount, 2, '.', '' ),
			(string) $order->get_customer_ip_address(),
			$void
		);
	}

	/**
	 * @param string $phone Phone.
	 * @return string
	 */
	protected static function phone( $phone ) {
		$digits = preg_replace( '/\D+/', '', (string) $phone );
		if ( 12 === strlen( $digits ) && 0 === strpos( $digits, '90' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( 11 === strlen( $digits ) && 0 === strpos( $digits, '0' ) ) {
			$digits = substr( $digits, 1 );
		}
		return 10 === strlen( $digits ) ? $digits : '';
	}
}
