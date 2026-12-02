<?php
/**
 * Wise bank-details checkout.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_Gateway_Wise extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'hub_wise';
		$this->method_title       = 'Wise';
		$this->method_description = __( 'Wise hesap bilgisine referanslı ödeme.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->init_form_fields();
		$this->init_settings();
		$settings          = Hub_Settings::get( 'wise' );
		$this->enabled     = Hub_Settings::is_enabled( 'wise' ) ? 'yes' : 'no';
		$this->title       = $settings['title'] ? $settings['title'] : 'Wise';
		$this->description = $settings['description'];
		$this->icon        = Hub_Assets::logo_url( 'wise' );
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou' ) );
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email_instructions' ), 10, 3 );
		add_action( 'woocommerce_api_' . $this->id, array( $this, 'handle_webhook' ) );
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
		require_once HUB_PATH . 'includes/api/class-hub-api-wise.php';
		$order = wc_get_order( $order_id );
		$ref   = Hub_API_Wise::reference( $order->get_id() );
		$info  = Hub_API_Wise::instructions( Hub_Settings::get( 'wise' ), $order->get_currency(), $ref );
		if ( is_wp_error( $info ) ) {
			wc_add_notice( $info->get_error_message(), 'error' );
			return array( 'result' => 'failure' );
		}
		$order->update_meta_data( '_hub_wise_ref', $ref );
		$order->update_meta_data( '_hub_wise_amount', number_format( (float) $order->get_total(), 2, '.', '' ) );
		$order->update_meta_data( '_hub_wise_currency', $order->get_currency() );
		$order->update_meta_data( '_hub_wise_lines', $info['lines'] );
		$order->update_status( 'on-hold', __( 'Wise hesabına referanslı ödeme bekleniyor.', 'hub-entegrasyon' ) );
		$order->save();
		WC()->cart->empty_cart();
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}

	/**
	 * @param int $order_id Order.
	 */
	public function thankyou( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$this->render_instructions( $order );
		}
	}

	/**
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Admin mail.
	 * @param bool     $plain_text    Plain text.
	 */
	public function email_instructions( $order, $sent_to_admin, $plain_text ) {
		unset( $plain_text );
		if ( $sent_to_admin || ! $order || $this->id !== $order->get_payment_method() || $order->is_paid() ) {
			return;
		}
		$this->render_instructions( $order );
	}

	public function handle_webhook() {
		require_once HUB_PATH . 'includes/api/class-hub-api-wise.php';
		$raw  = file_get_contents( 'php://input' );
		$sign = isset( $_SERVER['HTTP_X_SIGNATURE_SHA256'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_SIGNATURE_SHA256'] ) : '';
		if ( '' === $sign ) {
			status_header( 401 );
			exit;
		}
		$parsed = Hub_API_Wise::incoming( Hub_Settings::get( 'wise' ), (string) $raw, $sign );
		if ( is_wp_error( $parsed ) ) {
			status_header( 401 );
			exit;
		}
		if ( ! empty( $parsed['skip'] ) || ! empty( $_SERVER['HTTP_X_TEST_NOTIFICATION'] ) ) {
			status_header( 200 );
			echo 'OK';
			exit;
		}
		$this->match_payment( $parsed );
		status_header( 200 );
		echo 'OK';
		exit;
	}

	/**
	 * @param array $parsed Transfer.
	 */
	protected function match_payment( $parsed ) {
		if ( empty( $parsed['text'] ) || ! preg_match_all( '/W\d+/', strtoupper( (string) $parsed['text'] ), $found ) ) {
			return;
		}
		foreach ( array_unique( $found[0] ) as $ref ) {
			$orders = wc_get_orders(
				array(
					'limit'      => 1,
					'meta_key'   => '_hub_wise_ref',
					'meta_value' => $ref,
				)
			);
			$order = $orders ? $orders[0] : false;
			if ( ! $order || $order->is_paid() ) {
				continue;
			}
			if ( (string) $order->get_meta( '_hub_wise_transfer' ) === $parsed['id'] ) {
				continue;
			}
			if ( ! $this->amount_matches( $order, $parsed['money'] ) ) {
				$order->add_order_note( __( 'Wise ödemesi geldi ama tutar veya para birimi siparişle uyuşmuyor.', 'hub-entegrasyon' ) );
				continue;
			}
			$order->update_meta_data( '_hub_wise_transfer', $parsed['id'] );
			$order->save();
			$order->payment_complete( $parsed['id'] );
			$order->add_order_note( __( 'Wise gelen transferi onayladı.', 'hub-entegrasyon' ) );
		}
	}

	/**
	 * @param WC_Order $order Order.
	 * @param array    $money Money pairs.
	 * @return bool
	 */
	protected function amount_matches( $order, $money ) {
		$expected  = (float) $order->get_meta( '_hub_wise_amount' );
		$currency  = strtoupper( (string) $order->get_meta( '_hub_wise_currency' ) );
		if ( ! is_array( $money ) ) {
			return false;
		}
		foreach ( $money as $pair ) {
			if ( ! is_array( $pair ) ) {
				continue;
			}
			if ( $currency === $pair['currency'] && abs( $expected - (float) $pair['amount'] ) < 0.02 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param WC_Order $order Order.
	 */
	protected function render_instructions( $order ) {
		$lines = $order->get_meta( '_hub_wise_lines' );
		$ref   = (string) $order->get_meta( '_hub_wise_ref' );
		if ( ! is_array( $lines ) || ! $lines || '' === $ref ) {
			return;
		}
		echo '<section class="hub-wise-instructions"><h2>' . esc_html__( 'Wise ile ödeme', 'hub-entegrasyon' ) . '</h2>';
		echo '<p>' . esc_html__( 'Aşağıdaki hesaba, açıklama kısmına yalnızca bu kodu yazarak ödeyin. Kod ve tutar uyuşursa sipariş tamamlanır.', 'hub-entegrasyon' ) . '</p>';
		echo '<ul>';
		echo '<li><strong>' . esc_html__( 'Açıklama kodu', 'hub-entegrasyon' ) . ':</strong> ' . esc_html( $ref ) . '</li>';
		foreach ( $lines as $line ) {
			if ( empty( $line['label'] ) || empty( $line['value'] ) ) {
				continue;
			}
			echo '<li><strong>' . esc_html( $line['label'] ) . ':</strong> ' . esc_html( $line['value'] ) . '</li>';
		}
		echo '</ul></section>';
	}
}
