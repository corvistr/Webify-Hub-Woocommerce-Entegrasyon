<?php
/**
 * Vakıf Katılım ortak ödeme gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Vakifkatilim
 */
class Hub_Gateway_Vakifkatilim extends WC_Payment_Gateway {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_vakifkatilim';
		$this->method_title       = __( 'Vakıf Katılım POS', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Vakıf Katılım ortak ödeme.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$s                 = Hub_Settings::get( 'vakifkatilim' );
		$this->enabled     = Hub_Settings::is_enabled( 'vakifkatilim' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (Vakıf Katılım)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'vakifkatilim', 'vakifkatilim.jpg' );

		add_action( 'woocommerce_api_hub_vakifkatilim', array( $this, 'handle_return' ) );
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
		require_once HUB_PATH . 'includes/api/class-hub-api-vakifkatilim.php';
		$s   = Hub_Settings::get( 'vakifkatilim' );
		$oid = Hub_Pay_Guard::oid( $order->get_id() );
		$order->update_meta_data( '_hub_vk_oid', $oid );
		$order->save();
		$cb     = WC()->api_request_url( 'hub_vakifkatilim' );
		$fields = Hub_API_Vakifkatilim::fields( $s, $oid, (float) $order->get_total(), $order->get_currency(), $cb, $cb );
		$url    = Hub_API_Vakifkatilim::host( $s );
		$method = 'post';
		$logo   = $this->icon;
		$title  = __( 'Vakıf Katılım güvenli ödeme', 'hub-entegrasyon' );
		$brand  = '#1E4F9E';
		include HUB_PATH . 'includes/gateways/views/pay-vakifkatilim.php';
	}

	/**
	 * Bank return.
	 */
	public function handle_return() {
		require_once HUB_PATH . 'includes/api/class-hub-api-vakifkatilim.php';
		$s      = Hub_Pay_Guard::settings_or_die( 'vakifkatilim', array( 'api_password' ) );
		$posted = self::posted();
		$oid    = $posted['merchantorderid'] ?? '';
		$order  = Hub_Pay_Guard::find( '_hub_vk_oid', $oid, $this->id );
		if ( ! $order ) {
			Hub_Pay_Guard::back( __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( $order->is_paid() ) {
			Hub_Pay_Guard::already_paid( $order );
		}
		if ( Hub_API_Vakifkatilim::approved( $posted ) ) {
			$bank = sanitize_text_field( $posted['orderid'] ?? '' );
			if ( $bank ) {
				$order->update_meta_data( '_hub_vk_bank_oid', $bank );
			}
			$check = Hub_API_Vakifkatilim::inquire( $s, $oid, (float) $order->get_total() );
			if ( true === $check ) {
				$order->add_order_note( __( 'Vakıf Katılım ödemesi tamamlandı.', 'hub-entegrasyon' ) );
				Hub_Pay_Guard::complete( $order, $bank );
				wp_safe_redirect( $order->get_checkout_order_received_url() );
				exit;
			}
			// Not confirmed by the bank: never mark as paid from the browser answer.
			$order->update_status(
				'on-hold',
				sprintf(
					/* translators: 1: bank order number, 2: reason */
					__( 'Vakıf Katılım ödemesi bankadan doğrulanamadı. Banka panelinden %1$s numaralı işlemi kontrol edip siparişi elle onaylayın. %2$s', 'hub-entegrasyon' ),
					$oid,
					is_wp_error( $check ) ? $check->get_error_message() : ''
				)
			);
			Hub_Logger::add( 'vakifkatilim', 'error', sprintf( __( 'Sipariş #%s doğrulanamadı, beklemeye alındı.', 'hub-entegrasyon' ), $order->get_id() ) );
			Hub_Pay_Guard::back( __( 'Ödemeniz kontrol ediliyor. Tekrar ödeme yapmayın, mağaza sizinle iletişime geçecek.', 'hub-entegrasyon' ) );
		}
		$msg = $posted['ResponseMessage'] ?? ( $posted['responsemessage'] ?? __( 'Ödeme reddedildi.', 'hub-entegrasyon' ) );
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
			return new WP_Error( 'hub_vk', __( 'Sipariş yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-vakifkatilim.php';
		$amt  = $amount ? $amount : $order->get_total();
		$full = abs( (float) $amt - (float) $order->get_total() ) < 0.009;
		$res  = Hub_API_Vakifkatilim::refund(
			Hub_Settings::get( 'vakifkatilim' ),
			(string) $order->get_meta( '_hub_vk_oid' ),
			(string) $order->get_meta( '_hub_vk_bank_oid' ),
			$amt,
			$full
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$order->add_order_note( sprintf( __( 'Vakıf Katılım iade: %s', 'hub-entegrasyon' ), $amt ) );
		return true;
	}

	/**
	 * Keep original keys and lowercase copies.
	 *
	 * @return array<string,string>
	 */
	protected static function posted() {
		$raw = array_merge( wp_unslash( $_GET ), wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$out = array();
		foreach ( $raw as $key => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$out[ (string) $key ]                       = (string) $value;
			$out[ strtolower( (string) $key ) ]         = (string) $value;
		}
		return $out;
	}
}
