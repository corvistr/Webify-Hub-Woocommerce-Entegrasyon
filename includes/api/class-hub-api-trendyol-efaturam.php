<?php
/**
 * Trendyol E-Faturam. Pazaryeri satıcı anahtarından ayrı partner hesabı.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Trendyol_Efaturam
 */
class Hub_API_Trendyol_Efaturam {

	/**
	 * Partner and customer sign-in.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$session = self::session( $settings );
		return is_wp_error( $session ) ? $session : true;
	}

	/**
	 * Create an e-invoice or e-archive for a WooCommerce order.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order    Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $settings, $order ) {
		$session = self::session( $settings );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$buyer = self::buyer( $order, $settings );
		$earsiv = 11 === strlen( $buyer['taxId'] );
		$path   = $earsiv ? '/api/invoice/documents/earchive' : '/api/invoice/documents/outgoing-einvoice';
		$body   = array(
			'companyId'        => $session['companyId'],
			'userId'           => $session['userId'],
			'source'           => 'PARTNER',
			'autoInvoiceId'    => true,
			'localReferenceId' => 'wc-' . $order->get_id(),
			'currencyInfo'     => array( 'currency' => 'TRY' ),
			'recipientInfo'    => $buyer,
			'orderInfos'       => array(
				array(
					'orderId'   => (string) $order->get_order_number(),
					'orderDate' => $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : gmdate( 'Y-m-d' ),
				),
			),
			'notes'            => array( sprintf( 'WooCommerce #%s', $order->get_order_number() ) ),
			'invoiceLines'     => self::lines( $order ),
			'totalPrice'       => round( (float) $order->get_total(), 2 ),
		);
		$res = self::request( $settings, 'POST', $path, $body, $session['token'] );
		// Only a clear "not an e-Fatura payer" answer may fall back. After a timeout the first
		// invoice can exist already, and a second one would be a duplicate.
		$status = is_wp_error( $res ) && is_array( $res->get_error_data() ) ? (int) ( $res->get_error_data()['http'] ?? 0 ) : 0;
		if ( ! $earsiv && in_array( $status, array( 400, 404, 422 ), true ) ) {
			$res = self::request( $settings, 'POST', '/api/invoice/documents/earchive', $body, $session['token'] );
			$earsiv = ! is_wp_error( $res );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = $res['data'];
		$uuid = self::pick( $data, array( 'invoiceUuid', 'uuid', 'ettn' ) );
		$no   = self::pick( $data, array( 'invoiceId', 'invoiceNumber', 'documentNo' ) );
		$url  = self::pick( $data, array( 'pdfUrl', 'invoiceLink', 'url', 'link' ) );
		return array(
			'uuid'    => $uuid,
			'number'  => $no,
			'type'    => $earsiv ? 'earsiv' : 'efatura',
			'url'     => ( 0 === strpos( $url, 'http://' ) || 0 === strpos( $url, 'https://' ) ) ? $url : '',
			'message' => $no ? sprintf( __( 'Trendyol E-Faturam %s', 'hub-entegrasyon' ), $no ) : __( 'Trendyol E-Faturam faturası oluşturuldu.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	protected static function session( $settings ) {
		$sign = self::request(
			$settings,
			'POST',
			'/signIn',
			array(
				'username' => (string) ( $settings['partner_username'] ?? '' ),
				'password' => (string) ( $settings['partner_password'] ?? '' ),
			)
		);
		if ( is_wp_error( $sign ) ) {
			return $sign;
		}
		$partner = self::pick( $sign['data'], array( 'accessToken', 'token' ) );
		if ( '' === $partner ) {
			return new WP_Error( 'hub_tyf_auth', __( 'Trendyol E-Faturam partner oturumu açılmadı.', 'hub-entegrasyon' ) );
		}
		$tax = preg_replace( '/\D+/', '', (string) ( $settings['tax_id'] ?? '' ) );
		$customer = self::request(
			$settings,
			'POST',
			'/customerSignIn',
			array(
				'email'    => (string) ( $settings['customer_email'] ?? '' ),
				'password' => (string) ( $settings['customer_password'] ?? '' ),
				'taxId'    => $tax,
			),
			$partner
		);
		if ( is_wp_error( $customer ) ) {
			return $customer;
		}
		$token = self::pick( $customer['data'], array( 'accessToken', 'token' ) );
		if ( '' === $token ) {
			return new WP_Error( 'hub_tyf_auth', __( 'Trendyol E-Faturam satıcı oturumu açılmadı.', 'hub-entegrasyon' ) );
		}
		return array(
			'token'     => $token,
			'companyId' => isset( $customer['data']['companyId'] ) ? $customer['data']['companyId'] : 0,
			'userId'    => isset( $customer['data']['userId'] ) ? $customer['data']['userId'] : 0,
		);
	}

	/**
	 * @param WC_Order $order    Order.
	 * @param array    $settings Settings.
	 * @return array<string,string>
	 */
	protected static function buyer( $order, $settings ) {
		$meta = (string) ( $settings['vkn_meta'] ?? 'vat_number' );
		$tax  = preg_replace( '/\D+/', '', (string) $order->get_meta( $meta ) );
		if ( strlen( $tax ) < 10 ) {
			$tax = '11111111111';
		}
		$first = trim( (string) $order->get_billing_first_name() );
		$last  = trim( (string) $order->get_billing_last_name() );
		if ( strlen( $first ) < 2 ) {
			$first = 'Alici';
		}
		$city = trim( (string) Hub_Place::il( $order, 'billing' ) );
		if ( strlen( $city ) < 2 ) {
			$city = 'Istanbul';
		}
		$info = array(
			'taxId'       => $tax,
			'countryCode' => 'TR',
			'city'        => $city,
			'name'        => $first,
		);
		if ( strlen( $last ) >= 2 ) {
			$info['surname'] = $last;
		}
		$company = trim( (string) $order->get_billing_company() );
		if ( strlen( $company ) >= 2 ) {
			$info['name'] = function_exists( 'mb_substr' ) ? mb_substr( $company, 0, 127 ) : substr( $company, 0, 127 );
		}
		$district = trim( (string) Hub_Place::ilce( $order, 'billing' ) );
		if ( strlen( $district ) >= 2 ) {
			$info['district'] = $district;
		}
		$address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		if ( strlen( $address ) >= 2 ) {
			$info['address'] = function_exists( 'mb_substr' ) ? mb_substr( $address, 0, 255 ) : substr( $address, 0, 255 );
		}
		$email = (string) $order->get_billing_email();
		if ( false !== strpos( $email, '@' ) ) {
			$info['email'] = $email;
		}
		$office = (string) $order->get_meta( 'tax_office' );
		if ( strlen( $office ) >= 2 ) {
			$info['taxOffice'] = $office;
		}
		return $info;
	}

	/**
	 * @param WC_Order $order Order.
	 * @return array<int,array<string,mixed>>
	 */
	protected static function lines( $order ) {
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';
		$lines = array();
		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			$qty  = max( 1, (float) $item->get_quantity() );
			$net  = (float) $item->get_total();
			$rate = Hub_UBL::vat_percent( $item );
			$lines[] = array(
				'productName' => wp_strip_all_tags( $item->get_name() ),
				'quantity'    => $qty,
				'unitCode'    => 'C62',
				'unitPrice'   => round( $net / $qty, 2 ),
				'vatRate'     => $rate,
			);
		}
		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$net = (float) $ship->get_total();
			if ( $net <= 0 ) {
				continue;
			}
			$rate = Hub_UBL::vat_percent( $ship );
			$lines[] = array(
				'productName' => $ship->get_name() ? $ship->get_name() : __( 'Kargo', 'hub-entegrasyon' ),
				'quantity'    => 1,
				'unitCode'    => 'C62',
				'unitPrice'   => round( $net, 2 ),
				'vatRate'     => $rate,
			);
		}
		if ( ! $lines ) {
			$lines[] = array(
				'productName' => sprintf( 'Sipariş #%s', $order->get_order_number() ),
				'quantity'    => 1,
				'unitCode'    => 'C62',
				'unitPrice'   => round( max( 0, (float) $order->get_total() - (float) $order->get_total_tax() ), 2 ),
				'vatRate'     => ( (float) $order->get_total() - (float) $order->get_total_tax() ) > 0 ? round( ( (float) $order->get_total_tax() / ( (float) $order->get_total() - (float) $order->get_total_tax() ) ) * 100, 2 ) : 0,
			);
		}
		return $lines;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $method   Method.
	 * @param string $path     Path.
	 * @param array  $body     Body.
	 * @param string $token    Bearer token.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $path, $body, $token = '' ) {
		$host = 'test' === ( $settings['environment'] ?? 'live' ) ? 'https://stage-apigateway.trendyolefaturam.com' : 'https://apigateway.trendyolefaturam.com';
		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		);
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$res = wp_remote_request(
			$host . $path,
			array(
				'method'  => $method,
				'timeout' => 45,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$detail = '';
			if ( is_array( $data ) ) {
				$detail = isset( $data['detail'] ) ? (string) $data['detail'] : ( isset( $data['title'] ) ? (string) $data['title'] : ( isset( $data['message'] ) ? (string) $data['message'] : '' ) );
			}
			if ( '' === $detail ) {
				$detail = sprintf( __( 'Trendyol E-Faturam yanıtı %d.', 'hub-entegrasyon' ), $code );
			}
			return new WP_Error( 'hub_tyf', $detail, array( 'http' => $code ) );
		}
		return array( 'data' => is_array( $data ) ? $data : array() );
	}

	/**
	 * @param array $data Data.
	 * @param array $keys Keys.
	 * @return string
	 */
	protected static function pick( $data, $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $data[ $key ] ) && ! is_array( $data[ $key ] ) && '' !== (string) $data[ $key ] ) {
				return (string) $data[ $key ];
			}
		}
		return '';
	}
}
