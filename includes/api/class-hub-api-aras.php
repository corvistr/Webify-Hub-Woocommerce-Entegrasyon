<?php
/**
 * Aras Kargo SOAP client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Aras
 */
class Hub_API_Aras {

	const LIVE_WSDL = 'https://customerws.araskargo.com.tr/arascargoservice.asmx?WSDL';
	const TEST_WSDL = 'https://customerservicestest.araskargo.com.tr/arascargoservice/arascargoservice.asmx?WSDL';

	/**
	 * Test.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['username'] ) || empty( $settings['password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Kullanıcı adı ve şifre gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		return array( 'message' => __( 'Aras WSDL erişilebilir, kimlik bilgileri kayıtlı.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create via SetOrder.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'aras' );
		$client   = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$integration = 'WC' . $order->get_id();
		$barcode     = 'AR' . str_pad( (string) $order->get_id(), 10, '0', STR_PAD_LEFT );
		$phone       = substr( preg_replace( '/\D+/', '', $order->get_billing_phone() ), -10 );

		$order_info = array(
			'UserName'              => $settings['username'],
			'Password'              => $settings['password'],
			'TradingWaybillNumber'  => substr( $settings['default_waybill'] ?: ( 'IR' . $order->get_id() ), 0, 16 ),
			'InvoiceNumber'         => substr( (string) $order->get_order_number(), 0, 20 ),
			'IntegrationCode'       => $integration,
			'ReceiverName'          => $order->get_formatted_shipping_full_name() ?: $order->get_formatted_billing_full_name(),
			'ReceiverAddress'       => substr( trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() ), 0, 250 ),
			'ReceiverPhone1'        => $phone,
			'ReceiverCityName'      => Hub_Place::il( $order, 'shipping' ),
			'ReceiverTownName'      => Hub_Place::ilce( $order, 'shipping' ),
			'PieceCount'            => 1,
			'PayorTypeCode'         => intval( $settings['payor_type'] ?? 1 ),
			'IsWorldWide'           => 0,
			'PieceDetails'          => array(
				'PieceDetail' => array(
					array(
						'BarcodeNumber'    => $barcode,
						'Weight'           => '1',
						'VolumetricWeight' => '1',
						'Description'      => 'WooCommerce',
					),
				),
			),
		);

		try {
			$result = $client->SetOrder(
				array(
					'orderInfo' => array( 'Order' => array( $order_info ) ),
					'userName'  => $settings['username'],
					'password'  => $settings['password'],
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_aras', $e->getMessage() );
		}

		// Aras answers HTTP 200 for refused orders too.
		$info = isset( $result->SetOrderResult->OrderResultInfo ) ? $result->SetOrderResult->OrderResultInfo : null;
		$info = is_array( $info ) ? ( $info[0] ?? null ) : $info;
		if ( ! is_object( $info ) || '0' !== trim( (string) ( $info->ResultCode ?? '' ) ) ) {
			$text = is_object( $info ) ? trim( (string) ( $info->ResultCode ?? '' ) . ' ' . (string) ( $info->ResultMessage ?? '' ) ) : '';
			return new WP_Error( 'hub_aras', '' !== $text ? sprintf( 'Aras: %s', $text ) : __( 'Aras cevabı okunamadı.', 'hub-entegrasyon' ) );
		}

		return array(
			'tracking' => $integration,
			'raw'      => $result,
		);
	}

	/**
	 * Track shipment by integration code.
	 *
	 * @param array  $settings Settings.
	 * @param string $integration Integration code.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $integration ) {
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$result = $client->GetQueryJSON(
				array(
					'loginInfo' => array(
						'UserName'     => $settings['username'],
						'Password'     => $settings['password'],
					),
					'queryInfo' => array(
						'QueryType'         => 1,
						'IntegrationCode'   => $integration,
					),
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_aras', $e->getMessage() );
		}
		return self::parse_track( $result );
	}

	/**
	 * Cancel dispatch before pickup.
	 *
	 * @param array  $settings Settings.
	 * @param string $integration Integration code.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $integration ) {
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$result = $client->CancelDispatch(
				array(
					'userName'        => $settings['username'],
					'password'        => $settings['password'],
					'integrationCode' => $integration,
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_aras', $e->getMessage() );
		}
		$info = isset( $result->CancelDispatchResult ) ? $result->CancelDispatchResult : null;
		if ( is_object( $info ) && isset( $info->ResultCode ) && ! in_array( trim( (string) $info->ResultCode ), array( '0', '1' ), true ) ) {
			return new WP_Error( 'hub_aras', trim( $info->ResultCode . ' ' . (string) ( $info->ResultMessage ?? '' ) ) );
		}
		return true;
	}

	/**
	 * Parse tracking result.
	 *
	 * @param mixed $result SOAP result.
	 * @return array|WP_Error
	 */
	protected static function parse_track( $result ) {
		$json = '';
		if ( isset( $result->GetQueryJSONResult ) ) {
			$json = (string) $result->GetQueryJSONResult;
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) || empty( $data ) ) {
			return new WP_Error( 'hub_aras', __( 'Aras takip kaydı bulunamadı.', 'hub-entegrasyon' ) );
		}
		$row = isset( $data[0] ) ? $data[0] : $data;
		$code  = '';
		$label = '';
		if ( ! empty( $row['DURUM_ACIKLAMA'] ) ) {
			$label = (string) $row['DURUM_ACIKLAMA'];
		} elseif ( ! empty( $row['DURUM'] ) ) {
			$label = (string) $row['DURUM'];
		}
		if ( ! empty( $row['DURUM_KODU'] ) ) {
			$code = (string) $row['DURUM_KODU'];
		}
		if ( '' === $label ) {
			$label = __( 'Durum bekleniyor', 'hub-entegrasyon' );
		}
		$done = Hub_Place::delivered( $label );
		return array(
			'code'  => $code,
			'label' => $label,
			'done'  => $done,
		);
	}

	/**
	 * Client.
	 *
	 * @param array $settings Settings.
	 * @return SoapClient|WP_Error
	 */
	protected static function client( $settings ) {
		if ( ! class_exists( 'SoapClient' ) ) {
			return new WP_Error( 'hub_no_soap', __( 'PHP SoapClient yüklü değil.', 'hub-entegrasyon' ) );
		}
		$wsdl = 'live' === ( $settings['environment'] ?? 'test' ) ? self::LIVE_WSDL : self::TEST_WSDL;
		try {
			return new SoapClient(
				$wsdl,
				array(
					'trace'      => true,
					'exceptions' => true,
					'cache_wsdl' => WSDL_CACHE_NONE,
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_wsdl', $e->getMessage() );
		}
	}
}
