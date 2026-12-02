<?php
/**
 * Discount for WooCommerce bank transfer (Havale/EFT).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Havale
 */
class Hub_Havale {

	/**
	 * Avoid asking gateways for availability while fees are being resolved.
	 *
	 * @var bool
	 */
	protected static $resolving = false;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'fee' ) );
		add_filter( 'woocommerce_gateway_title', array( __CLASS__, 'title' ), 20, 2 );
		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'classic_method' ), 1 );
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( __CLASS__, 'store_method' ), 1, 2 );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'blocks' ) );
		add_action( 'wp', array( __CLASS__, 'mark_screen' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * WooCommerce Havale/EFT gateway is present.
	 *
	 * @return true|WP_Error|array<string,string>
	 */
	public static function test() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return new WP_Error( 'hub_havale', __( 'WooCommerce ödemeleri yok.', 'hub-entegrasyon' ) );
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		if ( empty( $gateways['bacs'] ) ) {
			return new WP_Error( 'hub_havale', __( 'WooCommerce Havale/EFT yöntemi yok.', 'hub-entegrasyon' ) );
		}
		if ( 'yes' !== $gateways['bacs']->enabled ) {
			return new WP_Error( 'hub_havale', __( 'WooCommerce Havale/EFT kapalı. Ayarlar, Ödemeler’den açın.', 'hub-entegrasyon' ) );
		}
		$offer = self::offer();
		if ( $offer['amount'] <= 0 ) {
			return new WP_Error( 'hub_havale', __( 'İndirim değeri sıfırdan büyük olmalı.', 'hub-entegrasyon' ) );
		}
		return array(
			'message' => sprintf( __( 'Havale/EFT seçilince %s uygulanır.', 'hub-entegrasyon' ), $offer['label'] ),
		);
	}

	/**
	 * @param WC_Cart $cart Cart.
	 * @return void
	 */
	public static function fee( $cart ) {
		if ( self::skip_admin() || ! self::on_payment_screen() || ! self::chosen() ) {
			return;
		}
		$offer = self::offer();
		if ( $offer['amount'] <= 0 ) {
			return;
		}
		$base = (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax() + (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
		if ( $base <= 0 ) {
			return;
		}
		if ( 'percent' === $offer['type'] ) {
			$cut = $base * ( $offer['amount'] / 100 );
		} else {
			$cut = $offer['amount'];
		}
		if ( $cut > $base ) {
			$cut = $base;
		}
		if ( $cut <= 0 ) {
			return;
		}
		$cart->add_fee( __( 'Havale/EFT indirimi', 'hub-entegrasyon' ), -1 * $cut, false );
	}

	/**
	 * @param string $title Gateway title.
	 * @param string $id Gateway id.
	 * @return string
	 */
	public static function title( $title, $id ) {
		if ( 'bacs' !== $id || self::skip_admin() ) {
			return $title;
		}
		$offer = self::offer();
		if ( $offer['amount'] <= 0 || false !== strpos( $title, $offer['label'] ) ) {
			return $title;
		}
		return $title . ' — ' . $offer['label'];
	}

	/**
	 * Keep the classic checkout session in step with the selected method.
	 *
	 * @param string $post_data Posted checkout fields.
	 * @return void
	 */
	public static function classic_method( $post_data ) {
		$data = array();
		parse_str( (string) $post_data, $data );
		if ( empty( $data['payment_method'] ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		WC()->session->set( 'chosen_payment_method', wc_clean( $data['payment_method'] ) );
	}

	/**
	 * Checkout block sends the method with the order request.
	 *
	 * @param mixed $customer Customer.
	 * @param mixed $request Request.
	 * @return void
	 */
	public static function store_method( $customer, $request ) {
		unset( $customer );
		if ( ! $request instanceof WP_REST_Request || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$method = $request->get_param( 'payment_method' );
		if ( ! is_string( $method ) || '' === $method ) {
			return;
		}
		WC()->session->set( 'chosen_payment_method', wc_clean( $method ) );
	}

	/**
	 * @return void
	 */
	public static function blocks() {
		if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => 'hub-havale',
				'callback'  => array( __CLASS__, 'blocks_update' ),
			)
		);
	}

	/**
	 * @param array<string,mixed> $data Payload from the checkout block.
	 * @return void
	 */
	public static function blocks_update( $data ) {
		if ( ! is_array( $data ) || empty( $data['payment_method'] ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		WC()->session->set( 'chosen_payment_method', wc_clean( (string) $data['payment_method'] ) );
	}

	/**
	 * @return void
	 */
	public static function assets() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! Hub_Settings::is_enabled( 'havale' ) ) {
			return;
		}
		$offer = self::offer();
		if ( $offer['amount'] <= 0 ) {
			return;
		}
		wp_enqueue_style( 'hub-havale', HUB_URL . 'public/css/havale.css', array(), HUB_VERSION );
		wp_enqueue_script( 'hub-havale', HUB_URL . 'public/js/havale.js', array( 'jquery' ), HUB_VERSION, true );
		wp_localize_script(
			'hub-havale',
			'hubHavale',
			array(
				'label' => $offer['label'],
			)
		);
	}

	/**
	 * Remember whether the visitor is on the cart or the payment screen.
	 *
	 * @return void
	 */
	public static function mark_screen() {
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$screen = '';
		if ( function_exists( 'is_checkout' ) && is_checkout() && ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-received' ) ) ) {
			$screen = 'checkout';
		}
		WC()->session->set( 'hub_havale_screen', $screen );
	}

	/**
	 * Discount belongs on the payment screen, not the cart page.
	 *
	 * @return bool
	 */
	protected static function on_payment_screen() {
		$ajax = isset( $_REQUEST['wc-ajax'] ) ? wc_clean( wp_unslash( $_REQUEST['wc-ajax'] ) ) : '';
		if ( 'update_order_review' === $ajax || 'checkout' === $ajax ) {
			return true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			$route = '';
			if ( isset( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
				$route = (string) $GLOBALS['wp']->query_vars['rest_route'];
			}
			if ( false !== strpos( $route, 'checkout' ) ) {
				return true;
			}
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() && ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-received' ) ) ) {
			return true;
		}
		return function_exists( 'WC' ) && WC()->session && 'checkout' === WC()->session->get( 'hub_havale_screen' );
	}

	/**
	 * Real wp-admin screens. Checkout ajax and the store API still calculate the cart.
	 *
	 * @return bool
	 */
	protected static function skip_admin() {
		if ( ! is_admin() ) {
			return false;
		}
		if ( wp_doing_ajax() ) {
			return false;
		}
		return ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	/**
	 * @return bool
	 */
	protected static function chosen() {
		return 'bacs' === self::method();
	}

	/**
	 * @return string
	 */
	protected static function method() {
		if ( isset( $_POST['payment_method'] ) ) {
			$posted = wc_clean( wp_unslash( $_POST['payment_method'] ) );
			if ( is_string( $posted ) && '' !== $posted ) {
				return $posted;
			}
		}
		if ( isset( $_POST['post_data'] ) ) {
			$data = array();
			parse_str( wp_unslash( $_POST['post_data'] ), $data );
			if ( ! empty( $data['payment_method'] ) ) {
				return wc_clean( $data['payment_method'] );
			}
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			$saved = WC()->session->get( 'chosen_payment_method' );
			if ( is_string( $saved ) && '' !== $saved ) {
				return $saved;
			}
		}
		if ( self::$resolving || ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return '';
		}
		self::$resolving = true;
		$available       = WC()->payment_gateways()->get_available_payment_gateways();
		self::$resolving = false;
		if ( isset( $available['bacs'] ) && ( 1 === count( $available ) || ! empty( $available['bacs']->chosen ) ) ) {
			return 'bacs';
		}
		return '';
	}

	/**
	 * @return array{type:string,amount:float,label:string}
	 */
	protected static function offer() {
		$empty = array(
			'type'   => 'fixed',
			'amount' => 0.0,
			'label'  => '',
		);
		if ( ! Hub_Settings::is_enabled( 'havale' ) ) {
			return $empty;
		}
		$settings = Hub_Settings::get( 'havale' );
		$type     = isset( $settings['discount_type'] ) ? (string) $settings['discount_type'] : 'fixed';
		if ( 'percent' !== $type ) {
			$type = 'fixed';
		}
		$raw = isset( $settings['discount_value'] ) ? str_replace( ',', '.', (string) $settings['discount_value'] ) : '0';
		$amount = (float) $raw;
		if ( $amount < 0 ) {
			$amount = 0;
		}
		if ( 'percent' === $type && $amount > 100 ) {
			$amount = 100;
		}
		$shown = ( floor( $amount ) === $amount ) ? (string) (int) $amount : rtrim( rtrim( number_format( $amount, 2, ',', '' ), '0' ), ',' );
		if ( 'percent' === $type ) {
			$label = '%' . $shown . ' ' . __( 'indirim', 'hub-entegrasyon' );
		} else {
			$label = $shown . ' TL ' . __( 'indirim', 'hub-entegrasyon' );
		}
		return array(
			'type'   => $type,
			'amount' => $amount,
			'label'  => $label,
		);
	}
}
