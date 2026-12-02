<?php
/**
 * idefix: barcode stock, shipments and invoice link.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

class Hub_API_Idefix {

	/**
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$path = self::pim_path( $settings, 'catalog/' . self::vendor( $settings ) . '/inventory/list?page=1&limit=1' );
		$res  = self::request( $settings, 'GET', self::pim( $settings ) . $path );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Category tree. Product create uses a leaf id. Empty subs means a leaf.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function categories( $settings ) {
		$res = self::request( $settings, 'GET', self::pim( $settings ) . self::pim_path( $settings, 'product-category' ) );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Leaf category attributes. required=true must be sent on create.
	 *
	 * @param array  $settings    Settings.
	 * @param string $category_id Leaf id.
	 * @return array|WP_Error
	 */
	public static function category_attributes( $settings, $category_id ) {
		$path = self::pim_path( $settings, 'category-attribute/' . rawurlencode( (string) $category_id ) );
		$res  = self::request( $settings, 'GET', self::pim( $settings ) . $path );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Brand search by name.
	 *
	 * @param array  $settings Settings.
	 * @param string $name     Query.
	 * @return array|WP_Error
	 */
	public static function search_brands( $settings, $name ) {
		$path = self::pim_path( $settings, 'brand/search-by-name?name=' . rawurlencode( $name ) );
		$res  = self::request( $settings, 'GET', self::pim( $settings ) . $path );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Create products. Content update is not available on this API.
	 *
	 * @param array $settings Settings.
	 * @param array $products Product rows.
	 * @return array|WP_Error
	 */
	public static function create_products( $settings, $products ) {
		$path = self::pim_path( $settings, 'pool/' . self::vendor( $settings ) . '/create' );
		$res  = self::request( $settings, 'POST', self::pim( $settings ) . $path, array( 'products' => array_values( $products ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$batch = isset( $res['data']['batchRequestId'] ) ? (string) $res['data']['batchRequestId'] : '';
		return array( 'batch' => $batch );
	}

	/**
	 * Batch result for a create request.
	 *
	 * @param array  $settings Settings.
	 * @param string $batch    Batch id.
	 * @return array|WP_Error
	 */
	public static function batch_result( $settings, $batch ) {
		$path = self::pim_path( $settings, 'pool/' . self::vendor( $settings ) . '/batch-result/' . rawurlencode( $batch ) );
		$res  = self::request( $settings, 'GET', self::pim( $settings ) . $path );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * @param array $settings Settings.
	 * @param array $items    Barcode rows.
	 * @return true|WP_Error
	 */
	public static function push_stock( $settings, $items ) {
		$items = array_values( $items );
		if ( ! $items ) {
			return true;
		}
		$path = self::pim_path( $settings, 'catalog/' . self::vendor( $settings ) . '/inventory-upload' );
		$res  = self::request( $settings, 'POST', self::pim( $settings ) . $path, array( 'items' => $items ) );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $state    Shipment state.
	 * @return array|WP_Error
	 */
	public static function shipments( $settings, $state ) {
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'Europe/Istanbul' );
		$start = new DateTime( 'now', $tz );
		$start->modify( '-3 days' );
		$path = self::oms_path( $settings, self::vendor( $settings ) . '/list-v2' );
		$path = add_query_arg(
			array(
				'state'     => $state,
				'page'      => 1,
				'limit'     => 50,
				'startDate' => $start->format( 'Y/m/d H:i:s' ),
			),
			$path
		);
		$res = self::request( $settings, 'GET', self::oms( $settings ) . $path );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = $res['data'];
		if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
			return $data['items'];
		}
		return array();
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $shipment Shipment id.
	 * @param string $status   picking or invoiced.
	 * @param string $number   Invoice number for invoiced.
	 * @return true|WP_Error
	 */
	public static function update_status( $settings, $shipment, $status, $number = '' ) {
		$body = array( 'status' => $status );
		if ( 'invoiced' === $status && '' !== $number ) {
			$body['invoiceNumber'] = $number;
		}
		$path = self::oms_path( $settings, self::vendor( $settings ) . '/' . rawurlencode( $shipment ) . '/update-shipment-status' );
		$res  = self::request( $settings, 'POST', self::oms( $settings ) . $path, $body );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $shipment Shipment id.
	 * @param string $url      HTTPS invoice URL.
	 * @return true|WP_Error
	 */
	public static function send_invoice_link( $settings, $shipment, $url ) {
		$path = self::oms_path( $settings, self::vendor( $settings ) . '/' . rawurlencode( $shipment ) . '/invoice-link' );
		$res  = self::request( $settings, 'POST', self::oms( $settings ) . $path, array( 'invoiceLink' => $url ) );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function vendor( $settings ) {
		return rawurlencode( trim( (string) ( $settings['vendor_id'] ?? '' ) ) );
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function pim( $settings ) {
		return ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? 'https://ide-pimapi.idefiks.net' : 'https://merchantapi.idefix.com';
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function oms( $settings ) {
		return ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? 'https://ide-omsapi.idefiks.net' : 'https://merchantapi.idefix.com';
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $tail     Path after the product prefix.
	 * @return string
	 */
	protected static function pim_path( $settings, $tail ) {
		$prefix = ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? '/api/connector/' : '/pim/';
		return $prefix . $tail;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $tail     Path after the shipment prefix.
	 * @return string
	 */
	protected static function oms_path( $settings, $tail ) {
		$prefix = ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? '/api/shipment/connect/' : '/oms/';
		return $prefix . $tail;
	}

	/**
	 * @param array      $settings Settings.
	 * @param string     $method   Method.
	 * @param string     $url      URL.
	 * @param array|null $body     JSON body.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $url, $body = null ) {
		$key    = trim( (string) ( $settings['api_key'] ?? '' ) );
		$secret = trim( (string) ( $settings['api_secret'] ?? '' ) );
		$vendor = trim( (string) ( $settings['vendor_id'] ?? '' ) );
		if ( '' === $key || '' === $secret || '' === $vendor ) {
			return new WP_Error( 'hub_idefix', __( 'Satıcı numarası, API anahtarı ve API sırrı gerekli.', 'hub-entegrasyon' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'X-API-KEY'    => base64_encode( $key . ':' . $secret ),
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( $code < 200 || $code >= 300 ) {
			$msg = isset( $data['message'] ) ? (string) $data['message'] : '';
			if ( '' === $msg && 429 === $code ) {
				$msg = __( 'idefix istek sınırı doldu. Kısa süre sonra yeniden denenecek.', 'hub-entegrasyon' );
			}
			if ( '' === $msg ) {
				$msg = 'idefix HTTP ' . $code;
			}
			return new WP_Error( 'hub_idefix', $msg );
		}
		return array( 'code' => $code, 'data' => $data );
	}
}
