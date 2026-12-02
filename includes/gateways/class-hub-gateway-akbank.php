<?php
/**
 * Akbank 3D Pay Hosting gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Akbank
 */
class Hub_Gateway_Akbank extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_akbank';
		$this->method_title       = __( 'Akbank Sanal POS', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Akbank 3D Pay Hosting.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$s                 = Hub_Settings::get( 'akbank' );
		$this->enabled     = Hub_Settings::is_enabled( 'akbank' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (Akbank)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'akbank', 'akbank.jpg' );

		add_action( 'woocommerce_api_hub_akbank', array( $this, 'handle_return' ) );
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
	 * Auto-submit hosting form.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		require_once HUB_PATH . 'includes/api/class-hub-api-akbank.php';
		$s      = Hub_Settings::get( 'akbank' );
		$cb     = WC()->api_request_url( 'hub_akbank' );
		$fields = Hub_API_Akbank::hosting_fields( $s, $order, $cb, $cb );
		$url    = Hub_API_Akbank::hosting_url( $s );
		$logo   = Hub_Assets::logo_url( 'akbank', 'akbank.jpg' );

		include HUB_PATH . 'includes/gateways/views/pay-akbank.php';
	}

	/**
	 * okUrl / failUrl.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-akbank.php';
		$s       = Hub_Pay_Guard::settings_or_die( 'akbank', array( 'secret_key' ) );
		$posted  = self::posted();
		$bank_id = $posted['orderid'] ?? '';
		$order   = Hub_Pay_Guard::find( '_hub_ak_order_id', $bank_id, $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}

		$signed = Hub_API_Akbank::verify_response_hash( $posted, $s['secret_key'] );
		if ( $order->is_paid() ) {
			if ( ! $signed ) {
				Hub_Pay_Guard::already_paid( $order );
			}
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}

		// The browser post alone never completes an order: the bank is asked again.
		$q        = Hub_API_Akbank::query( $s, $bank_id );
		$asked    = ! is_wp_error( $q ) && ! empty( $q['txnDetailList'] );
		$approved = $asked ? Hub_API_Akbank::query_approved( $q ) : ( $signed && 'VPS-0000' === ( $posted['responsecode'] ?? '' ) );
		if ( $approved ) {
			self::complete( $order, $posted, $asked ? $q : array() );
			wp_safe_redirect( $order->get_checkout_order_received_url() );
			exit;
		}
		if ( ! $signed ) {
			Hub_Pay_Guard::back( __( 'Ödeme doğrulanamadı.', 'hub-entegrasyon' ), $order );
		}

		$msg = $posted['responsemessage'] ?? $posted['hostmessage'] ?? $posted['errormessage'] ?? __( 'Ödeme reddedildi.', 'hub-entegrasyon' );
		Hub_Pay_Guard::back( $msg, $order );
	}

	/**
	 * Refund: void then refund.
	 *
	 * @param int        $order_id Order id.
	 * @param float|null $amount Amount.
	 * @param string     $reason Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_ak', __( 'Sipariş yok.', 'hub-entegrasyon' ) );
		}

		require_once HUB_PATH . 'includes/api/class-hub-api-akbank.php';
		$s       = Hub_Settings::get( 'akbank' );
		$bank_id = (string) $order->get_meta( '_hub_ak_order_id' );
		$amt     = $amount ? $amount : $order->get_total();
		$full    = abs( (float) $amt - (float) $order->get_total() ) < 0.009;

		if ( $full ) {
			$void = Hub_API_Akbank::void( $s, $bank_id );
			if ( ! is_wp_error( $void ) && Hub_API_Akbank::ok( $void ) ) {
				$order->add_order_note( __( 'Akbank iptal (VOID) tamamlandı.', 'hub-entegrasyon' ) );
				return true;
			}
		}

		$res = Hub_API_Akbank::refund( $s, $bank_id, $amt, $order->get_currency() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! Hub_API_Akbank::ok( $res ) ) {
			return new WP_Error( 'hub_ak', Hub_API_Akbank::error_message( $res ) );
		}
		$order->add_order_note( sprintf( __( 'Akbank iade: %s', 'hub-entegrasyon' ), Hub_API_Akbank::amount( $amt ) ) );
		return true;
	}

	/**
	 * Mark paid.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $posted Callback.
	 * @param array    $query Query.
	 */
	protected static function complete( $order, $posted, $query = array() ) {
		$auth = sanitize_text_field( $posted['authcode'] ?? '' );
		$rrn  = sanitize_text_field( $posted['rrn'] ?? '' );
		if ( ! $auth && ! empty( $query['txnDetailList'][0]['authCode'] ) ) {
			$auth = $query['txnDetailList'][0]['authCode'];
		}
		if ( $auth ) {
			$order->update_meta_data( '_hub_ak_auth', $auth );
		}
		if ( $rrn ) {
			$order->update_meta_data( '_hub_ak_rrn', $rrn );
		}
		$order->add_order_note(
			sprintf(
				__( 'Akbank 3D Pay Hosting tamamlandı. %1$s / %2$s', 'hub-entegrasyon' ),
				$order->get_meta( '_hub_ak_order_id' ),
				$auth
			)
		);
		Hub_Pay_Guard::complete( $order, sanitize_text_field( $auth ? $auth : $rrn ), (float) $order->get_meta( '_hub_ak_amount' ) );
	}

	/**
	 * Flatten GET+POST.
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
			$out[ strtolower( (string) $key ) ] = (string) $value; // Raw: the signature covers the exact text.
		}
		return $out;
	}
}
