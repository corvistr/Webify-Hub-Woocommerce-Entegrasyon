<?php
/**
 * Garanti 3D OOS Pay gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Garanti
 */
class Hub_Gateway_Garanti extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_garanti';
		$this->method_title       = __( 'Garanti Sanal POS', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Garanti ortak ödeme.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$s                 = Hub_Settings::get( 'garanti' );
		$this->enabled     = Hub_Settings::is_enabled( 'garanti' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (Garanti BBVA)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'garanti', 'garanti.jpg' );

		add_action( 'woocommerce_api_hub_garanti', array( $this, 'handle_return' ) );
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
	 * Auto-submit.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-garanti.php';
		$s   = Hub_Settings::get( 'garanti' );
		$oid = Hub_Pay_Guard::oid( $order->get_id() );
		$order->update_meta_data( '_hub_garanti_oid', $oid );
		$order->update_meta_data( '_hub_garanti_amount', (string) $order->get_total() );
		$order->save();
		$cb     = WC()->api_request_url( 'hub_garanti' );
		$fields = Hub_API_Garanti::fields(
			$s,
			$oid,
			(float) $order->get_total(),
			$order->get_currency(),
			$cb,
			$cb,
			$order->get_customer_ip_address(),
			$order->get_billing_email()
		);
		$url    = Hub_API_Garanti::gateway( $s );
		$method = 'post';
		$logo   = $this->icon;
		$title  = __( 'Garanti BBVA güvenli ödeme', 'hub-entegrasyon' );
		$brand  = '#0C7A45';
		include HUB_PATH . 'includes/gateways/views/pay-garanti.php';
	}

	/**
	 * Bank return.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-garanti.php';
		$s      = Hub_Pay_Guard::settings_or_die( 'garanti', array( 'store_key' ) );
		$posted = self::posted();
		$oid    = Hub_API_Garanti::signed_oid( $posted );
		$order  = Hub_Pay_Guard::find( '_hub_garanti_oid', $oid, $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_API_Garanti::verify( $posted, $s['store_key'] ) ) {
			Hub_Pay_Guard::back( __( 'Ödeme doğrulanamadı.', 'hub-entegrasyon' ), $order );
		}
		if ( $order->is_paid() ) {
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		if ( Hub_API_Garanti::approved( $posted ) ) {
			$ref = sanitize_text_field( $posted['hostrefnum'] ?? '' );
			if ( $ref ) {
				$order->update_meta_data( '_hub_garanti_retref', $ref );
			}
			$order->add_order_note( sprintf( __( 'Garanti ödemesi tamamlandı. %s', 'hub-entegrasyon' ), $ref ) );
			Hub_Pay_Guard::complete( $order, sanitize_text_field( $posted['authcode'] ?? $ref ), (float) $order->get_meta( '_hub_garanti_amount' ) );
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		$msg = $posted['errmsg'] ?? ( $posted['mderrormessage'] ?? __( 'Ödeme reddedildi.', 'hub-entegrasyon' ) );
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
			return new WP_Error( 'hub_garanti', __( 'Sipariş yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-garanti.php';
		$amt  = $amount ? $amount : $order->get_total();
		$full = abs( (float) $amt - (float) $order->get_total() ) < 0.009;
		$res  = Hub_API_Garanti::refund(
			Hub_Settings::get( 'garanti' ),
			(string) $order->get_meta( '_hub_garanti_oid' ),
			(string) $order->get_meta( '_hub_garanti_retref' ),
			$amt,
			$order->get_currency(),
			$order->get_customer_ip_address(),
			$full
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$order->add_order_note( sprintf( __( 'Garanti iade: %s', 'hub-entegrasyon' ), $amt ) );
		return true;
	}

	/**
	 * Lowercase keys. Garanti hashparams are lowercase.
	 *
	 * @return array<string,string>
	 */
	protected static function posted() {
		$raw = array_merge( wp_unslash( $_GET ), wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$out = array();
		foreach ( $raw as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$out[ strtolower( (string) $key ) ] = (string) $value;
			}
		}
		return $out;
	}
}
