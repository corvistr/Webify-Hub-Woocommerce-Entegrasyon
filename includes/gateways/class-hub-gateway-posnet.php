<?php
/**
 * Yapı Kredi Posnet gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Posnet
 */
class Hub_Gateway_Posnet extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_posnet';
		$this->method_title       = __( 'Yapı Kredi Posnet', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Yapı Kredi 3D Secure.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$s                 = Hub_Settings::get( 'posnet' );
		$this->enabled     = Hub_Settings::is_enabled( 'posnet' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (Yapı Kredi)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'posnet', 'yapikredi.png' );

		add_action( 'woocommerce_api_hub_posnet', array( $this, 'handle_return' ) );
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
	 * Post the encrypted form to the bank.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-posnet.php';
		$s        = Hub_Settings::get( 'posnet' );
		$currency = Hub_API_Posnet::currency( $order->get_currency() );
		if ( is_wp_error( $currency ) ) {
			echo '<p>' . esc_html( $currency->get_error_message() ) . '</p>';
			return;
		}
		$xid    = Hub_API_Posnet::xid( $order->get_id() );
		$amount = (string) (int) round( (float) $order->get_total() * 100 );
		$order->update_meta_data( '_hub_posnet_xid', $xid );
		$order->update_meta_data( '_hub_posnet_amount', $amount );
		$order->update_meta_data( '_hub_posnet_currency', $currency );
		$order->save();
		$res = Hub_API_Posnet::encrypt( $s, $xid, $amount, $currency );
		if ( is_wp_error( $res ) ) {
			echo '<p>' . esc_html( $res->get_error_message() ) . '</p>';
			return;
		}
		$fields = array(
			'mid'               => (string) ( $s['merchant_id'] ?? '' ),
			'posnetID'          => (string) ( $s['posnet_id'] ?? '' ),
			'posnetData'        => $res['posnetData'],
			'digest'            => $res['digest'],
			'merchantReturnURL' => WC()->api_request_url( 'hub_posnet' ),
			'lang'              => 'tr',
			'url'               => home_url( '/' ),
			'openANewWindow'    => '0',
		);
		if ( '' !== $res['posnetData2'] ) {
			$fields['posnetData2'] = $res['posnetData2'];
		}
		$action = $res['action'];
		$logo   = $this->icon;
		$title  = __( 'Yapı Kredi güvenli ödeme', 'hub-entegrasyon' );
		$brand  = '#004990';
		include HUB_PATH . 'includes/gateways/views/pay-posnet.php';
	}

	/**
	 * Bank return.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-posnet.php';
		$posted = self::posted();
		$s      = Hub_Pay_Guard::settings_or_die( 'posnet' );
		$order  = Hub_Pay_Guard::find( '_hub_posnet_xid', isset( $posted['Xid'] ) ? $posted['Xid'] : '', $this->id );
		if ( ! $order ) {
			wc_add_notice( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}
		if ( $order->is_paid() ) {
			Hub_Pay_Guard::already_paid( $order );
		}
		$result = Hub_API_Posnet::finish( $s, $order, $posted );
		if ( is_wp_error( $result ) ) {
			$order->add_order_note( $result->get_error_message() );
			wc_add_notice( $result->get_error_message(), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}
		$order->update_meta_data( '_hub_posnet_hostlogkey', $result['hostlogkey'] );
		$order->update_meta_data( '_hub_posnet_auth', $result['authCode'] );
		$order->add_order_note( sprintf( __( 'Yapı Kredi tahsilatı tamamlandı. Referans %s', 'hub-entegrasyon' ), $result['hostlogkey'] ) );
		Hub_Pay_Guard::complete( $order, $result['hostlogkey'] );
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}

	/**
	 * Refund or same-day cancel.
	 *
	 * @param int        $order_id Order id.
	 * @param float|null $amount Amount.
	 * @param string     $reason Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_posnet', __( 'Sipariş yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-posnet.php';
		$amt     = $amount ? (float) $amount : (float) $order->get_total();
		$full    = abs( $amt - (float) $order->get_total() ) < 0.009;
		$created = $order->get_date_created();
		$same    = $full && $created && $created->date_i18n( 'Y-m-d' ) === current_time( 'Y-m-d' );
		$res     = Hub_API_Posnet::refund(
			Hub_Settings::get( 'posnet' ),
			(string) $order->get_meta( '_hub_posnet_hostlogkey' ),
			(string) (int) round( $amt * 100 ),
			(string) $order->get_meta( '_hub_posnet_currency' ),
			$same
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$order->add_order_note( sprintf( __( 'Yapı Kredi iade: %s', 'hub-entegrasyon' ), $amt ) );
		return true;
	}

	/**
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
