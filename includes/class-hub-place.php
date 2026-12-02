<?php
/**
 * Province / district of an order.
 *
 * WooCommerce checkout stores the province as a code in "state" (TR34) and the district in
 * "city". Marketplace orders arrive the other way round: province in "city", district in
 * "state". Carriers and invoice services need both by name.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Place
 */
class Hub_Place {

	/**
	 * @param WC_Order $order Order.
	 * @param string   $kind  billing or shipping.
	 * @return string
	 */
	public static function il( $order, $kind = 'shipping' ) {
		return self::get( $order, $kind )['il'];
	}

	/**
	 * @param WC_Order $order Order.
	 * @param string   $kind  billing or shipping.
	 * @return string
	 */
	public static function ilce( $order, $kind = 'shipping' ) {
		return self::get( $order, $kind )['ilce'];
	}

	/**
	 * @param WC_Order $order Order.
	 * @param string   $kind  billing or shipping.
	 * @return array{il:string,ilce:string}
	 */
	public static function get( $order, $kind ) {
		if ( 'shipping' === $kind && '' === trim( $order->get_shipping_city() . $order->get_shipping_state() ) ) {
			$kind = 'billing';
		}
		if ( 'billing' === $kind ) {
			return self::resolve( $order->get_billing_state(), $order->get_billing_city(), $order->get_billing_country() );
		}
		return self::resolve( $order->get_shipping_state(), $order->get_shipping_city(), $order->get_shipping_country() );
	}

	/**
	 * @param string $state   WooCommerce state.
	 * @param string $city    WooCommerce city.
	 * @param string $country Country code.
	 * @return array{il:string,ilce:string}
	 */
	public static function resolve( $state, $city, $country = 'TR' ) {
		$state = trim( (string) $state );
		$city  = trim( (string) $city );
		if ( '' !== (string) $country && 'TR' !== $country ) {
			return array(
				'il'   => $city,
				'ilce' => $state,
			);
		}
		$list = self::provinces();
		if ( isset( $list[ strtoupper( $state ) ] ) ) {
			return array(
				'il'   => $list[ strtoupper( $state ) ],
				'ilce' => $city,
			);
		}
		$names = array_map( array( __CLASS__, 'fold' ), $list );
		// Marketplace order: province in "city".
		if ( '' !== $city && in_array( self::fold( $city ), $names, true ) ) {
			return array(
				'il'   => $city,
				'ilce' => $state,
			);
		}
		if ( '' !== $state && in_array( self::fold( $state ), $names, true ) ) {
			return array(
				'il'   => $state,
				'ilce' => $city,
			);
		}
		return array(
			'il'   => '' !== $city ? $city : $state,
			'ilce' => '' !== $city ? $state : '',
		);
	}

	/**
	 * Compare Turkish names without case and accent differences.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function fold( $text ) {
		$text = strtr(
			trim( (string) $text ),
			array(
				'İ' => 'i',
				'I' => 'i',
				'ı' => 'i',
				'Ş' => 's',
				'ş' => 's',
				'Ğ' => 'g',
				'ğ' => 'g',
				'Ü' => 'u',
				'ü' => 'u',
				'Ö' => 'o',
				'ö' => 'o',
				'Ç' => 'c',
				'ç' => 'c',
				'Â' => 'a',
				'â' => 'a',
			)
		);
		return strtolower( $text );
	}

	/**
	 * Whether a carrier text really means "delivered to the buyer".
	 *
	 * "TESLİM EDİLEMEDİ", "Teslim alındı" or "Teslimatta" do not.
	 *
	 * @param string $text Status text.
	 * @return bool
	 */
	public static function delivered( $text ) {
		return 1 === preg_match( '/teslim\s+edil(di|mis)/', self::fold( $text ) );
	}

	/**
	 * @return array<string,string>
	 */
	protected static function provinces() {
		static $list = null;
		if ( null === $list ) {
			$states = function_exists( 'WC' ) && WC() && WC()->countries ? WC()->countries->get_states( 'TR' ) : array();
			$list   = is_array( $states ) ? $states : array();
		}
		return $list;
	}
}
