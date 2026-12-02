<?php
/**
 * Shared safety rules for payment gateways.
 *
 * Every gateway callback is a public URL, also on shops that never use that bank.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Pay_Guard
 */
class Hub_Pay_Guard {

	/**
	 * Currencies each bank integration can really charge.
	 * Anything else used to be sent to the bank as TRY.
	 *
	 * @var array<string,string[]>
	 */
	protected static $currencies = array(
		'qnb'           => array( 'TRY' ),
		'vakifbank'     => array( 'TRY' ),
		'kuveytturk'    => array( 'TRY', 'USD', 'EUR' ),
		'ziraatpay'     => array( 'TRY', 'USD', 'EUR' ),
		'akbank'        => array( 'TRY', 'USD', 'EUR' ),
		'tosla'         => array( 'TRY', 'USD', 'EUR' ),
		'garanti'       => array( 'TRY', 'USD', 'EUR' ),
		'vakifkatilim'  => array( 'TRY', 'USD', 'EUR' ),
		'posnet'        => array( 'TRY', 'USD', 'EUR' ),
		'isbank'        => array( 'TRY', 'USD', 'EUR' ),
		'teb'           => array( 'TRY', 'USD', 'EUR' ),
		'turkiyefinans' => array( 'TRY', 'USD', 'EUR' ),
		'ziraatbank'    => array( 'TRY', 'USD', 'EUR' ),
		'shopier_pos'   => array( 'TRY', 'USD', 'EUR' ),
		'iyzico'        => array( 'TRY', 'USD', 'EUR', 'GBP' ),
		'paytr'         => array( 'TRY', 'USD', 'EUR', 'GBP' ),
		'moka'          => array( 'TRY', 'USD', 'EUR', 'GBP' ),
		'craftgate'     => array( 'TRY', 'USD', 'EUR', 'GBP' ),
	);

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'available' ), 20 );
	}

	/**
	 * Hide gateways that miss credentials or cannot charge this currency.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function available( $gateways ) {
		if ( ! is_array( $gateways ) ) {
			return $gateways;
		}
		$currency = self::active_currency();
		foreach ( array_keys( $gateways ) as $gateway_id ) {
			if ( 0 !== strpos( (string) $gateway_id, 'hub_' ) ) {
				continue;
			}
			$id = substr( $gateway_id, 4 );
			if ( ! Hub_Registry::get( $id ) ) {
				continue;
			}
			if ( ! Hub_Settings::is_configured( $id ) || ! self::supports( $id, $currency ) ) {
				unset( $gateways[ $gateway_id ] );
			}
		}
		return $gateways;
	}

	/**
	 * @param string $id       Integration id.
	 * @param string $currency Currency code.
	 * @return bool
	 */
	public static function supports( $id, $currency ) {
		if ( ! isset( self::$currencies[ $id ] ) ) {
			return true;
		}
		$currency = strtoupper( (string) $currency );
		$currency = 'TL' === $currency ? 'TRY' : $currency;
		return in_array( $currency, self::$currencies[ $id ], true );
	}

	/**
	 * Currency of the order being paid, otherwise of the shop.
	 *
	 * @return string
	 */
	protected static function active_currency() {
		$order_id = absint( get_query_var( 'order-pay' ) );
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		return $order ? $order->get_currency() : get_woocommerce_currency();
	}

	/**
	 * Refuse bank callbacks while the integration has no credentials.
	 * With an empty secret anyone could compute a valid signature.
	 *
	 * @param string   $id   Integration id.
	 * @param string[] $keys Setting keys that must not be empty.
	 * @return array Settings.
	 */
	public static function settings_or_die( $id, $keys = array() ) {
		$settings = Hub_Settings::get( $id );
		$ready    = Hub_Settings::is_configured( $id );
		foreach ( $keys as $key ) {
			if ( ! isset( $settings[ $key ] ) || '' === trim( (string) $settings[ $key ] ) ) {
				$ready = false;
			}
		}
		if ( ! $ready ) {
			wp_die( esc_html__( 'Bu ödeme yöntemi kullanımda değil.', 'hub-entegrasyon' ), '', array( 'response' => 403 ) );
		}
		return $settings;
	}

	/**
	 * Bank order number: alphanumeric, unique per attempt, not guessable, at most 20 chars.
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function oid( $order_id ) {
		$tail = strtoupper( bin2hex( random_bytes( 6 ) ) );
		return substr( 'H' . (int) $order_id . 'T' . $tail, 0, 20 );
	}

	/**
	 * Find an order by the bank order number, bound to the gateway that created it.
	 *
	 * @param string $meta_key   Meta key.
	 * @param string $value      Bank order number.
	 * @param string $gateway_id Gateway id.
	 * @return WC_Order|false
	 */
	public static function find( $meta_key, $value, $gateway_id ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return false;
		}
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'type'       => 'shop_order',
				'meta_key'   => $meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$order  = $orders ? $orders[0] : false;
		if ( ! $order || ! hash_equals( (string) $order->get_meta( $meta_key ), $value ) ) {
			return false;
		}
		return $gateway_id === $order->get_payment_method() ? $order : false;
	}

	/**
	 * Redirect after an unsigned hit on an already paid order.
	 * The order-received URL holds the order key, so only the owner gets it.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function already_paid( $order ) {
		$user = get_current_user_id();
		$own  = $user && (int) $order->get_customer_id() === $user;
		wp_safe_redirect( $own ? $order->get_checkout_order_received_url() : wc_get_page_permalink( 'myaccount' ) );
		exit;
	}

	/**
	 * Show a message and go back to checkout without touching the order status.
	 *
	 * @param string        $message Message.
	 * @param WC_Order|null $order   Adds a private note when given.
	 */
	public static function back( $message, $order = null ) {
		$message = wp_strip_all_tags( (string) $message );
		if ( $order ) {
			$order->add_order_note( $message );
		}
		if ( function_exists( 'wc_add_notice' ) && WC()->session ) {
			wc_add_notice( esc_html( $message ), 'error' );
		}
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * Complete a verified payment, or park it when the order total changed meanwhile.
	 *
	 * @param WC_Order   $order   Order.
	 * @param string     $txn     Transaction id.
	 * @param float|null $charged Amount the bank charged.
	 */
	public static function complete( $order, $txn = '', $charged = null ) {
		if ( ! $order->is_paid() ) {
			if ( null !== $charged && (float) $charged + 0.009 < (float) $order->get_total() ) {
				$order->set_transaction_id( (string) $txn );
				$order->update_status(
					'on-hold',
					sprintf(
						/* translators: 1: charged amount, 2: order total */
						__( 'Bankadan çekilen tutar (%1$s) sipariş toplamından (%2$s) düşük. Kontrol edin.', 'hub-entegrasyon' ),
						$charged,
						$order->get_total()
					)
				);
			} else {
				$order->payment_complete( (string) $txn );
			}
		}
		if ( WC()->cart ) {
			WC()->cart->empty_cart();
		}
		$order->save();
	}
}
