<?php
/**
 * Amazon Selling Partner API for the Turkey store.
 *
 * Login with Amazon token, EU endpoint. No AWS signature.
 *
 * @package Hub_Entegrasyon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Hub_API_Amazon {

	const MARKET = 'A33AVAJ2PDY3EV';

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function host( $settings ) {
		$live = 'https://sellingpartnerapi-eu.amazon.com';
		return 'live' === $settings['environment'] ? $live : 'https://sandbox.sellingpartnerapi-eu.amazon.com';
	}

	/**
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$result = self::call( $settings, 'GET', '/sellers/v1/marketplaceParticipations' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_amazon', self::message( $result ) );
		}
		return true;
	}

	/**
	 * @param array $settings Settings.
	 * @param string $after   ISO time.
	 * @param string $token   Next token.
	 * @return array|WP_Error
	 */
	public static function orders( $settings, $after, $token ) {
		$query = array(
			'marketplaceIds' => self::MARKET,
			'includedData'   => 'BUYER,RECIPIENT,TAX',
			'maxResults'     => 20,
		);
		if ( '' !== $token ) {
			$query['nextToken'] = $token;
		} else {
			$query['createdAfter'] = $after;
		}
		$result = self::call( $settings, 'GET', '/orders/2026-01-01/orders?' . http_build_query( $query ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_amazon', self::message( $result ) );
		}
		$body = $result['body'];
		$rows = array();
		if ( isset( $body['orders'] ) && is_array( $body['orders'] ) ) {
			$rows = $body['orders'];
		} elseif ( isset( $body['payload']['Orders'] ) && is_array( $body['payload']['Orders'] ) ) {
			$rows = $body['payload']['Orders'];
		}
		$next = '';
		if ( isset( $body['pagination']['nextToken'] ) ) {
			$next = (string) $body['pagination']['nextToken'];
		} elseif ( isset( $body['payload']['NextToken'] ) ) {
			$next = (string) $body['payload']['NextToken'];
		}
		return array(
			'orders' => $rows,
			'next'   => $next,
		);
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $order_id Amazon order id.
	 * @return array|WP_Error
	 */
	public static function order( $settings, $order_id ) {
		$path   = '/orders/2026-01-01/orders/' . rawurlencode( $order_id ) . '?includedData=' . rawurlencode( 'BUYER,RECIPIENT,TAX' );
		$result = self::call( $settings, 'GET', $path );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_amazon', self::message( $result ) );
		}
		if ( isset( $result['body']['order'] ) && is_array( $result['body']['order'] ) ) {
			return $result['body']['order'];
		}
		if ( isset( $result['body']['payload'] ) && is_array( $result['body']['payload'] ) ) {
			return $result['body']['payload'];
		}
		return $result['body'];
	}

	/**
	 * Turkey buyer tax still lives on the older order endpoint.
	 *
	 * @param array  $settings Settings.
	 * @param string $order_id Amazon order id.
	 * @return array
	 */
	public static function buyer_tax( $settings, $order_id ) {
		$path   = '/orders/v0/orders/' . rawurlencode( $order_id ) . '/buyerInfo';
		$result = self::call( $settings, 'GET', $path );
		if ( ! is_wp_error( $result ) && 403 === (int) $result['code'] ) {
			$rdt = self::rdt( $settings, $path );
			if ( ! is_wp_error( $rdt ) ) {
				$result = self::call( $settings, 'GET', $path, null, $rdt );
			}
		}
		if ( is_wp_error( $result ) || $result['code'] < 200 || $result['code'] >= 300 ) {
			return array();
		}
		$info = isset( $result['body']['payload'] ) && is_array( $result['body']['payload'] ) ? $result['body']['payload'] : $result['body'];
		$tax  = '';
		$pool = array();
		if ( isset( $info['BuyerTaxInfo']['TaxClassifications'] ) && is_array( $info['BuyerTaxInfo']['TaxClassifications'] ) ) {
			$pool = $info['BuyerTaxInfo']['TaxClassifications'];
		}
		if ( isset( $info['BuyerTaxInformation'] ) && is_string( $info['BuyerTaxInformation'] ) ) {
			$tax = preg_replace( '/\D/', '', $info['BuyerTaxInformation'] );
		}
		foreach ( $pool as $row ) {
			if ( is_array( $row ) && ! empty( $row['Value'] ) ) {
				$tax = preg_replace( '/\D/', '', (string) $row['Value'] );
				break;
			}
		}
		return array(
			'tax'     => strlen( $tax ) >= 10 ? $tax : '',
			'company' => isset( $info['BuyerTaxInfo']['CompanyLegalName'] ) ? (string) $info['BuyerTaxInfo']['CompanyLegalName'] : '',
			'email'   => isset( $info['BuyerEmail'] ) ? (string) $info['BuyerEmail'] : '',
		);
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $sku      Seller SKU.
	 * @param int    $qty      Quantity.
	 * @param float  $price    Price with tax.
	 * @return true|WP_Error
	 */
	public static function push_offer( $settings, $sku, $qty, $price ) {
		$path = '/listings/2021-08-01/items/' . rawurlencode( $settings['seller_id'] ) . '/' . rawurlencode( $sku ) . '?marketplaceIds=' . self::MARKET;
		$got  = self::call( $settings, 'GET', $path . '&includedData=summaries' );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		if ( 404 === (int) $got['code'] ) {
			return new WP_Error( 'hub_amazon', sprintf( __( 'Stok kodu Amazon’da yok: %s', 'hub-entegrasyon' ), $sku ) );
		}
		if ( $got['code'] < 200 || $got['code'] >= 300 ) {
			return new WP_Error( 'hub_amazon', self::message( $got ) );
		}
		$type = '';
		if ( isset( $got['body']['summaries'][0]['productType'] ) ) {
			$type = (string) $got['body']['summaries'][0]['productType'];
		}
		if ( '' === $type ) {
			return new WP_Error( 'hub_amazon', sprintf( __( 'Ürün tipi okunamadı: %s', 'hub-entegrasyon' ), $sku ) );
		}
		$body   = array(
			'productType' => $type,
			'patches'     => array(
				array(
					'op'    => 'replace',
					'path'  => '/attributes/fulfillment_availability',
					'value' => array(
						array(
							'fulfillment_channel_code' => 'DEFAULT',
							'quantity'                 => max( 0, (int) $qty ),
							'marketplace_id'           => self::MARKET,
						),
					),
				),
				array(
					'op'    => 'replace',
					'path'  => '/attributes/purchasable_offer',
					'value' => array(
						array(
							'marketplace_id' => self::MARKET,
							'currency'       => 'TRY',
							'our_price'      => array(
								array(
									'schedule' => array(
										array( 'value_with_tax' => round( (float) $price, 2 ) ),
									),
								),
							),
						),
					),
				),
			),
		);
		$sent = self::call( $settings, 'PATCH', $path, $body );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		if ( $sent['code'] < 200 || $sent['code'] >= 300 ) {
			return new WP_Error( 'hub_amazon', self::message( $sent ) );
		}
		return true;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $order_id Amazon order id.
	 * @param array  $items    Item id and quantity.
	 * @param string $carrier  Carrier name.
	 * @param string $tracking Tracking number.
	 * @return true|WP_Error
	 */
	public static function confirm_shipment( $settings, $order_id, $items, $carrier, $tracking ) {
		$lines = array();
		foreach ( $items as $item ) {
			if ( empty( $item['id'] ) ) {
				continue;
			}
			$lines[] = array(
				'orderItemId' => (string) $item['id'],
				'quantity'    => max( 1, (int) $item['qty'] ),
			);
		}
		if ( ! $lines ) {
			return new WP_Error( 'hub_amazon', __( 'Kargo için sipariş kalemi yok.', 'hub-entegrasyon' ) );
		}
		$body   = array(
			'marketplaceId' => self::MARKET,
			'packageDetail' => array(
				'packageReferenceId' => '1',
				'carrierCode'        => 'Other',
				'carrierName'        => $carrier ? $carrier : 'Kargo',
				'shippingMethod'     => 'Standard',
				'trackingNumber'     => $tracking,
				'shipDate'           => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'orderItems'         => $lines,
			),
		);
		$path   = '/orders/v0/orders/' . rawurlencode( $order_id ) . '/shipmentConfirmation';
		$result = self::call( $settings, 'POST', $path, $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['code'] < 200 || $result['code'] >= 300 ) {
			return new WP_Error( 'hub_amazon', self::message( $result ) );
		}
		return true;
	}

	/**
	 * Upload the invoice PDF. Amazon does not take a public link.
	 *
	 * @param array  $settings Settings.
	 * @param string $order_id Amazon order id.
	 * @param string $number   Invoice number.
	 * @param string $total    Total.
	 * @param string $vat      VAT total.
	 * @param string $pdf      PDF bytes.
	 * @return true|WP_Error
	 */
	public static function upload_invoice( $settings, $order_id, $number, $total, $vat, $pdf ) {
		$doc = self::call(
			$settings,
			'POST',
			'/feeds/2021-06-30/documents',
			array( 'contentType' => 'application/pdf' )
		);
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		if ( $doc['code'] < 200 || $doc['code'] >= 300 || empty( $doc['body']['url'] ) || empty( $doc['body']['feedDocumentId'] ) ) {
			return new WP_Error( 'hub_amazon', self::message( $doc ) );
		}
		if ( ! empty( $doc['body']['encryptionDetails'] ) ) {
			return new WP_Error( 'hub_amazon', __( 'Amazon şifreli yükleme istedi, PDF gönderilmedi.', 'hub-entegrasyon' ) );
		}
		$put = wp_remote_request(
			$doc['body']['url'],
			array(
				'method'  => 'PUT',
				'timeout' => 30,
				'headers' => array( 'Content-Type' => 'application/pdf' ),
				'body'    => $pdf,
			)
		);
		if ( is_wp_error( $put ) ) {
			return $put;
		}
		$code = (int) wp_remote_retrieve_response_code( $put );
		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error( 'hub_amazon', __( 'Fatura dosyası Amazon’a yazılamadı.', 'hub-entegrasyon' ) );
		}
		$feed = self::call(
			$settings,
			'POST',
			'/feeds/2021-06-30/feeds',
			array(
				'feedType'            => 'UPLOAD_VAT_INVOICE',
				'marketplaceIds'      => array( self::MARKET ),
				'inputFeedDocumentId' => (string) $doc['body']['feedDocumentId'],
				'feedOptions'         => array(
					'metadata:OrderId'        => $order_id,
					'metadata:InvoiceNumber'  => $number,
					'metadata:DocumentType'   => 'Invoice',
					'metadata:TotalAmount'    => $total,
					'metadata:TotalVATAmount' => $vat,
				),
			)
		);
		if ( is_wp_error( $feed ) ) {
			return $feed;
		}
		if ( $feed['code'] < 200 || $feed['code'] >= 300 ) {
			return new WP_Error( 'hub_amazon', self::message( $feed ) );
		}
		return true;
	}

	/**
	 * @param array       $settings Settings.
	 * @param string      $method   Method.
	 * @param string      $path     Path and query.
	 * @param array|null  $body     JSON body.
	 * @param string      $token    Access token override.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $method, $path, $body = null, $token = '' ) {
		if ( '' === $token ) {
			$token = self::token( $settings );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
		}
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Accept'             => 'application/json',
				'x-amz-access-token' => $token,
				'x-amz-date'         => gmdate( 'Ymd\THis\Z' ),
				'user-agent'         => 'HubEntegrasyon/' . HUB_VERSION . ' (Language=PHP)',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$response = wp_remote_request( self::host( $settings ) . $path, $args );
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
	 * @param array  $settings Settings.
	 * @param string $path     Restricted path.
	 * @return string|WP_Error
	 */
	protected static function rdt( $settings, $path ) {
		$result = self::call(
			$settings,
			'POST',
			'/tokens/2021-03-01/restrictedDataToken',
			array(
				'restrictedResources' => array(
					array(
						'method' => 'GET',
						'path'   => strtok( $path, '?' ),
					),
				),
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['body']['restrictedDataToken'] ) ) {
			return new WP_Error( 'hub_amazon', self::message( $result ) );
		}
		return (string) $result['body']['restrictedDataToken'];
	}

	/**
	 * @param array $settings Settings.
	 * @return string|WP_Error
	 */
	protected static function token( $settings ) {
		if ( '' === $settings['client_id'] || '' === $settings['client_secret'] || '' === $settings['refresh_token'] ) {
			return new WP_Error( 'hub_amazon', __( 'İstemci kimliği, istemci sırrı ve yenileme anahtarı gerekli.', 'hub-entegrasyon' ) );
		}
		$key = 'hub_az_' . md5( $settings['client_id'] . $settings['refresh_token'] );
		$hit = get_transient( $key );
		if ( is_string( $hit ) && '' !== $hit ) {
			return $hit;
		}
		$response = wp_remote_post(
			'https://api.amazon.com/auth/o2/token',
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded;charset=UTF-8' ),
				'body'    => array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $settings['refresh_token'],
					'client_id'     => $settings['client_id'],
					'client_secret' => $settings['client_secret'],
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$parsed = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $parsed['access_token'] ) ) {
			$err = is_array( $parsed ) && isset( $parsed['error_description'] ) ? (string) $parsed['error_description'] : __( 'Amazon anahtarı alınamadı.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_amazon', $err );
		}
		set_transient( $key, (string) $parsed['access_token'], 50 * MINUTE_IN_SECONDS );
		return (string) $parsed['access_token'];
	}

	/**
	 * @param array $result Result.
	 * @return string
	 */
	protected static function message( $result ) {
		if ( isset( $result['body']['errors'][0]['message'] ) ) {
			return (string) $result['body']['errors'][0]['message'];
		}
		return __( 'Amazon isteği kabul edilmedi.', 'hub-entegrasyon' );
	}
}
