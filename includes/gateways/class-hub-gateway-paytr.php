<?php
/**
 * PayTR iFrame gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Paytr
 */
class Hub_Gateway_Paytr extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_paytr';
		$this->method_title       = __( 'PayTR', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — PayTR iFrame veya Direkt API.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$s                 = Hub_Settings::get( 'paytr' );
		$this->enabled     = Hub_Settings::is_enabled( 'paytr' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (PayTR)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'paytr', 'paytr.jpg' );

		add_action( 'woocommerce_api_hub_paytr', array( $this, 'handle_return' ) );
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
	 * Iframe.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-paytr.php';
		$s   = Hub_Settings::get( 'paytr' );
		$oid = Hub_Pay_Guard::oid( $order->get_id() );
		$order->update_meta_data( '_hub_paytr_oid', $oid );
		$order->save();
		$base = WC()->api_request_url( 'hub_paytr' );
		$ok   = add_query_arg( array( 'hub_order' => $order->get_id(), 'hub_key' => $order->get_order_key(), 'hub_back' => 'ok' ), $base );
		$fail = add_query_arg( array( 'hub_order' => $order->get_id(), 'hub_back' => 'fail' ), $base );
		$logo  = $this->icon;
		$title = __( 'PayTR güvenli ödeme', 'hub-entegrasyon' );
		$mode  = $s['pay_mode'] ?? 'iframe';

		if ( 'iframe' !== $mode ) {
			$fields = Hub_API_Paytr::direct_fields( $s, $order, $oid, $ok, $fail, 'nonsecure' === $mode ? '1' : '0' );
			if ( is_wp_error( $fields ) ) {
				echo '<p>' . esc_html( $fields->get_error_message() ) . '</p>';
				return;
			}
			$url = Hub_API_Paytr::DIRECT_URL;
			include HUB_PATH . 'includes/gateways/views/pay-paytr-direct.php';
			return;
		}

		$res = Hub_API_Paytr::token( $s, $order, $oid, $ok, $fail );
		if ( is_wp_error( $res ) ) {
			echo '<p>' . esc_html( $res->get_error_message() ) . '</p>';
			return;
		}
		$url = $res['url'];
		include HUB_PATH . 'includes/gateways/views/pay-paytr.php';
	}

	/**
	 * Server notification and browser return.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-paytr.php';
		$posted = self::posted();
		$s      = Hub_Pay_Guard::settings_or_die( 'paytr', array( 'merchant_key', 'merchant_salt' ) );

		if ( ! empty( $posted['hash'] ) && ! empty( $posted['merchant_oid'] ) ) {
			// A reloaded payment page creates a new number, so an earlier one may be the paid one.
			$signed = Hub_API_Paytr::verify( $posted, $s['merchant_key'], $s['merchant_salt'] );
			$order  = $signed && preg_match( '/^H(\d+)T/', $posted['merchant_oid'], $m ) ? wc_get_order( (int) $m[1] ) : false;
			if ( ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() ) {
				status_header( 400 );
				echo 'PAYTR notification failed';
				exit;
			}
			if ( ! $order->is_paid() && 'success' === ( $posted['status'] ?? '' ) ) {
				$order->update_meta_data( '_hub_paytr_oid', $posted['merchant_oid'] );
				$order->add_order_note( __( 'PayTR bildirimi onaylandı.', 'hub-entegrasyon' ) );
				Hub_Pay_Guard::complete( $order, $posted['merchant_oid'], (float) ( $posted['total_amount'] ?? 0 ) / 100 );
			} elseif ( ! $order->is_paid() && 'failed' === ( $posted['status'] ?? '' ) ) {
				$order->add_order_note( sanitize_text_field( $posted['failed_reason_msg'] ?? __( 'PayTR ödeme başarısız.', 'hub-entegrasyon' ) ) );
			}
			status_header( 200 );
			echo 'OK';
			exit;
		}

		// Browser return: only someone holding the order key may see the order.
		$order = wc_get_order( absint( $posted['hub_order'] ?? 0 ) );
		$known = $order instanceof WC_Order && $this->id === $order->get_payment_method() && hash_equals( (string) $order->get_order_key(), (string) ( $posted['hub_key'] ?? '' ) );
		if ( $known && ( $order->is_paid() || 'ok' === ( $posted['hub_back'] ?? '' ) ) ) {
			// The notification may arrive a few seconds later; checkout would invite a second payment.
			if ( WC()->cart ) {
				WC()->cart->empty_cart();
			}
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		if ( 'fail' === ( $posted['hub_back'] ?? '' ) ) {
			wc_add_notice( __( 'Ödeme tamamlanmadı.', 'hub-entegrasyon' ), 'error' );
		} else {
			wc_add_notice( __( 'PayTR bildirimi bekleniyor. Onay gelince sipariş güncellenir.', 'hub-entegrasyon' ), 'notice' );
		}
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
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
			return new WP_Error( 'hub_paytr', __( 'Sipariş yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-paytr.php';
		$amt = $amount ? $amount : $order->get_total();
		$res = Hub_API_Paytr::refund( Hub_Settings::get( 'paytr' ), (string) $order->get_meta( '_hub_paytr_oid' ), $amt );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$order->add_order_note( sprintf( __( 'PayTR iade: %s', 'hub-entegrasyon' ), Hub_API_Paytr::money( $amt ) ) );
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
				$out[ (string) $key ] = (string) $value;
			}
		}
		return $out;
	}
}
