<?php
/**
 * Shopier payment module. Separate from the Shopier store API.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Shopier_Pos
 */
class Hub_Gateway_Shopier_Pos extends WC_Payment_Gateway {

	const PAY_URL = 'https://www.shopier.com/ShowProduct/api_pay4.php';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_shopier_pos';
		$this->method_title       = __( 'Shopier POS', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Shopier ödeme modülü. Mağaza API kartından ayrıdır.', 'hub-entegrasyon' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$s                 = Hub_Settings::get( 'shopier_pos' );
		$this->enabled     = Hub_Settings::is_enabled( 'shopier_pos' ) ? 'yes' : 'no';
		$this->title       = ! empty( $s['title'] ) ? $s['title'] : __( 'Kredi kartı (Shopier)', 'hub-entegrasyon' );
		$this->description = isset( $s['description'] ) ? $s['description'] : '';
		$this->icon        = Hub_Assets::logo_url( 'shopier_pos', 'shopier.jpg' );

		add_action( 'woocommerce_api_hub_shopier_pos', array( $this, 'handle_return' ) );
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
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		$key    = isset( $settings['api_key'] ) ? trim( (string) $settings['api_key'] ) : '';
		$secret = isset( $settings['api_secret'] ) ? trim( (string) $settings['api_secret'] ) : '';
		if ( '' === $key || '' === $secret ) {
			return new WP_Error( 'hub_shopier_pos', __( 'API anahtarı ve gizli anahtar gerekli.', 'hub-entegrasyon' ) );
		}
		return array( 'message' => __( 'Shopier ödeme anahtarları kayıtlı. Tahsilat Shopier sayfasında yapılır.', 'hub-entegrasyon' ) );
	}

	/**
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
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$fields = self::fields( Hub_Settings::get( 'shopier_pos' ), $order );
		if ( is_wp_error( $fields ) ) {
			echo '<p>' . esc_html( $fields->get_error_message() ) . '</p>';
			return;
		}
		$url   = self::PAY_URL;
		$logo  = $this->icon;
		$title = __( 'Shopier güvenli ödeme', 'hub-entegrasyon' );
		include HUB_PATH . 'includes/gateways/views/pay-shopier.php';
	}

	/**
	 * Shopier return.
	 */
	public function handle_return() {
		$posted = self::posted();
		$secret = trim( (string) Hub_Pay_Guard::settings_or_die( 'shopier_pos', array( 'api_secret' ) )['api_secret'] );
		$order  = self::verify( $posted, $secret ) ? wc_get_order( absint( $posted['platform_order_id'] ) ) : false;
		if ( ! $order instanceof WC_Order || $this->id !== $order->get_payment_method() ) {
			status_header( 400 );
			echo 'FAIL';
			exit;
		}
		if ( ! $order->is_paid() && isset( $posted['status'] ) && 'success' === $posted['status'] ) {
			$payment_id = isset( $posted['payment_id'] ) ? (string) $posted['payment_id'] : '';
			$order->add_order_note( __( 'Shopier ödemesi onaylandı.', 'hub-entegrasyon' ) );
			Hub_Pay_Guard::complete( $order, sanitize_text_field( $payment_id ) );
		} elseif ( ! $order->is_paid() ) {
			$order->add_order_note( __( 'Shopier ödemesi tamamlanmadı.', 'hub-entegrasyon' ) );
			$order->save();
			wc_add_notice( __( 'Ödeme tamamlanmadı.', 'hub-entegrasyon' ), 'error' );
			wp_safe_redirect( wc_get_checkout_url() );
			exit;
		}
		wp_safe_redirect( $order->get_checkout_order_received_url() );
		exit;
	}

	/**
	 * @param array    $settings Settings.
	 * @param WC_Order $order    Order.
	 * @return array<string,string>|WP_Error
	 */
	public static function fields( $settings, $order ) {
		$key    = isset( $settings['api_key'] ) ? trim( (string) $settings['api_key'] ) : '';
		$secret = isset( $settings['api_secret'] ) ? trim( (string) $settings['api_secret'] ) : '';
		if ( '' === $key || '' === $secret ) {
			return new WP_Error( 'hub_shopier_pos', __( 'Shopier API anahtarı eksik.', 'hub-entegrasyon' ) );
		}
		$currency = $order->get_currency();
		$map      = array(
			'TRY' => '0',
			'USD' => '1',
			'EUR' => '2',
		);
		if ( ! isset( $map[ $currency ] ) ) {
			return new WP_Error( 'hub_shopier_pos', __( 'Shopier yalnızca TRY, USD ve EUR tahsil eder.', 'hub-entegrasyon' ) );
		}
		$index = isset( $settings['website_index'] ) ? absint( $settings['website_index'] ) : 1;
		if ( $index < 1 || $index > 5 ) {
			$index = 1;
		}
		$names = array();
		$virtual = true;
		foreach ( $order->get_items() as $item ) {
			$names[] = $item->get_name();
			$product = $item->get_product();
			if ( $product && ! $product->is_virtual() && ! $product->is_downloadable() ) {
				$virtual = false;
			}
		}
		$total = number_format( (float) $order->get_total(), 2, '.', '' );
		$args  = array(
			'API_key'           => $key,
			'website_index'     => (string) $index,
			'platform_order_id' => (string) $order->get_id(),
			'product_name'      => self::cut( implode( ', ', $names ) ),
			'product_type'      => $virtual ? '1' : '0',
			'buyer_name'        => self::cut( $order->get_billing_first_name() ? $order->get_billing_first_name() : 'Musteri', 50 ),
			'buyer_surname'     => self::cut( $order->get_billing_last_name() ? $order->get_billing_last_name() : '-', 50 ),
			'buyer_email'       => (string) $order->get_billing_email(),
			'buyer_account_age' => '0',
			'buyer_id_nr'       => (string) ( $order->get_customer_id() ? $order->get_customer_id() : $order->get_id() ),
			'buyer_phone'       => self::cut( $order->get_billing_phone() ? $order->get_billing_phone() : '0000000000', 20 ),
			'billing_address'   => self::cut( $order->get_billing_address_1() ? $order->get_billing_address_1() : '-' ),
			'billing_city'      => self::cut( $order->get_billing_city() ? $order->get_billing_city() : '-', 50 ),
			'billing_country'   => self::cut( $order->get_billing_country() ? $order->get_billing_country() : 'TR', 50 ),
			'billing_postcode'  => self::cut( $order->get_billing_postcode() ? $order->get_billing_postcode() : '00000', 20 ),
			'shipping_address'  => self::cut( $order->get_shipping_address_1() ? $order->get_shipping_address_1() : ( $order->get_billing_address_1() ? $order->get_billing_address_1() : '-' ) ),
			'shipping_city'     => self::cut( $order->get_shipping_city() ? $order->get_shipping_city() : ( $order->get_billing_city() ? $order->get_billing_city() : '-' ), 50 ),
			'shipping_country'  => self::cut( $order->get_shipping_country() ? $order->get_shipping_country() : ( $order->get_billing_country() ? $order->get_billing_country() : 'TR' ), 50 ),
			'shipping_postcode' => self::cut( $order->get_shipping_postcode() ? $order->get_shipping_postcode() : ( $order->get_billing_postcode() ? $order->get_billing_postcode() : '00000' ), 20 ),
			'total_order_value' => $total,
			'currency'          => $map[ $currency ],
			'platform'          => '0',
			'is_in_frame'       => '0',
			'current_language'  => '0',
			'modul_version'     => '1.0.4',
			'random_nr'         => (string) wp_rand( 100000, 999999 ),
		);
		$data = $args['random_nr'] . $args['platform_order_id'] . $args['total_order_value'] . $args['currency'];
		$args['signature'] = base64_encode( hash_hmac( 'sha256', $data, $secret, true ) );
		$args['callback']  = WC()->api_request_url( 'hub_shopier_pos' );
		return $args;
	}

	/**
	 * @param array  $posted Posted.
	 * @param string $secret Secret.
	 * @return bool
	 */
	public static function verify( $posted, $secret ) {
		if ( '' === $secret || empty( $posted['signature'] ) || empty( $posted['random_nr'] ) || empty( $posted['platform_order_id'] ) ) {
			return false;
		}
		// The checkout form shows a signature over random_nr + order + total + currency.
		// Digits only, otherwise that one could be replayed here as an approval.
		if ( ! preg_match( '/^\d{1,10}$/', (string) $posted['random_nr'] ) || ! preg_match( '/^\d{1,12}$/', (string) $posted['platform_order_id'] ) ) {
			return false;
		}
		$check = base64_encode( hash_hmac( 'sha256', $posted['random_nr'] . $posted['platform_order_id'], $secret, true ) );
		$given = (string) $posted['signature'];
		return strlen( $check ) === strlen( $given ) && hash_equals( $check, $given );
	}

	/**
	 * @param string $text Text.
	 * @param int    $max  Max.
	 * @return string
	 */
	private static function cut( $text, $max = 200 ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max );
		}
		return substr( $text, 0, $max );
	}

	/**
	 * @return array<string,string>
	 */
	protected static function posted() {
		$raw = array_merge( wp_unslash( $_GET ), wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$out = array();
		foreach ( $raw as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$out[ $key ] = (string) $value;
			}
		}
		return $out;
	}
}
