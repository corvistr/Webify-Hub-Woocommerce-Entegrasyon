<?php
/**
 * Hepsiburada pazaryeri. Katalog oluşturma, Hepsilojistik ve e-Faturam çağrılmaz.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Hepsiburada
 */
class Hub_API_Hepsiburada {

	/**
	 * Header check via one listing page.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$path = self::merchant_path( $settings, '/listings/merchantid/%s' ) . '?offset=0&limit=1';
		$res  = self::request( $settings, self::listing_host( $settings ), 'GET', $path );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * One page of active leaf categories.
	 *
	 * @param array $settings Settings.
	 * @param int   $page     Page, starting at 0.
	 * @return array|WP_Error
	 */
	public static function category_page( $settings, $page ) {
		$host = ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? 'https://mpop-sit.hepsiburada.com' : 'https://mpop.hepsiburada.com';
		$path = '/product/api/categories/get-all-categories?leaf=true&status=ACTIVE&available=true&version=1&page=' . max( 0, (int) $page ) . '&size=500';
		$res  = self::request( $settings, $host, 'GET', $path );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Category attributes on the catalog host.
	 *
	 * @param array  $settings    Settings.
	 * @param string $category_id Leaf id.
	 * @return array|WP_Error
	 */
	public static function category_attributes( $settings, $category_id ) {
		$path = '/product/api/categories/' . rawurlencode( (string) $category_id ) . '/attributes';
		$res  = self::request( $settings, self::catalog_host( $settings ), 'GET', $path );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * Import products. The response is a tracking id, not a live listing.
	 *
	 * @param array $settings Settings.
	 * @param array $items    Import rows.
	 * @return array|WP_Error
	 */
	public static function import_products( $settings, $items ) {
		$res = self::request( $settings, self::catalog_host( $settings ), 'POST', '/product/api/products/import', array_values( $items ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data     = $res['data'];
		$tracking = '';
		if ( isset( $data['trackingId'] ) ) {
			$tracking = (string) $data['trackingId'];
		} elseif ( isset( $data['data']['trackingId'] ) ) {
			$tracking = (string) $data['data']['trackingId'];
		}
		return array( 'batch' => $tracking );
	}

	/**
	 * Import and approval status.
	 *
	 * @param array  $settings Settings.
	 * @param string $tracking Tracking id.
	 * @return array|WP_Error
	 */
	public static function import_status( $settings, $tracking ) {
		$path = '/product/api/products/status/' . rawurlencode( $tracking ) . '?version=1&page=0&size=100';
		$res  = self::request( $settings, self::catalog_host( $settings ), 'GET', $path );
		return is_wp_error( $res ) ? $res : $res['data'];
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function catalog_host( $settings ) {
		return ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? 'https://mpop-sit.hepsiburada.com' : 'https://mpop.hepsiburada.com';
	}

	/**
	 * Paid, not yet packaged order lines.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function open_orders( $settings ) {
		return self::list_rows( $settings, self::order_host( $settings ), self::merchant_path( $settings, '/orders/merchantid/%s' ) . '?offset=0&limit=50' );
	}

	/**
	 * Cancelled order lines.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function cancelled_orders( $settings ) {
		return self::list_rows( $settings, self::order_host( $settings ), self::merchant_path( $settings, '/orders/merchantid/%s/cancelled' ) . '?offset=0&limit=50' );
	}

	/**
	 * Delivered packages.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function delivered_packages( $settings ) {
		return self::list_rows( $settings, self::order_host( $settings ), self::merchant_path( $settings, '/packages/merchantid/%s/delivered' ) . '?offset=0&limit=50' );
	}

	/**
	 * Push stock and sale price. merchantSku is the WooCommerce SKU.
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
		foreach ( array_chunk( $items, 1000 ) as $chunk ) {
			$res = self::request(
				$settings,
				self::listing_host( $settings ),
				'POST',
				self::merchant_path( $settings, '/listings/merchantid/%s/inventory-uploads' ),
				$chunk
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
		}
		return true;
	}

	/**
	 * Pack open lines so the order leaves the open list.
	 *
	 * @param array $settings Settings.
	 * @param array $lines    id and quantity.
	 * @return array|WP_Error
	 */
	public static function create_package( $settings, $lines ) {
		if ( ! $lines ) {
			return new WP_Error( 'hub_hb_lines', __( 'Paketlenecek satır yok.', 'hub-entegrasyon' ) );
		}
		$res = self::request(
			$settings,
			self::order_host( $settings ),
			'POST',
			self::merchant_path( $settings, '/packages/merchantid/%s' ),
			array(
				'parcelQuantity'   => 1,
				'deci'             => 1,
				'lineItemRequests' => $lines,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = $res['data'];
		$package = '';
		if ( isset( $data['packageNumber'] ) ) {
			$package = (string) $data['packageNumber'];
		} elseif ( isset( $data['barcode'] ) ) {
			$package = (string) $data['barcode'];
		}
		return array(
			'package' => $package,
			'cargo'   => isset( $data['barcode'] ) ? (string) $data['barcode'] : '',
		);
	}

	/**
	 * Send a public invoice URL for a package.
	 *
	 * @param array  $settings Settings.
	 * @param string $package  Package number.
	 * @param string $link     Public URL.
	 * @return true|WP_Error
	 */
	public static function send_invoice_link( $settings, $package, $link ) {
		$path = self::merchant_path( $settings, '/packages/merchantid/%s/packagenumber/' . rawurlencode( $package ) . '/invoice' );
		$res  = self::request(
			$settings,
			self::order_host( $settings ),
			'POST',
			$path,
			array( 'invoiceLink' => $link )
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $host     Host.
	 * @param string $path     Path.
	 * @return array|WP_Error
	 */
	protected static function list_rows( $settings, $host, $path ) {
		$res = self::request( $settings, $host, 'GET', $path );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = $res['data'];
		if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
			return $data['items'];
		}
		if ( isset( $data[0] ) ) {
			return $data;
		}
		return array();
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function listing_host( $settings ) {
		return ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? 'https://listing-external-sit.hepsiburada.com' : 'https://listing-external.hepsiburada.com';
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function order_host( $settings ) {
		return ( isset( $settings['environment'] ) && 'test' === $settings['environment'] ) ? 'https://oms-external-sit.hepsiburada.com' : 'https://oms-external.hepsiburada.com';
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $template Path with %s merchant id.
	 * @return string
	 */
	protected static function merchant_path( $settings, $template ) {
		$merchant = isset( $settings['merchant_id'] ) ? trim( (string) $settings['merchant_id'] ) : '';
		return sprintf( $template, rawurlencode( $merchant ) );
	}

	/**
	 * @param array      $settings Settings.
	 * @param string     $host     Host.
	 * @param string     $method   HTTP method.
	 * @param string     $path     Path.
	 * @param array|null $body     JSON body.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $host, $method, $path, $body = null ) {
		$merchant = isset( $settings['merchant_id'] ) ? trim( (string) $settings['merchant_id'] ) : '';
		$user     = isset( $settings['username'] ) ? trim( (string) $settings['username'] ) : '';
		$pass     = isset( $settings['password'] ) ? (string) $settings['password'] : '';
		if ( '' === $merchant || '' === $user || '' === $pass ) {
			return new WP_Error( 'hub_hb_config', __( 'Hepsiburada satıcı bilgileri eksik.', 'hub-entegrasyon' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'Authorization' => 'Basic ' . base64_encode( $user . ':' . $pass ),
				'User-Agent'    => $user,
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
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( $code >= 400 ) {
			if ( 409 === $code && false !== strpos( $path, '/invoice' ) ) {
				return array( 'code' => 409, 'data' => $data );
			}
			$msg = '';
			foreach ( array( 'message', 'error', 'exception' ) as $key ) {
				if ( ! empty( $data[ $key ] ) && ! is_array( $data[ $key ] ) ) {
					$msg = (string) $data[ $key ];
					break;
				}
			}
			if ( '' === $msg && isset( $data['errors'][0]['message'] ) ) {
				$msg = (string) $data['errors'][0]['message'];
			}
			return new WP_Error( 'hub_hb_http', $msg ? $msg : 'Hepsiburada HTTP ' . $code );
		}
		return array( 'code' => $code, 'data' => $data );
	}
}
