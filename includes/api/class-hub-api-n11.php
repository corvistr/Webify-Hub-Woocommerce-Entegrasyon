<?php
/**
 * n11 REST: price and stock, packages, picking, invoice link.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_API_N11 {

	/**
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$result = self::request( $settings, 'GET', 'https://api.n11.com/rest/delivery/v1/shipmentPackages?status=Created&page=0&size=1' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 || ! isset( $result['body']['content'] ) ) {
			return new WP_Error( 'hub_n11', self::message( $result ) );
		}
		return true;
	}

	/**
	 * Full category tree. A null subCategories list is a leaf.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function category_tree( $settings ) {
		$result = self::request( $settings, 'GET', 'https://api.n11.com/cdn/categories' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_n11', self::message( $result ) );
		}
		return $result['body'];
	}

	/**
	 * Leaf category attributes.
	 *
	 * @param array  $settings    Settings.
	 * @param string $category_id Leaf id.
	 * @return array|WP_Error
	 */
	public static function category_attributes( $settings, $category_id ) {
		$result = self::request( $settings, 'GET', 'https://api.n11.com/cdn/category/' . rawurlencode( (string) $category_id ) . '/attribute' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_n11', self::message( $result ) );
		}
		return $result['body'];
	}

	/**
	 * Full product create task.
	 *
	 * @param array $settings Settings.
	 * @param array $skus     SKU rows.
	 * @return array|WP_Error
	 */
	public static function create_products( $settings, $skus ) {
		return self::task( $settings, 'https://api.n11.com/ms/product/tasks/product-create', $skus );
	}

	/**
	 * Product content update task. Stock and price stay on the price-stock task.
	 *
	 * @param array $settings Settings.
	 * @param array $skus     SKU rows.
	 * @return array|WP_Error
	 */
	public static function update_products( $settings, $skus ) {
		return self::task( $settings, 'https://api.n11.com/ms/product/tasks/product-update', $skus );
	}

	/**
	 * Task detail page.
	 *
	 * @param array  $settings Settings.
	 * @param string $task_id  Task id.
	 * @return array|WP_Error
	 */
	public static function task_detail( $settings, $task_id ) {
		$result = self::request(
			$settings,
			'POST',
			'https://api.n11.com/ms/product/task-details/page-query',
			wp_json_encode(
				array(
					'taskId' => (int) $task_id,
					'page'   => 0,
					'size'   => 1000,
				)
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_n11', self::message( $result ) );
		}
		return $result['body'];
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $url      Task URL.
	 * @param array  $skus     SKU rows.
	 * @return array|WP_Error
	 */
	protected static function task( $settings, $url, $skus ) {
		$result = self::request(
			$settings,
			'POST',
			$url,
			wp_json_encode(
				array(
					'payload' => array(
						'integrator' => self::integrator( $settings ),
						'skus'       => array_values( $skus ),
					),
				)
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_n11', self::message( $result ) );
		}
		$body = $result['body'];
		if ( isset( $body['status'] ) && 'REJECT' === (string) $body['status'] ) {
			$reason = isset( $body['reasons'][0] ) ? (string) $body['reasons'][0] : __( 'n11 görevi reddedildi.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_n11', $reason );
		}
		return array( 'batch' => isset( $body['id'] ) ? (string) $body['id'] : '' );
	}

	/**
	 * @param array $settings Settings.
	 * @param array $skus     stockCode, listPrice, salePrice, quantity.
	 * @return true|WP_Error
	 */
	public static function push_stock( $settings, $skus ) {
		$rows = array();
		foreach ( $skus as $sku ) {
			$rows[] = '{"stockCode":' . wp_json_encode( (string) $sku['stockCode'] )
				. ',"listPrice":' . $sku['listPrice']
				. ',"salePrice":' . $sku['salePrice']
				. ',"quantity":' . (int) $sku['quantity']
				. ',"currencyType":"TL"}';
		}
		$json = '{"payload":{"integrator":' . wp_json_encode( self::integrator( $settings ) ) . ',"skus":[' . implode( ',', $rows ) . ']}}';
		$result = self::request( $settings, 'POST', 'https://api.n11.com/ms/product/tasks/price-stock-update', $json );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 || ( isset( $result['body']['status'] ) && 'REJECT' === $result['body']['status'] ) ) {
			return new WP_Error( 'hub_n11', self::message( $result ) );
		}
		return true;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $status   Package status.
	 * @return array|WP_Error
	 */
	public static function packages( $settings, $status ) {
		$start = (int) ( ( time() - 3 * DAY_IN_SECONDS ) * 1000 );
		$url   = 'https://api.n11.com/rest/delivery/v1/shipmentPackages?status=' . rawurlencode( $status ) . '&page=0&size=50&startDate=' . $start;
		$result = self::request( $settings, 'GET', $url );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_n11', self::message( $result ) );
		}
		return isset( $result['body']['content'] ) && is_array( $result['body']['content'] ) ? $result['body']['content'] : array();
	}

	/**
	 * @param array $settings Settings.
	 * @param array $line_ids Order line ids.
	 * @return true|WP_Error
	 */
	public static function mark_picking( $settings, $line_ids ) {
		$lines = array();
		foreach ( $line_ids as $id ) {
			$lines[] = array( 'lineId' => (int) $id );
		}
		if ( ! $lines ) {
			return true;
		}
		$result = self::request(
			$settings,
			'PUT',
			'https://api.n11.com/rest/order/v1/update',
			wp_json_encode(
				array(
					'lines'  => $lines,
					'status' => 'Picking',
				)
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_n11', self::message( $result ) );
		}
		return true;
	}

	/**
	 * Domestic invoice link. The URL must be https and end with pdf, png or jpeg.
	 *
	 * @param array  $settings Settings.
	 * @param string $order_no Order number.
	 * @param string $url      Invoice URL.
	 * @return true|WP_Error
	 */
	public static function send_invoice_link( $settings, $order_no, $url ) {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:sch="http://www.n11.com/ws/schemas">'
			. '<soapenv:Header/><soapenv:Body><sch:SaveLinkSellerInvoiceRequest><auth>'
			. '<appKey>' . self::xml( $settings['app_key'] ) . '</appKey>'
			. '<appSecret>' . self::xml( $settings['app_secret'] ) . '</appSecret>'
			. '</auth><url>' . self::xml( $url ) . '</url>'
			. '<orderNumber>' . self::xml( $order_no ) . '</orderNumber>'
			. '</sch:SaveLinkSellerInvoiceRequest></soapenv:Body></soapenv:Envelope>';
		$response = wp_remote_post(
			'https://api.n11.com/ws/SellerInvoiceService',
			array(
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'text/xml; charset=utf-8' ),
				'body'    => $xml,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = wp_remote_retrieve_body( $response );
		if ( false === stripos( $body, '<status>success</status>' ) ) {
			return new WP_Error( 'hub_n11', __( 'Fatura bağlantısı n11 tarafından kabul edilmedi.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function integrator( $settings ) {
		$name = isset( $settings['integrator'] ) ? trim( (string) $settings['integrator'] ) : '';
		return '' !== $name ? $name : 'HubEntegrasyon';
	}

	/**
	 * @param array       $settings Settings.
	 * @param string      $method   Method.
	 * @param string      $url      URL.
	 * @param string|null $body     Raw JSON.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $method, $url, $body = null ) {
		if ( '' === $settings['app_key'] || '' === $settings['app_secret'] ) {
			return new WP_Error( 'hub_n11', __( 'appKey ve appSecret gerekli.', 'hub-entegrasyon' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
				'appkey'       => $settings['app_key'],
				'appsecret'    => $settings['app_secret'],
			),
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$parsed = json_decode( wp_remote_retrieve_body( $response ), true );
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => is_array( $parsed ) ? $parsed : array(),
		);
	}

	/**
	 * @param array $result Result.
	 * @return string
	 */
	protected static function message( $result ) {
		if ( isset( $result['body']['reasons'][0] ) ) {
			return (string) $result['body']['reasons'][0];
		}
		if ( isset( $result['body']['message'] ) ) {
			return (string) $result['body']['message'];
		}
		return __( 'n11 isteği kabul edilmedi.', 'hub-entegrasyon' );
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	protected static function xml( $value ) {
		return htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
