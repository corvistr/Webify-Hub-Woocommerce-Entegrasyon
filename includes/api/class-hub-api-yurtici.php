<?php
/**
 * Shared SOAP helper + Yurtiçi client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Yurtici
 */
class Hub_API_Yurtici {

	const LIVE_WSDL = 'https://ws.yurticikargo.com/KOPSWebServices/ShippingOrderDispatcherServices?wsdl';
	const TEST_WSDL = 'https://testws.yurticikargo.com/KOPSWebServices/ShippingOrderDispatcherServices?wsdl';

	/**
	 * Test WSDL reachability + credentials presence.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['ws_username'] ) || empty( $settings['ws_password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'WS kullanıcı ve şifre gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		return array( 'message' => __( 'Yurtiçi WSDL erişilebilir, kimlik bilgileri kayıtlı.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create shipment for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'yurtici' );
		$client   = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$cargo_key = substr( preg_replace( '/\D+/', '', (string) $order->get_id() . time() ), 0, 12 );
		if ( strlen( $cargo_key ) < 12 ) {
			$cargo_key = str_pad( $cargo_key, 12, '0', STR_PAD_LEFT );
		}

		$address = trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() );
		if ( strlen( $address ) < 10 ) {
			$address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		}
		$place = Hub_Place::get( $order, 'shipping' );
		$city  = $place['il'];
		$town  = $place['ilce'];
		$phone = preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );
		if ( 12 === strlen( $phone ) && 0 === strpos( $phone, '90' ) ) {
			$phone = substr( $phone, 2 );
		}
		if ( 11 === strlen( $phone ) && '0' === $phone[0] ) {
			$phone = substr( $phone, 1 );
		}

		$vo = array(
			'cargoKey'           => $cargo_key,
			'invoiceKey'         => (string) $order->get_order_number(),
			'receiverCustName'   => $order->get_formatted_shipping_full_name() ?: $order->get_formatted_billing_full_name(),
			'receiverAddress'    => $address,
			'receiverPhone1'     => $phone,
			'receiverPhone2'     => '',
			'receiverPhone3'     => '',
			'cityName'           => $city,
			'townName'           => $town,
			'custProdId'         => '',
			'desi'               => '',
			'kg'                 => '',
			'cargoCount'         => 1,
			'waybillNo'          => $settings['waybill_no'] ?? '',
			'specialField1'      => '',
			'specialField2'      => '',
			'specialField3'      => '',
			'ttCollectionType'   => '',
			'ttInvoiceAmount'    => '',
			'ttDocumentId'       => '',
			'ttDocumentSaveType' => '',
			'orgReceiverCustId'  => '',
			'description'        => '',
			'taxNumber'          => '',
			'taxOfficeId'        => '',
			'taxOfficeName'      => '',
			'orgGeoCode'         => '',
			'privilegeOrder'     => '',
			'dcSelectedCredit'   => '',
			'dcCreditRule'       => '',
			'emailAddress'       => $order->get_billing_email(),
		);

		try {
			$result = $client->createShipment(
				array(
					'wsUserName'     => $settings['ws_username'],
					'wsPassword'     => $settings['ws_password'],
					'userLanguage'   => 'TR',
					'ShippingOrderVO'=> array( (object) $vo ),
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_yk', $e->getMessage() );
		}

		$bad = self::refused( $result );
		if ( '' !== $bad ) {
			return new WP_Error( 'hub_yk', $bad );
		}

		return array(
			'tracking' => $cargo_key,
			'raw'      => $result,
		);
	}

	/**
	 * Query shipment status.
	 *
	 * @param array  $settings Settings.
	 * @param string $cargo_key Cargo key.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $cargo_key ) {
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$result = $client->queryShipment(
				array(
					'wsUserName'     => $settings['ws_username'],
					'wsPassword'     => $settings['ws_password'],
					'wsLanguage'     => 'TR',
					'keys'           => $cargo_key,
					'keyType'        => 0,
					'addHistoricalData' => true,
					'onlyTracking'   => false,
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_yk', $e->getMessage() );
		}
		$out = self::parse_track( $result );
		if ( null === $out ) {
			return new WP_Error( 'hub_yk', __( 'Yurtiçi takip kaydı bulunamadı.', 'hub-entegrasyon' ) );
		}
		return $out;
	}

	/**
	 * Cancel a shipment before pickup.
	 *
	 * @param array  $settings Settings.
	 * @param string $cargo_key Cargo key.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $cargo_key ) {
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$result = $client->cancelShipment(
				array(
					'wsUserName' => $settings['ws_username'],
					'wsPassword' => $settings['ws_password'],
					'userLanguage' => 'TR',
					'cargoKeys'  => $cargo_key,
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_yk', $e->getMessage() );
		}
		$bad = self::refused( $result );
		return '' !== $bad ? new WP_Error( 'hub_yk', $bad ) : true;
	}

	/**
	 * Error text when Yurtiçi refused the request. The service answers HTTP 200 for both.
	 *
	 * @param mixed $result SOAP result.
	 * @return string Empty when accepted.
	 */
	protected static function refused( $result ) {
		$vo = is_object( $result ) && isset( $result->ShippingOrderResultVO ) ? $result->ShippingOrderResultVO : null;
		if ( ! is_object( $vo ) ) {
			return __( 'Yurtiçi cevabı okunamadı.', 'hub-entegrasyon' );
		}
		foreach ( array( 'shippingOrderDetailVO', 'shippingCancelDetailVO' ) as $key ) {
			$rows = isset( $vo->$key ) ? $vo->$key : array();
			foreach ( is_array( $rows ) ? $rows : array( $rows ) as $row ) {
				if ( ! empty( $row->errCode ) && '0' !== (string) $row->errCode ) {
					return isset( $row->errMessage ) && '' !== (string) $row->errMessage ? (string) $row->errMessage : 'Yurtiçi ' . $row->errCode;
				}
			}
		}
		if ( isset( $vo->outFlag ) && '0' !== (string) $vo->outFlag ) {
			return ! empty( $vo->outResult ) ? (string) $vo->outResult : 'Yurtiçi outFlag ' . $vo->outFlag;
		}
		return '';
	}

	/**
	 * Parse queryShipment result.
	 *
	 * @param mixed $result SOAP result.
	 * @return array|null
	 */
	protected static function parse_track( $result ) {
		$vo = isset( $result->ShippingDeliveryVO->shippingDeliveryDetailVO ) ? $result->ShippingDeliveryVO->shippingDeliveryDetailVO : null;
		if ( is_array( $vo ) ) {
			$vo = $vo[0] ?? null;
		}
		if ( ! is_object( $vo ) || ( ! empty( $vo->errCode ) && '0' !== (string) $vo->errCode ) ) {
			return null;
		}
		$code  = isset( $vo->operationCode ) ? trim( (string) $vo->operationCode ) : '';
		$label = isset( $vo->operationMessage ) ? trim( (string) $vo->operationMessage ) : '';
		return array(
			'code'  => $code,
			'label' => '' !== $label ? $label : __( 'Durum bekleniyor', 'hub-entegrasyon' ),
			'done'  => '5' === $code || Hub_Place::delivered( $label ),
		);
	}

	/**
	 * Soap client.
	 *
	 * @param array $settings Settings.
	 * @return SoapClient|WP_Error
	 */
	protected static function client( $settings ) {
		if ( ! class_exists( 'SoapClient' ) ) {
			return new WP_Error( 'hub_no_soap', __( 'PHP SoapClient yüklü değil.', 'hub-entegrasyon' ) );
		}
		$wsdl = ! empty( $settings['wsdl_url'] ) ? $settings['wsdl_url'] : ( 'live' === ( $settings['environment'] ?? 'test' ) ? self::LIVE_WSDL : self::TEST_WSDL );
		try {
			return new SoapClient(
				$wsdl,
				array(
					'trace'              => true,
					'exceptions'         => true,
					'cache_wsdl'         => WSDL_CACHE_NONE,
					'connection_timeout' => 20,
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_wsdl', $e->getMessage() );
		}
	}
}
