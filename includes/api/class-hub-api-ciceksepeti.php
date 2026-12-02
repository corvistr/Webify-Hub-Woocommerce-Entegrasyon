<?php
/**
 * Çiçeksepeti pazaryeri. Ürün kataloğu açılmaz.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Ciceksepeti
 */
class Hub_API_Ciceksepeti {

	/**
	 * Header check via one product page.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$res = self::request( $settings, 'GET', '/Products?Page=1&PageSize=1' );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Category tree. Product create uses a leaf id.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function categories( $settings ) {
		$res = self::request( $settings, 'GET', '/Categories' );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Category attributes.
	 *
	 * @param array  $settings    Settings.
	 * @param string $category_id Leaf id.
	 * @return array|WP_Error
	 */
	public static function category_attributes( $settings, $category_id ) {
		$res = self::request( $settings, 'GET', '/Categories/' . rawurlencode( (string) $category_id ) . '/attributes' );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Create products.
	 *
	 * @param array $settings Settings.
	 * @param array $products Product rows.
	 * @return array|WP_Error
	 */
	public static function create_products( $settings, $products ) {
		$res = self::request( $settings, 'POST', '/Products', array( 'products' => array_values( $products ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array( 'batch' => self::batch_id( $res['data'] ) );
	}

	/**
	 * Content update. Stock stays on the price-and-stock service.
	 *
	 * @param array $settings Settings.
	 * @param array $products Product rows.
	 * @return array|WP_Error
	 */
	public static function update_products( $settings, $products ) {
		$res = self::request( $settings, 'PUT', '/Products', array( 'products' => array_values( $products ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return array( 'batch' => self::batch_id( $res['data'] ) );
	}

	/**
	 * Batch status.
	 *
	 * @param array  $settings Settings.
	 * @param string $batch    Batch id.
	 * @return array|WP_Error
	 */
	public static function batch_status( $settings, $batch ) {
		$res = self::request( $settings, 'GET', '/Products/batch-status/' . rawurlencode( $batch ) );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * @param array $data Response.
	 * @return string
	 */
	protected static function batch_id( $data ) {
		foreach ( array( 'batchId', 'BatchId', 'batchRequestId' ) as $key ) {
			if ( ! empty( $data[ $key ] ) ) {
				return (string) $data[ $key ];
			}
		}
		return '';
	}

	/**
	 * Orders in a status for the last two days. Date window stays under 14 days.
	 *
	 * @param array $settings Settings.
	 * @param int   $status_id Status id.
	 * @return array|WP_Error
	 */
	public static function orders( $settings, $status_id ) {
		$res = self::request(
			$settings,
			'POST',
			'/Order/GetOrders',
			array(
				'startDate' => gmdate( 'Y-m-d\TH:i:s', time() - 2 * DAY_IN_SECONDS ),
				'endDate'   => gmdate( 'Y-m-d\TH:i:s' ),
				'pageSize'  => 50,
				'page'      => 0,
				'statusId'  => (int) $status_id,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = $res['data'];
		if ( isset( $data['supplierOrderListWithBranch'] ) && is_array( $data['supplierOrderListWithBranch'] ) ) {
			return $data['supplierOrderListWithBranch'];
		}
		return array();
	}

	/**
	 * Stock and price are separate calls. stockCode is the WooCommerce SKU.
	 *
	 * @param array $settings Settings.
	 * @param array $stock    Stock rows.
	 * @param array $prices   Price rows.
	 * @return true|WP_Error
	 */
	public static function push_inventory( $settings, $stock, $prices ) {
		foreach ( array( $stock, $prices ) as $items ) {
			$items = array_values( $items );
			if ( ! $items ) {
				continue;
			}
			foreach ( array_chunk( $items, 200 ) as $chunk ) {
				$res = self::request(
					$settings,
					'PUT',
					'/Products/price-and-stock',
					array( 'items' => $chunk )
				);
				if ( is_wp_error( $res ) ) {
					return $res;
				}
			}
		}
		return true;
	}

	/**
	 * Attach a public invoice URL to order items.
	 *
	 * @param array  $settings Settings.
	 * @param array  $item_ids Order item ids.
	 * @param string $url      Public invoice URL.
	 * @return true|WP_Error
	 */
	public static function send_invoice( $settings, $item_ids, $url ) {
		$items = array();
		foreach ( $item_ids as $id ) {
			$id = absint( $id );
			if ( $id ) {
				$items[] = array(
					'orderItemId' => $id,
					'documentUrl' => $url,
				);
			}
		}
		if ( ! $items ) {
			return new WP_Error( 'hub_cs_items', __( 'Fatura yazılacak sipariş kalemi yok.', 'hub-entegrasyon' ) );
		}
		$res = self::request(
			$settings,
			'POST',
			'/Branch/SendInvoiceMail',
			array( 'items' => $items )
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function host( $settings ) {
		if ( 'test' === ( $settings['environment'] ?? 'live' ) ) {
			return 'https://sandbox-apis.ciceksepeti.com';
		}
		return 'https://apis.ciceksepeti.com';
	}

	/**
	 * @param array       $settings Settings.
	 * @param string      $method   Method.
	 * @param string      $path     Path.
	 * @param array|null  $body     JSON body.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $path, $body = null ) {
		$key    = (string) ( $settings['api_key'] ?? '' );
		$seller = preg_replace( '/\s+/', '', (string) ( $settings['seller_id'] ?? '' ) );
		if ( '' === $key || '' === $seller ) {
			return new WP_Error( 'hub_cfg', __( 'Çiçeksepeti API anahtarı ve satıcı numarası gerekli.', 'hub-entegrasyon' ) );
		}
		$agent = $seller;
		$name  = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $settings['integrator'] ?? '' ) );
		if ( '' !== $name ) {
			$agent = $seller . '-' . $name;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'x-api-key'    => $key,
				'User-Agent'   => $agent,
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( self::host( $settings ) . '/api/v1' . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$raw  = (string) wp_remote_retrieve_body( $res );
		$data = json_decode( $raw, true );
		if ( $code < 200 || $code >= 300 ) {
			$message = '';
			if ( is_array( $data ) ) {
				$message = isset( $data['message'] ) ? (string) $data['message'] : ( isset( $data['Message'] ) ? (string) $data['Message'] : '' );
			}
			if ( '' === $message ) {
				$message = sprintf( __( 'Çiçeksepeti yanıtı %d.', 'hub-entegrasyon' ), $code );
			}
			return new WP_Error( 'hub_cs', $message );
		}
		return array( 'data' => is_array( $data ) ? $data : array() );
	}
}
