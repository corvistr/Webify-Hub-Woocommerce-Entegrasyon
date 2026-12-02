<?php
/**
 * QNB PayFor 3D Host gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_QNB
 */
class Hub_Gateway_QNB extends WC_Payment_Gateway {

	const LIVE_URL = 'https://vpos.qnb.com.tr/Gateway/3DHost.aspx';
	const TEST_URL = 'https://vpostest.qnbfinansbank.com.tr/Gateway/3DHost.aspx';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_qnb';
		$this->method_title       = __( 'QNB PayFor', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — QNB 3D Host.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$s                  = Hub_Settings::get( 'qnb' );
		$this->enabled      = Hub_Settings::is_enabled( 'qnb' ) ? 'yes' : 'no';
		$this->title        = $s['title'] ?: __( 'Kredi kartı (QNB)', 'hub-entegrasyon' );
		$this->description  = $s['description'] ?: '';
		$this->icon         = Hub_Assets::logo_url( 'qnb', 'qnb.jpg' );

		add_action( 'woocommerce_api_hub_qnb', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
	}

	/**
	 * Admin options redirect to hub.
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
	 * Auto-submit 3D Host form.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! Hub_Pay_Guard::supports( 'qnb', $order->get_currency() ) ) {
			echo '<p>' . esc_html__( 'Bu para birimi desteklenmiyor.', 'hub-entegrasyon' ) . '</p>';
			return;
		}
		$s   = Hub_Settings::get( 'qnb' );
		$url = 'live' === ( $s['environment'] ?? 'test' ) ? self::LIVE_URL : self::TEST_URL;

		$ok   = WC()->api_request_url( 'hub_qnb' );
		$mbr  = $s['mbr_id'];
		$mid  = $s['merchant_id'];
		$pass = $s['merchant_pass'];
		$amt  = number_format( (float) $order->get_total(), 2, '.', '' );
		$oid  = Hub_Pay_Guard::oid( $order->get_id() );
		$txn  = $s['txn_type'] ?: 'Auth';
		$inst = (string) intval( $s['installment'] ?? 0 );
		$rnd  = microtime();
		$hash = base64_encode( pack( 'H*', sha1( $mbr . $oid . $amt . $ok . $ok . $txn . $inst . $rnd . $pass ) ) );

		$order->update_meta_data( '_hub_qnb_oid', $oid );
		$order->update_meta_data( '_hub_qnb_amount', $amt );
		$order->save();

		$fields = array(
			'MbrId'            => $mbr,
			'MerchantID'       => $mid,
			'UserCode'         => $s['user_code'],
			'SecureType'       => '3DHost',
			'TxnType'          => $txn,
			'InstallmentCount' => $inst,
			'Currency'         => '949',
			'OkUrl'            => $ok,
			'FailUrl'          => $ok,
			'OrderId'          => $oid,
			'OrgOrderId'       => '',
			'PurchAmount'      => $amt,
			'Lang'             => 'TR',
			'Rnd'              => $rnd,
			'Hash'             => $hash,
		);

		echo '<p>' . esc_html__( 'QNB güvenli ödeme sayfasına yönlendiriliyorsunuz…', 'hub-entegrasyon' ) . '</p>';
		echo '<form id="hub-qnb-form" method="post" action="' . esc_url( $url ) . '">';
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" />';
		}
		echo '</form><script>document.getElementById("hub-qnb-form").submit();</script>';
	}

	/**
	 * Check the PayFor response signature.
	 *
	 * The bank joins the fields without a separator. The shape checks stop anyone from
	 * moving characters between fields to turn a declined answer into an approved one.
	 *
	 * @param array $posted Raw POST.
	 * @param array $s      Settings.
	 * @return bool
	 */
	public static function verify( $posted, $s ) {
		$get = static function ( $key ) use ( $posted ) {
			return isset( $posted[ $key ] ) && is_scalar( $posted[ $key ] ) ? (string) $posted[ $key ] : '';
		};
		$given = $get( 'ResponseHash' );
		$auth  = $get( 'AuthCode' );
		$code  = $get( 'ProcReturnCode' );
		$rnd   = $get( 'ResponseRnd' );
		if ( '' === $given || '' === (string) $s['merchant_pass'] || ! preg_match( '/^[A-Za-z]/', $rnd ) ) {
			return false;
		}
		if ( '00' === $code && ! preg_match( '/^[A-Za-z0-9]{4,10}$/', $auth ) ) {
			return false;
		}
		$plain = $s['merchant_id'] . $s['merchant_pass'] . $get( 'OrderId' ) . $auth . $code . $get( '3DStatus' ) . $rnd . $s['user_code'];
		return hash_equals( base64_encode( sha1( $plain, true ) ), str_replace( ' ', '+', $given ) );
	}

	/**
	 * Bank return.
	 */
	public function handle_return() {
		$s      = Hub_Pay_Guard::settings_or_die( 'qnb', array( 'merchant_pass' ) );
		$posted = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$oid    = isset( $posted['OrderId'] ) && is_scalar( $posted['OrderId'] ) ? (string) $posted['OrderId'] : '';
		$order  = Hub_Pay_Guard::find( '_hub_qnb_oid', $oid, $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! self::verify( $posted, $s ) ) {
			Hub_Logger::add( 'qnb', 'error', sprintf( __( 'Sipariş #%s: banka dönüş imzası geçersiz.', 'hub-entegrasyon' ), $order->get_id() ) );
			Hub_Pay_Guard::back( __( 'Ödeme doğrulanamadı.', 'hub-entegrasyon' ), $order );
		}
		if ( $order->is_paid() ) {
			wp_safe_redirect( $this->get_return_url( $order ) );
			exit;
		}

		if ( '00' === (string) $posted['ProcReturnCode'] && '1' === (string) $posted['3DStatus'] ) {
			$order->add_order_note( __( 'QNB 3D Host ödemesi başarılı.', 'hub-entegrasyon' ) );
			Hub_Pay_Guard::complete( $order, sanitize_text_field( (string) ( $posted['TransId'] ?? $oid ) ), (float) $order->get_meta( '_hub_qnb_amount' ) );
			Hub_Logger::add( 'qnb', 'success', sprintf( __( 'Sipariş #%s ödendi.', 'hub-entegrasyon' ), $order->get_id() ) );
			wp_safe_redirect( $this->get_return_url( $order ) );
			exit;
		}

		$msg = sanitize_text_field( (string) ( $posted['ErrMsg'] ?? '' ) );
		$msg = $msg ? $msg : __( 'Ödeme başarısız.', 'hub-entegrasyon' );
		$order->update_status( 'failed', $msg );
		Hub_Logger::add( 'qnb', 'error', sprintf( __( 'Sipariş #%1$s: %2$s', 'hub-entegrasyon' ), $order->get_id(), $msg ) );
		Hub_Pay_Guard::back( $msg );
	}
}
