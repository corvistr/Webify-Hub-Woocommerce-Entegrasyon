<?php
/**
 * Hepsiburada e-Faturam. Pazaryeri listeleme şifresinden ayrı hesap.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Hb_Efaturam
 */
class Hub_API_Hb_Efaturam {

	/**
	 * Credential check. A missing invoice id still proves the account answers.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$res = self::call(
			$settings,
			'GetOutboxInvoiceStatusWithLogs',
			array(
				'invoiceIds' => array( '00000000-0000-0000-0000-000000000000' ),
			)
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Save a UBL draft and send it.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order    Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $settings, $order ) {
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';
		$meta = (string) ( $settings['vkn_meta'] ?? 'vat_number' );
		$tax  = preg_replace( '/\D+/', '', (string) $order->get_meta( $meta ) );
		$uuid = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'hb', true );
		$profile = 10 === strlen( $tax ) ? 'TEMELFATURA' : 'EARSIVFATURA';
		$xml = Hub_UBL::invoice(
			$order,
			array(
				'vkn'           => preg_replace( '/\D+/', '', (string) ( $settings['vkn'] ?? '' ) ),
				'unvan'         => (string) ( $settings['unvan'] ?? '' ),
				'vergi_dairesi' => (string) ( $settings['vergi_dairesi'] ?? '' ),
				'adres'         => (string) ( $settings['adres'] ?? '' ),
				'ilce'          => (string) ( $settings['ilce'] ?? '' ),
				'il'            => (string) ( $settings['il'] ?? '' ),
				'telefon'       => (string) ( $settings['telefon'] ?? '' ),
				'email'         => (string) ( $settings['email'] ?? '' ),
			),
			array(
				'uuid'        => $uuid,
				'belge_no'    => '',
				'profile'     => $profile,
				'buyer_vkn'   => $tax,
				'buyer_unvan' => $order->get_billing_company() ? $order->get_billing_company() : trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			)
		);
		$saved = self::call(
			$settings,
			'SaveAsDraft',
			array(
				'invoices' => array(
					array(
						'LocalDocumentId' => 'wc-' . $order->get_id(),
						'Invoice'         => $xml,
					),
				),
			)
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$sent = self::call(
			$settings,
			'SendDraft',
			array(
				'invoiceIds' => array( $uuid ),
			)
		);
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		$url = self::pick_url( $sent['data'] );
		return array(
			'uuid'    => $uuid,
			'type'    => 'EARSIVFATURA' === $profile ? 'earsiv' : 'efatura',
			'url'     => $url,
			'message' => __( 'Hepsiburada e-Faturam faturası gönderildi.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $action   Action name.
	 * @param array  $params   Parameters without userInfo.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $action, $params ) {
		$user = (string) ( $settings['username'] ?? '' );
		$pass = (string) ( $settings['password'] ?? '' );
		if ( '' === $user || '' === $pass ) {
			return new WP_Error( 'hub_cfg', __( 'Hepsiburada e-Faturam kullanıcı adı ve şifre gerekli.', 'hub-entegrasyon' ) );
		}
		$params['userInfo'] = array(
			'Username' => $user,
			'Password' => $pass,
		);
		$host = 'test' === ( $settings['environment'] ?? 'live' ) ? 'https://testapi.hepsiburadaefaturam.com' : 'https://api.hepsiburadaefaturam.com';
		$res  = wp_remote_post(
			$host . '/api/BasicIntegrationApi',
			array(
				'timeout' => 45,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'Action'     => $action,
						'parameters' => $params,
					)
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 'GetOutboxInvoiceStatusWithLogs' === $action && $code >= 200 && $code < 300 ) {
			return array( 'data' => is_array( $data ) ? $data : array() );
		}
		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $data ) && isset( $data['Message'] ) ? (string) $data['Message'] : '';
			if ( '' === $message && is_array( $data ) && isset( $data['message'] ) ) {
				$message = (string) $data['message'];
			}
			if ( '' === $message ) {
				$message = sprintf( __( 'Hepsiburada e-Faturam yanıtı %d.', 'hub-entegrasyon' ), $code );
			}
			return new WP_Error( 'hub_hbf', $message );
		}
		if ( is_array( $data ) && isset( $data['Data']['IsSucceded'] ) && ! $data['Data']['IsSucceded'] ) {
			$detail = isset( $data['Data']['Message'] ) ? (string) $data['Data']['Message'] : __( 'Hepsiburada e-Faturam işlemi tamamlanmadı.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_hbf', $detail );
		}
		return array( 'data' => is_array( $data ) ? $data : array() );
	}

	/**
	 * @param array $data Response.
	 * @return string
	 */
	protected static function pick_url( $data ) {
		$flat = wp_json_encode( $data );
		if ( is_string( $flat ) && preg_match( '#https?://[^"\s]+#', $flat, $match ) ) {
			return $match[0];
		}
		return '';
	}
}
