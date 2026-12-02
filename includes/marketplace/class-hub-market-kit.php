<?php
/**
 * Helpers shared by every marketplace sync.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Market_Kit
 */
class Hub_Market_Kit {

	/**
	 * Orders created while a guarded import runs.
	 *
	 * @var int[]
	 */
	protected static $created = array();

	/**
	 * Own stock code. The default getter hands a variation its parent's code, which sent
	 * every variation to the marketplace under one barcode.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function sku( $product ) {
		return trim( (string) $product->get_sku( 'edit' ) );
	}

	/**
	 * WooCommerce throws on a malformed address.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function mail( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		return is_email( $value ) ? $value : '';
	}

	/**
	 * Save a stock queue without losing sales queued while the requests were running.
	 *
	 * @param string $option Option.
	 * @param array  $start  Queue at the beginning.
	 * @param array  $keep   Rows to retry.
	 */
	public static function save_queue( $option, $start, $keep ) {
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$now = get_option( $option, array() );
		foreach ( is_array( $now ) ? $now : array() as $id => $stamp ) {
			if ( ! isset( $start[ $id ] ) || $start[ $id ] !== $stamp ) {
				$keep[ $id ] = $stamp;
			}
		}
		update_option( $option, $keep, false );
	}

	/**
	 * Statuses for "do we have this order already". A trashed order must not be imported again.
	 *
	 * @return string[]
	 */
	public static function any_status() {
		return array_merge( array_keys( wc_get_order_statuses() ), array( 'trash' ) );
	}

	/**
	 * The marketplace ships this order with its own cargo code and informs its own customer.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function ships_itself( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return false;
		}
		foreach ( array( '_hub_ty_package', '_hub_hb_order', '_hub_cs_order', '_hub_n11_order', '_hub_n11_package', '_hub_idf_shipment' ) as $key ) {
			if ( $order->get_meta( $key ) ) {
				return true;
			}
		}
		return 'FBA' === $order->get_meta( '_hub_az_channel' );
	}

	/**
	 * Run a callback without shop e-mails. A broken row is logged and its half order removed,
	 * so it cannot stop the rows after it.
	 *
	 * @param callable $callback Callback.
	 * @param array    $args     Arguments.
	 * @param string   $channel  Log channel.
	 * @return mixed
	 */
	public static function quiet( $callback, $args, $channel ) {
		if ( is_array( $callback ) && $callback[0] instanceof WC_Order && $callback[0]->has_status( 'trash' ) ) {
			return null;
		}
		$hooks = array(
			'woocommerce_email_enabled_new_order',
			'woocommerce_email_enabled_customer_processing_order',
			'woocommerce_email_enabled_customer_completed_order',
			'woocommerce_email_enabled_cancelled_order',
			'woocommerce_email_enabled_customer_cancelled_order',
			'woocommerce_email_enabled_customer_refunded_order',
		);
		foreach ( $hooks as $hook ) {
			add_filter( $hook, '__return_false', 99 );
		}
		self::$created = array();
		add_action( 'woocommerce_new_order', array( __CLASS__, 'remember' ), 1 );
		$result = null;
		try {
			$result = call_user_func_array( $callback, $args );
		} catch ( \Throwable $e ) {
			Hub_Logger::add( $channel, 'error', $e->getMessage() );
			foreach ( self::$created as $order_id ) {
				$order = wc_get_order( $order_id );
				if ( $order && $order->has_status( array( 'pending', 'auto-draft', 'checkout-draft' ) ) ) {
					$order->delete( true );
				}
			}
		} finally {
			remove_action( 'woocommerce_new_order', array( __CLASS__, 'remember' ), 1 );
			foreach ( $hooks as $hook ) {
				remove_filter( $hook, '__return_false', 99 );
			}
		}
		return $result;
	}

	/**
	 * @param int $order_id Order id.
	 */
	public static function remember( $order_id ) {
		self::$created[] = (int) $order_id;
	}

	/**
	 * A duplicated product must not control the original listing.
	 *
	 * @param array $keys Meta keys.
	 * @return array
	 */
	public static function duplicate_meta( $keys ) {
		return array_merge( (array) $keys, array( '_hub_shopier_id', '_hub_shopier_picks', '_hub_listing' ) );
	}
}
