<?php
/**
 * Trendyol Türkiye pazaryeri. Mikro ihracat ve yurt dışı aracılığı çağrılmaz.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Trendyol
 */
class Hub_API_Trendyol {

	/**
	 * Header check via one approved product page.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$res = self::request( $settings, 'GET', self::seller_path( $settings, '/integration/product/sellers/%s/products/approved' ) . '?page=0&size=1' );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Category tree. Product create uses a leaf id.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function categories( $settings ) {
		$res = self::request( $settings, 'GET', '/integration/product/product-categories' );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Leaf category attributes.
	 *
	 * @param array  $settings    Settings.
	 * @param string $category_id Leaf id.
	 * @return array|WP_Error
	 */
	public static function category_attributes( $settings, $category_id ) {
		$path = '/integration/product/categories/' . rawurlencode( (string) $category_id ) . '/attributes';
		$res  = self::request( $settings, 'GET', $path );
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
		$res = self::request( $settings, 'GET', '/integration/product/brands/by-name?name=' . rawurlencode( $name ) );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Create products. Response carries batchRequestId.
	 *
	 * @param array $settings Settings.
	 * @param array $items    Product rows.
	 * @return array|WP_Error
	 */
	public static function create_products( $settings, $items ) {
		$path = self::seller_path( $settings, '/integration/product/sellers/%s/v2/products' );
		$res  = self::request( $settings, 'POST', $path, array( 'items' => array_values( $items ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$batch = isset( $res['data']['batchRequestId'] ) ? (string) $res['data']['batchRequestId'] : '';
		return array( 'batch' => $batch );
	}

	/**
	 * Content update. Price and stock stay on the inventory service.
	 *
	 * @param array $settings Settings.
	 * @param array $items    Content rows.
	 * @return array|WP_Error
	 */
	public static function update_content( $settings, $items ) {
		$path = self::seller_path( $settings, '/integration/product/sellers/%s/products/content-bulk-update' );
		$res  = self::request( $settings, 'POST', $path, array( 'items' => array_values( $items ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$batch = isset( $res['data']['batchRequestId'] ) ? (string) $res['data']['batchRequestId'] : '';
		return array( 'batch' => $batch );
	}

	/**
	 * Batch result.
	 *
	 * @param array  $settings Settings.
	 * @param string $batch    Batch id.
	 * @return array|WP_Error
	 */
	public static function batch_result( $settings, $batch ) {
		$path = self::seller_path( $settings, '/integration/product/sellers/%s/products/batch-requests/' . rawurlencode( $batch ) );
		$res  = self::request( $settings, 'GET', $path );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Recent Turkey packages for one status.
	 *
	 * @param array  $settings Settings.
	 * @param string $status   Package status.
	 * @return array|WP_Error
	 */
	public static function packages( $settings, $status ) {
		$path = self::seller_path( $settings, '/integration/order/sellers/%s/v2/orders' );
		$path = add_query_arg(
			array(
				'status'            => $status,
				'size'              => 50,
				'orderByField'      => 'PackageLastModifiedDate',
				'orderByDirection'  => 'DESC',
			),
			$path
		);
		$res = self::request( $settings, 'GET', $path );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$content = isset( $res['data']['content'] ) && is_array( $res['data']['content'] ) ? $res['data']['content'] : array();
		$out     = array();
		foreach ( $content as $row ) {
			if ( self::is_turkey( $row ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Push changed stock and prices. Max 1000 barcodes.
	 *
	 * @param array $settings Settings.
	 * @param array $items    Rows.
	 * @return true|WP_Error
	 */
	public static function push_inventory( $settings, $items ) {
		$items = array_values( $items );
		if ( ! $items ) {
			return true;
		}
		$chunks = array_chunk( $items, 1000 );
		foreach ( $chunks as $chunk ) {
			$res = self::request(
				$settings,
				'POST',
				self::seller_path( $settings, '/integration/inventory/sellers/%s/products/price-and-inventory' ),
				array( 'items' => $chunk )
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		return true;
	}

	/**
	 * Mark the package as being prepared.
	 *
	 * @param array $settings Settings.
	 * @param int   $package  Package id.
	 * @param array $lines    lineId and quantity.
	 * @return true|WP_Error
	 */
	public static function mark_picking( $settings, $package, $lines ) {
		if ( ! $lines ) {
			return true;
		}
		$res = self::request(
			$settings,
			'PUT',
			self::seller_path( $settings, '/integration/order/sellers/%s/shipment-packages/' . rawurlencode( (string) $package ) ),
			array(
				'lines'  => $lines,
				'params' => new stdClass(),
				'status' => 'Picking',
			)
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Send a public invoice URL for a domestic package.
	 *
	 * @param array  $settings Settings.
	 * @param int    $package  Package id.
	 * @param string $link     Public URL.
	 * @param string $number   Optional invoice number.
	 * @return true|WP_Error
	 */
	public static function send_invoice_link( $settings, $package, $link, $number = '' ) {
		$body = array(
			'invoiceLink'       => $link,
			'shipmentPackageId' => (int) $package,
		);
		if ( self::valid_invoice_number( $number ) ) {
			$body['invoiceNumber']   = $number;
			$body['invoiceDateTime'] = time();
		}
		$res = self::request(
			$settings,
			'POST',
			self::seller_path( $settings, '/integration/sellers/%s/seller-invoice-links' ),
			$body
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return true;
	}

	/**
	 * @param array $row Package.
	 * @return bool
	 */
	public static function is_turkey( $row ) {
		if ( ! empty( $row['micro'] ) || ! empty( $row['is4P'] ) || ! empty( $row['3pByTrendyol'] ) ) {
			return false;
		}
		$code = isset( $row['orderCountryCode'] ) ? strtoupper( (string) $row['orderCountryCode'] ) : 'TR';
		return '' === $code || 'TR' === $code;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $template Path with %s seller id.
	 * @return string
	 */
	protected static function seller_path( $settings, $template ) {
		$seller = isset( $settings['seller_id'] ) ? trim( (string) $settings['seller_id'] ) : '';
		return sprintf( $template, rawurlencode( $seller ) );
	}

	/**
	 * @param array       $settings Settings.
	 * @param string      $method   HTTP method.
	 * @param string      $path     Path and query.
	 * @param array|null  $body     JSON body.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $path, $body = null ) {
		$seller = isset( $settings['seller_id'] ) ? trim( (string) $settings['seller_id'] ) : '';
		$key    = isset( $settings['api_key'] ) ? trim( (string) $settings['api_key'] ) : '';
		$secret = isset( $settings['api_secret'] ) ? trim( (string) $settings['api_secret'] ) : '';
		if ( '' === $seller || '' === $key || '' === $secret ) {
			return new WP_Error( 'hub_ty_config', __( 'Trendyol satıcı bilgileri eksik.', 'hub-entegrasyon' ) );
		}
		$name = isset( $settings['integrator'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $settings['integrator'] ) : '';
		if ( '' === $name ) {
			$name = 'SelfIntegration';
		}
		$name = substr( $name, 0, 30 );
		$host = ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? 'https://stageapigw.trendyol.com' : 'https://apigw.trendyol.com';
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $key . ':' . $secret ),
				'User-Agent'    => $seller . ' - ' . $name,
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$response = wp_remote_request( $host . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( $code >= 400 ) {
			$msg = '';
			foreach ( array( 'message', 'exception', 'error' ) as $key_name ) {
				if ( ! empty( $data[ $key_name ] ) && ! is_array( $data[ $key_name ] ) ) {
					$msg = (string) $data[ $key_name ];
					break;
				}
			}
			if ( '' === $msg && isset( $data['errors'][0]['message'] ) ) {
				$msg = (string) $data['errors'][0]['message'];
			}
			if ( 409 === $code && false !== strpos( $path, 'seller-invoice-links' ) ) {
				return array( 'code' => 409, 'data' => $data );
			}
			if ( false !== strpos( $msg, '15 dakika' ) ) {
				return array( 'code' => $code, 'data' => $data, 'skipped' => true );
			}
			return new WP_Error( 'hub_ty_http', $msg ? $msg : 'Trendyol HTTP ' . $code );
		}
		return array( 'code' => $code, 'data' => $data );
	}

	/**
	 * @param string $number Invoice number.
	 * @return bool
	 */
	protected static function valid_invoice_number( $number ) {
		$number = strtoupper( trim( (string) $number ) );
		return (bool) preg_match( '/^[0-9A-Z]{3}20[0-9]{2}[0-9]{9}$/', $number );
	}
}
