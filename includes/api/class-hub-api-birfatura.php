<?php
/**
 * BirFatura OutEBelgeV2 — satış e-Fatura / e-Arşiv. Diğer fatura sınıflarını çağırmaz.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Birfatura
 */
class Hub_API_Birfatura {

	const HOST = 'https://uygulama.edonustur.com';

	/**
	 * Header check via tax office list.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$res = self::request( $settings, '/api/OutEBelgeV2/GetTaxOfficesAndCodes', new stdClass() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$vkn = preg_replace( '/\D/', '', (string) ( $settings['sender_vkn'] ?? '' ) );
		if ( strlen( $vkn ) >= 10 ) {
			$credits = self::request( $settings, '/api/OutEBelgeV2/GetNumberOfCredits', array( 'kn' => $vkn ) );
			if ( ! is_wp_error( $credits ) ) {
				$count = self::pick( $credits['data'], array( 'credit', 'credits', 'kontor', 'numberOfCredits', 'Credit', 'Credits' ) );
				if ( '' !== $count ) {
					return true;
				}
			}
		}
		return true;
	}

	/**
	 * Create one sales document for a WooCommerce order.
	 *
	 * @param WC_Order $order    Order.
	 * @param array    $settings Settings.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order, $settings ) {
		if ( $order->get_meta( '_hub_bf_uuid' ) ) {
			return new WP_Error( 'hub_bf_exists', __( 'Bu siparişin BirFatura belgesi zaten var.', 'hub-entegrasyon' ) );
		}

		$invoice = self::model( $order, $settings );
		if ( is_wp_error( $invoice ) ) {
			return $invoice;
		}
		$type = (string) $invoice['hubSystemType'];
		unset( $invoice['hubSystemType'] );

		$sent = self::request( $settings, '/api/OutEBelgeV2/SendBasicInvoiceFromModel', array( 'invoice' => $invoice ) );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}

		$uuid = self::pick( $sent['data'], array( 'uuid', 'UUID', 'documentUUID', 'ettn', 'ETTN' ) );
		if ( '' === $uuid ) {
			$uuid = (string) $invoice['ettn'];
		}
		$number = self::pick( $sent['data'], array( 'documentNo', 'eInvoiceId', 'invoiceNumber', 'belgeNo', 'DocumentNo' ) );
		$extra  = self::refresh( $settings, $uuid, $type );

		return array(
			'uuid'   => $uuid,
			'type'   => $type,
			'number' => $number,
			'status' => $extra['status'],
			'pdf'    => $extra['pdf'],
		);
	}

	/**
	 * Status text and PDF link. Link may appear later.
	 *
	 * @param array  $settings Settings.
	 * @param string $uuid     Document UUID.
	 * @param string $type     EFATURA or EARSIV.
	 * @return array{status:string,pdf:string}
	 */
	public static function refresh( $settings, $uuid, $type ) {
		$out    = array( 'status' => '', 'pdf' => '' );
		$status = self::request(
			$settings,
			'/api/OutEBelgeV2/GetOutBoxDocumentStatusesWithUUIDs',
			array( 'uuids' => array( $uuid ) )
		);
		if ( ! is_wp_error( $status ) ) {
			$out['status'] = self::pick( $status['data'], array( 'status', 'statusText', 'documentStatus', 'durum', 'state', 'description', 'message' ) );
		}
		$pdf = self::request(
			$settings,
			'/api/OutEBelgeV2/GetPDFLinkByUUID',
			array(
				'uuids'      => array( $uuid ),
				'systemType' => $type,
			)
		);
		if ( ! is_wp_error( $pdf ) ) {
			$link = self::pick( $pdf['data'], array( 'pdfLink', 'pdfUrl', 'PDFLink', 'link', 'url', 'documentLink' ) );
			if ( $link && false !== strpos( $link, 'http' ) ) {
				$out['pdf'] = $link;
			}
		}
		return $out;
	}

	/**
	 * Cancel. e-Arşiv uses IPTAL; the same answer call is used with the stored system type.
	 *
	 * @param array  $settings Settings.
	 * @param string $uuid     UUID.
	 * @param string $type     EFATURA or EARSIV.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $uuid, $type ) {
		$res = self::request(
			$settings,
			'/api/OutEBelgeV2/SendDocumentAnswer',
			array(
				'documentUUID'       => $uuid,
				'acceptOrRejectCode' => 'IPTAL',
				'systemTypeCodes'    => $type ? $type : 'EARSIV',
			)
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $path     Path.
	 * @param mixed  $body     JSON body.
	 * @return array|WP_Error
	 */
	protected static function request( $settings, $path, $body ) {
		$key         = isset( $settings['api_key'] ) ? trim( (string) $settings['api_key'] ) : '';
		$secret      = isset( $settings['secret_key'] ) ? trim( (string) $settings['secret_key'] ) : '';
		$integration = isset( $settings['integration_key'] ) ? trim( (string) $settings['integration_key'] ) : '';
		if ( '' === $key || '' === $secret || '' === $integration ) {
			return new WP_Error( 'hub_bf_config', __( 'BirFatura anahtarları eksik.', 'hub-entegrasyon' ) );
		}
		$response = wp_remote_post(
			self::HOST . $path,
			array(
				'timeout' => 45,
				'headers' => array(
					'X-Api-Key'         => $key,
					'X-Secret-Key'      => $secret,
					'X-Integration-Key' => $integration,
					'Content-Type'      => 'application/json',
					'Accept'            => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$fail = self::failure( $code, $data );
		if ( $fail ) {
			return new WP_Error( 'hub_bf_http', $fail );
		}
		return array( 'code' => $code, 'data' => $data );
	}

	/**
	 * @param WC_Order $order    Order.
	 * @param array    $settings Settings.
	 * @return array|WP_Error
	 */
	protected static function model( $order, $settings ) {
		$test = 'test' === ( $settings['environment'] ?? 'live' );
		$meta = isset( $settings['vkn_meta'] ) ? (string) $settings['vkn_meta'] : 'vat_number';
		$tax  = preg_replace( '/\D/', '', (string) $order->get_meta( $meta ) );
		if ( $test ) {
			$tax = '1234567801';
		} elseif ( strlen( $tax ) < 10 || strlen( $tax ) > 11 ) {
			$tax = '11111111111';
		}

		$lines = array();
		$pex   = 0.0;
		$pin   = 0.0;
		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			$qty = (float) $item->get_quantity();
			if ( $qty <= 0 ) {
				$qty = 1;
			}
			$ex  = (float) $item->get_total();
			$inc = $ex + (float) $item->get_total_tax();
			$pex += $ex;
			$pin += $inc;
			$product = $item->get_product();
			$code    = $product ? (string) $product->get_sku() : '';
			if ( '' === $code ) {
				$code = 'WC' . $item->get_product_id();
			}
			$lines[] = array(
				'productCode'                   => $code,
				'productName'                   => $item->get_name(),
				'productQuantity'               => $qty,
				'vatRate'                       => self::vat_rate( $item ),
				'productUnitPriceTaxExcluding'  => self::money( $ex / $qty ),
				'productUnitPriceTaxIncluding'  => self::money( $inc / $qty ),
				'discountUnitTaxExcluding'      => 0,
				'discountUnitTaxIncluding'      => 0,
				'discountIsPercentUnit'         => 0,
			);
		}
		if ( ! $lines ) {
			return new WP_Error( 'hub_bf_lines', __( 'Fatura satırı yok.', 'hub-entegrasyon' ) );
		}

		$ship_ex  = (float) $order->get_shipping_total();
		$ship_inc = $ship_ex + (float) $order->get_shipping_tax();
		$paid_inc = (float) $order->get_total();
		$paid_ex  = $paid_inc - (float) $order->get_total_tax();
		$pk       = self::receiver_tag( $settings, $tax );
		$type     = $pk ? 'EFATURA' : 'EARSIV';
		$name     = trim( $order->get_billing_company() ? $order->get_billing_company() : $order->get_formatted_billing_full_name() );
		$city     = Hub_Place::il( $order, 'billing' ) ? Hub_Place::il( $order, 'billing' ) : 'İstanbul';
		$town     = Hub_Place::ilce( $order, 'billing' ) ? Hub_Place::ilce( $order, 'billing' ) : $city;
		$created  = $order->get_date_created();
		$date     = $created ? $created->date( 'Y-m-d' ) : gmdate( 'Y-m-d' );

		$invoice = array(
			'invoiceDate'                 => $date,
			'ettn'                        => wp_generate_uuid4(),
			'isDocumentNoAuto'            => true,
			'note'                        => 'WooCommerce #' . $order->get_order_number(),
			'currency'                    => 'TRY',
			'currencyRate'                => 1,
			'orderCode'                   => (string) $order->get_order_number(),
			'orderDate'                   => $date,
			'billingName'                 => $name ? $name : 'Müşteri',
			'billingAddress'              => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ),
			'billingTown'                 => $town,
			'billingCity'                 => $city,
			'billingCountry'              => $order->get_billing_country() ? $order->get_billing_country() : 'TR',
			'billingPhone'                => self::phone( $order->get_billing_phone() ),
			'billingMobilePhone'          => self::phone( $order->get_billing_phone() ),
			'taxOffice'                   => (string) $order->get_meta( 'tax_office' ),
			'taxNo'                       => $tax,
			'shippingName'                => trim( $order->get_formatted_shipping_full_name() ) ? trim( $order->get_formatted_shipping_full_name() ) : $name,
			'shippingAddress'             => trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() ),
			'shippingTown'                => Hub_Place::ilce( $order, 'shipping' ) ? Hub_Place::ilce( $order, 'shipping' ) : $town,
			'shippingCity'                => Hub_Place::il( $order, 'shipping' ) ? Hub_Place::il( $order, 'shipping' ) : $city,
			'shippingCountry'             => $order->get_shipping_country() ? $order->get_shipping_country() : 'TR',
			'shippingPhone'               => self::phone( $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone() ),
			'email'                       => $order->get_billing_email(),
			'paymentType'                 => self::payment_label( $order ),
			'shipCompany'                 => (string) $order->get_meta( '_hub_carrier' ),
			'payingAtTheDoor'             => 0,
			'installment'                 => 0,
			'totalPaidTaxExcluding'       => self::money( $paid_ex ),
			'totalPaidTaxIncluding'       => self::money( $paid_inc ),
			'productsTotalTaxExcluding'   => self::money( $pex ),
			'productsTotalTaxIncluding'   => self::money( $pin ),
			'discountTotalTaxExcluding'   => 0,
			'discountTotalTaxIncluding'   => 0,
			'shippingChargeTotalTaxExcluding' => self::money( $ship_ex ),
			'shippingChargeTotalTaxIncluding' => self::money( $ship_inc ),
			'orderDetails'                => $lines,
			'hubSystemType'               => $type,
		);
		if ( '' === $invoice['billingAddress'] ) {
			$invoice['billingAddress'] = $city;
		}
		if ( $pk ) {
			$invoice['receiverTag'] = $pk;
		}
		return $invoice;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $tax      Buyer tax no.
	 * @return string
	 */
	protected static function receiver_tag( $settings, $tax ) {
		$res = self::request( $settings, '/api/OutEBelgeV2/GetUserPK', array( 'kn' => $tax ) );
		if ( is_wp_error( $res ) ) {
			return '';
		}
		return self::find_pk( $res['data'] );
	}

	/**
	 * @param mixed $data Payload.
	 * @return string
	 */
	protected static function find_pk( $data ) {
		if ( is_string( $data ) && false !== stripos( $data, 'urn:mail:' ) ) {
			return $data;
		}
		if ( ! is_array( $data ) ) {
			return '';
		}
		foreach ( $data as $value ) {
			$found = self::find_pk( $value );
			if ( $found ) {
				return $found;
			}
		}
		return '';
	}

	/**
	 * @param string $method Payment method id.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function payment_label( $order ) {
		$id = $order->get_payment_method();
		if ( 'bacs' === $id ) {
			return 'Havale';
		}
		if ( 'cod' === $id ) {
			return 'Kapıda Ödeme';
		}
		return 'Kredi Kartı';
	}

	/**
	 * @param string $phone Raw.
	 * @return string
	 */
	protected static function phone( $phone ) {
		$digits = preg_replace( '/\D/', '', (string) $phone );
		if ( 10 === strlen( $digits ) ) {
			$digits = '0' . $digits;
		}
		return $digits;
	}

	/**
	 * @param float $ex  Ex tax.
	 * @param float $tax Tax.
	 * @return int
	 */
	protected static function vat_rate( $item ) {
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';
		return Hub_UBL::vat_percent( $item );
	}

	/**
	 * @param float $amount Amount.
	 * @return float
	 */
	protected static function money( $amount ) {
		return round( (float) $amount, 2 );
	}

	/**
	 * @param int   $code HTTP.
	 * @param array $data Body.
	 * @return string
	 */
	protected static function failure( $code, $data ) {
		$msg = self::pick( $data, array( 'message', 'Message', 'error', 'ErrorMessage', 'errorMessage', 'title' ) );
		if ( $code >= 400 ) {
			return $msg ? $msg : 'BirFatura HTTP ' . $code;
		}
		foreach ( array( 'success', 'Success', 'isSuccess', 'IsSuccess' ) as $flag ) {
			if ( isset( $data[ $flag ] ) && ( false === $data[ $flag ] || 0 === $data[ $flag ] || 'false' === $data[ $flag ] ) ) {
				return $msg ? $msg : __( 'BirFatura isteği reddedildi.', 'hub-entegrasyon' );
			}
		}
		return '';
	}

	/**
	 * @param mixed $data Payload.
	 * @param array $keys Keys.
	 * @return string
	 */
	protected static function pick( $data, $keys ) {
		if ( ! is_array( $data ) ) {
			return '';
		}
		foreach ( $keys as $key ) {
			if ( isset( $data[ $key ] ) && ! is_array( $data[ $key ] ) && '' !== (string) $data[ $key ] ) {
				return (string) $data[ $key ];
			}
		}
		foreach ( $data as $value ) {
			if ( is_array( $value ) ) {
				$found = self::pick( $value, $keys );
				if ( '' !== $found ) {
					return $found;
				}
			}
		}
		return '';
	}
}
