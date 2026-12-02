<?php
/**
 * Tosla 3D Host gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Tosla
 */
class Hub_Gateway_Tosla extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_tosla';
		$this->method_title       = __( 'Tosla', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Tosla 3D Host.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$s                 = Hub_Settings::get( 'tosla' );
		$this->enabled     = Hub_Settings::is_enabled( 'tosla' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (Tosla)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'tosla', 'tosla.jpg' );

		add_action( 'woocommerce_api_hub_tosla', array( $this, 'handle_return' ) );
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
	 * Redirect to Tosla.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-tosla.php';
		$s   = Hub_Settings::get( 'tosla' );
		$oid = Hub_Pay_Guard::oid( $order->get_id() );
		$order->update_meta_data( '_hub_tosla_oid', $oid );
		$order->update_meta_data( '_hub_tosla_amount', (string) $order->get_total() );
		$order->save();
		$res = Hub_API_Tosla::start( $s, $oid, (float) $order->get_total(), $order->get_currency(), WC()->api_request_url( 'hub_tosla' ) );
		if ( is_wp_error( $res ) ) {
			echo '<p>' . esc_html( $res->get_error_message() ) . '</p>';
			return;
		}
		$url    = $res['url'];
		$fields = array();
		$method = 'get';
		$logo   = $this->icon;
		$title  = __( 'Tosla güvenli ödeme', 'hub-entegrasyon' );
		$brand  = '#E30613';
		include HUB_PATH . 'includes/gateways/views/pay-tosla.php';
	}

	/**
	 * Bank return.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-tosla.php';
		$s      = Hub_Pay_Guard::settings_or_die( 'tosla', array( 'api_password' ) );
		$posted = self::posted();
		$order  = Hub_Pay_Guard::find( '_hub_tosla_oid', $posted['OrderId'] ?? '', $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_API_Tosla::verify( $posted, $s ) ) {
			Hub_Pay_Guard::back( __( 'Ödeme doğrulanamadı.', 'hub-entegrasyon' ), $order );
		}
		if ( $order->is_paid() ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		if ( Hub_API_Tosla::approved( $posted ) ) {
			$order->add_order_note( __( 'Tosla 3D Host tamamlandı.', 'hub-entegrasyon' ) );
			Hub_Pay_Guard::complete( $order, $posted['OrderId'], (float) $order->get_meta( '_hub_tosla_amount' ) );
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		$msg = $posted['BankResponseMessage'] ?? __( 'Ödeme reddedildi.', 'hub-entegrasyon' );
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
			return new WP_Error( 'hub_tosla', __( 'Sipariş yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-tosla.php';
		$amt  = $amount ? $amount : $order->get_total();
		$full = abs( (float) $amt - (float) $order->get_total() ) < 0.009;
		$res  = Hub_API_Tosla::refund( Hub_Settings::get( 'tosla' ), (string) $order->get_meta( '_hub_tosla_oid' ), $amt, $full );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$order->add_order_note( sprintf( __( 'Tosla iade: %s', 'hub-entegrasyon' ), $amt ) );
		return true;
	}

	/**
	 * Request bag. Keys stay in bank case.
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
