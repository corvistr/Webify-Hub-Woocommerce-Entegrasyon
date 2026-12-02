<?php
/**
 * KolayBi satış faturası. PDF panele kaydedilir.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Kolaybi
 */
class Hub_API_Kolaybi {

	/**
	 * Token check.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$token = self::token( $settings, true );
		return is_wp_error( $token ) ? $token : true;
	}

	/**
	 * Invoice a WooCommerce order and store the PDF.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order    Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $settings, $order ) {
		$token = self::token( $settings, true );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$doc = (string) $order->get_meta( '_hub_kb_id' );
		if ( '' === $doc ) {
			$buyer = self::buyer( $order, $settings );
			$cari  = self::ensure_associate( $settings, $token, $buyer );
			if ( is_wp_error( $cari ) ) {
				return $cari;
			}
			$items = self::lines( $settings, $token, $order );
			if ( is_wp_error( $items ) ) {
				return $items;
			}
			$body = array(
				'contact_id'    => $cari['id'],
				'address_id'    => $cari['address_id'],
				'order_date'    => current_time( 'Y-m-d' ),
				'currency'      => 'try',
				'type'          => 'sale_invoice',
				'description'   => sprintf( 'WooCommerce #%s', $order->get_order_number() ),
				'items'         => $items,
				'internet_sale' => array(
					'url'              => home_url( '/' ),
					'payment_type'     => self::pay_type( $order ),
					'payment_platform' => $order->get_payment_method_title() ? $order->get_payment_method_title() : 'WooCommerce',
					'payment_date'     => current_time( 'Y-m-d' ),
				),
			);
			if ( false !== strpos( $buyer['email'], '@' ) ) {
				$body['receiver_email'] = $buyer['email'];
			}
			$made = self::call( $settings, $token, 'POST', '/invoices', $body );
			if ( is_wp_error( $made ) ) {
				return $made;
			}
			$doc = isset( $made['data']['document_id'] ) ? (string) $made['data']['document_id'] : '';
			if ( '' === $doc ) {
				return new WP_Error( 'hub_kb', __( 'KolayBi fatura numarası dönmedi.', 'hub-entegrasyon' ) );
			}
			$order->update_meta_data( '_hub_kb_id', $doc );
			$order->save();
		}
		if ( $order->get_meta( '_hub_kb_uuid' ) ) {
			return array(
				'id'      => $doc,
				'uuid'    => (string) $order->get_meta( '_hub_kb_uuid' ),
				'number'  => (string) $order->get_meta( '_hub_kb_no' ),
				'type'    => (string) $order->get_meta( '_hub_kb_type' ),
				'pdf'     => (string) $order->get_meta( '_hub_kb_pdf' ),
				'message' => __( 'KolayBi faturası zaten kesilmiş.', 'hub-entegrasyon' ),
			);
		}
		$sent = self::call(
			$settings,
			$token,
			'POST',
			'/invoices/e-document/create',
			array( 'document_id' => $doc )
		);
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		$data   = isset( $sent['data'] ) && is_array( $sent['data'] ) ? $sent['data'] : array();
		$uuid   = isset( $data['uuid'] ) ? (string) $data['uuid'] : '';
		$number = isset( $data['no'] ) ? (string) $data['no'] : '';
		$type   = isset( $data['scenario'] ) ? (string) $data['scenario'] : '';
		$pdf    = '';
		if ( '' !== $uuid ) {
			$saved = self::save_pdf( $settings, $token, $order, $uuid );
			if ( ! is_wp_error( $saved ) ) {
				$pdf = $saved;
			}
		}
		return array(
			'id'      => $doc,
			'uuid'    => $uuid,
			'number'  => $number,
			'type'    => $type,
			'pdf'     => $pdf,
			'message' => $number ? sprintf( __( 'KolayBi faturası %s kesildi.', 'hub-entegrasyon' ), $number ) : __( 'KolayBi faturası gönderildi.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * Cancel a formalized e-archive invoice.
	 *
	 * @param array  $settings Settings.
	 * @param string $doc      Document id.
	 * @param string $type     Scenario.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $doc, $type ) {
		if ( false === strpos( strtoupper( $type ), 'EARSIV' ) && '' !== $type ) {
			return new WP_Error( 'hub_kb_cancel', __( 'Resmileşmiş e-Fatura KolayBi API ile iptal edilmez. İade faturası gerekir.', 'hub-entegrasyon' ) );
		}
		$token = self::token( $settings, true );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$res = self::call( $settings, $token, 'POST', '/invoices/e-document/cancel', array( 'document_id' => $doc ) );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array $settings Settings.
	 * @param bool  $fresh    Force a new token.
	 * @return string|WP_Error
	 */
	protected static function token( $settings, $fresh = false ) {
		$key = 'hub_kb_' . md5( (string) ( $settings['api_key'] ?? '' ) . '|' . (string) ( $settings['channel'] ?? '' ) . '|' . (string) ( $settings['environment'] ?? 'live' ) );
		if ( ! $fresh ) {
			$saved = get_transient( $key );
			if ( is_string( $saved ) && '' !== $saved ) {
				return $saved;
			}
		}
		$res = self::call( $settings, '', 'POST', '/access_token', array( 'api_key' => (string) ( $settings['api_key'] ?? '' ) ), true );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$token = '';
		if ( isset( $res['data'] ) && is_string( $res['data'] ) ) {
			$token = $res['data'];
		} elseif ( isset( $res['data']['access_token'] ) ) {
			$token = (string) $res['data']['access_token'];
		} elseif ( isset( $res['access_token'] ) ) {
			$token = (string) $res['access_token'];
		}
		if ( '' === $token ) {
			return new WP_Error( 'hub_kb_auth', __( 'KolayBi oturumu açılmadı.', 'hub-entegrasyon' ) );
		}
		set_transient( $key, $token, 23 * HOUR_IN_SECONDS );
		return $token;
	}

	/**
	 * @param array $settings Settings.
	 * @param string $token Token.
	 * @param array $buyer Buyer.
	 * @return array|WP_Error
	 */
	protected static function ensure_associate( $settings, $token, $buyer ) {
		// 11111111111 is shared by every retail buyer; the lookup would return somebody else's card.
		$list = '11111111111' === $buyer['tax'] ? array() : self::call( $settings, $token, 'GET', '/associates?identity_no=' . rawurlencode( $buyer['tax'] ) );
		if ( ! is_wp_error( $list ) && ! empty( $list['data'] ) && is_array( $list['data'] ) ) {
			$rows = isset( $list['data']['id'] ) ? array( $list['data'] ) : $list['data'];
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( isset( $row['identity_no'] ) && (string) $row['identity_no'] !== $buyer['tax'] ) {
					continue;
				}
				$address = 0;
				if ( ! empty( $row['address'][0]['id'] ) ) {
					$address = $row['address'][0]['id'];
				}
				if ( $address && ! empty( $row['id'] ) ) {
					return array(
						'id'         => $row['id'],
						'address_id' => $address,
					);
				}
			}
		}
		$body = array(
			'name'           => $buyer['name'],
			'surname'        => $buyer['surname'],
			'identity_no'    => $buyer['tax'],
			'is_corporate'   => $buyer['corporate'] ? 'true' : 'false',
			'associate_type' => 'customer',
			'addresses'      => array(
				'address'      => $buyer['address'] ? $buyer['address'] : 'Adres',
				'city'         => $buyer['city'],
				'district'     => $buyer['district'],
				'country'      => 'Türkiye',
				'address_type' => 'invoice',
			),
		);
		if ( false !== strpos( $buyer['email'], '@' ) ) {
			$body['email'] = $buyer['email'];
		}
		if ( '' !== $buyer['phone'] ) {
			$body['phone'] = $buyer['phone'];
		}
		if ( $buyer['corporate'] && '' !== $buyer['office'] ) {
			$body['tax_office'] = $buyer['office'];
		}
		if ( '' !== $buyer['source'] ) {
			$body['source'] = $buyer['source'];
		}
		$made = self::call( $settings, $token, 'POST', '/associates', $body );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		$data = isset( $made['data'] ) && is_array( $made['data'] ) ? $made['data'] : array();
		$address = ! empty( $data['address'][0]['id'] ) ? $data['address'][0]['id'] : 0;
		if ( empty( $data['id'] ) || ! $address ) {
			return new WP_Error( 'hub_kb_cari', __( 'KolayBi cari kartı veya adresi açılmadı.', 'hub-entegrasyon' ) );
		}
		return array(
			'id'         => $data['id'],
			'address_id' => $address,
		);
	}

	/**
	 * @param array    $settings Settings.
	 * @param string   $token    Token.
	 * @param WC_Order $order    Order.
	 * @return array|WP_Error
	 */
	protected static function lines( $settings, $token, $order ) {
		$rows = array();
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';
		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			$qty  = max( 1, (float) $item->get_quantity() );
			$net  = (float) $item->get_total();
			$rate = Hub_UBL::vat_percent( $item );
			$sku  = '';
			$product = $item->get_product();
			if ( $product ) {
				$sku = (string) $product->get_sku();
			}
			$id = self::product_id( $settings, $token, $sku );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$rows[] = array(
				'product_id'  => $id,
				'quantity'    => number_format( $qty, 2, '.', '' ),
				'unit_price'  => number_format( $net / $qty, 2, '.', '' ),
				'vat_rate'    => (string) $rate,
				'description' => wp_strip_all_tags( $item->get_name() ),
			);
		}
		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$net = (float) $ship->get_total();
			if ( $net <= 0 ) {
				continue;
			}
			$rate = Hub_UBL::vat_percent( $ship );
			$id   = self::product_id( $settings, $token, '' );
			if ( is_wp_error( $id ) ) {
				return $id;
			}
			$rows[] = array(
				'product_id'  => $id,
				'quantity'    => '1.00',
				'unit_price'  => number_format( $net, 2, '.', '' ),
				'vat_rate'    => (string) $rate,
				'description' => $ship->get_name() ? $ship->get_name() : __( 'Kargo', 'hub-entegrasyon' ),
			);
		}
		if ( ! $rows ) {
			return new WP_Error( 'hub_kb_lines', __( 'Fatura satırı yok.', 'hub-entegrasyon' ) );
		}
		return $rows;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $token    Token.
	 * @param string $sku      SKU.
	 * @return int|WP_Error
	 */
	protected static function product_id( $settings, $token, $sku ) {
		if ( '' !== $sku ) {
			foreach ( array( 'code', 'barcode' ) as $field ) {
				$list = self::call( $settings, $token, 'GET', '/products?' . $field . '=' . rawurlencode( $sku ) );
				$id   = self::first_id( $list );
				if ( $id ) {
					return $id;
				}
			}
		}
		$fallback = (string) ( $settings['fallback_code'] ?? '' );
		if ( '' === $fallback ) {
			return new WP_Error( 'hub_kb_sku', sprintf( __( 'KolayBi ürünü yok: %s. Yedek ürün kodu da boş.', 'hub-entegrasyon' ), $sku ? $sku : __( 'kargo', 'hub-entegrasyon' ) ) );
		}
		$list = self::call( $settings, $token, 'GET', '/products?code=' . rawurlencode( $fallback ) );
		$id   = self::first_id( $list );
		if ( ! $id ) {
			return new WP_Error( 'hub_kb_sku', __( 'KolayBi yedek ürün kodu bulunamadı.', 'hub-entegrasyon' ) );
		}
		return $id;
	}

	/**
	 * @param array|WP_Error $list Response.
	 * @return int
	 */
	protected static function first_id( $list ) {
		if ( is_wp_error( $list ) || empty( $list['data'] ) || ! is_array( $list['data'] ) ) {
			return 0;
		}
		if ( isset( $list['data']['id'] ) ) {
			return (int) $list['data']['id'];
		}
		if ( isset( $list['data'][0]['id'] ) ) {
			return (int) $list['data'][0]['id'];
		}
		return 0;
	}

	/**
	 * @param array    $settings Settings.
	 * @param string   $token    Token.
	 * @param WC_Order $order    Order.
	 * @param string   $uuid     ETTN.
	 * @return string|WP_Error
	 */
	protected static function save_pdf( $settings, $token, $order, $uuid ) {
		$res = self::call( $settings, $token, 'GET', '/invoices/e-document/view?uuid=' . rawurlencode( $uuid ) . '&direction=outbound&output_type=pdf' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$src = isset( $res['data']['src'] ) ? (string) $res['data']['src'] : '';
		$raw = base64_decode( $src, true );
		if ( ! is_string( $raw ) || 0 !== strpos( $raw, '%PDF' ) ) {
			return new WP_Error( 'hub_kb_pdf', __( 'KolayBi PDF henüz hazır değil.', 'hub-entegrasyon' ) );
		}
		return Hub_Invoice_Row::store_pdf( 'hub-kolaybi', $order->get_id(), $raw );
	}

	/**
	 * @param WC_Order $order    Order.
	 * @param array    $settings Settings.
	 * @return array<string,mixed>
	 */
	protected static function buyer( $order, $settings ) {
		$meta = (string) ( $settings['vkn_meta'] ?? 'vat_number' );
		$tax  = preg_replace( '/\D+/', '', (string) $order->get_meta( $meta ) );
		if ( strlen( $tax ) < 10 ) {
			$tax = '11111111111';
		}
		$first = trim( (string) $order->get_billing_first_name() );
		$last  = trim( (string) $order->get_billing_last_name() );
		$company = trim( (string) $order->get_billing_company() );
		$corporate = 10 === strlen( $tax );
		if ( $corporate && strlen( $company ) >= 2 ) {
			$first = $company;
		}
		if ( strlen( $first ) < 2 ) {
			$first = 'Alici';
		}
		if ( strlen( $last ) < 2 ) {
			$last = 'Musteri';
		}
		$city = trim( (string) Hub_Place::il( $order, 'billing' ) );
		$town = trim( (string) Hub_Place::ilce( $order, 'billing' ) );
		$source = '';
		if ( $order->get_meta( '_hub_ty_order' ) ) {
			$source = 'trendyol';
		} elseif ( $order->get_meta( '_hub_hb_order' ) ) {
			$source = 'hepsiburada';
		} elseif ( $order->get_meta( '_hub_cs_order' ) ) {
			$source = 'ciceksepeti';
		} elseif ( $order->get_meta( '_hub_n11_order' ) ) {
			$source = 'n11';
		} elseif ( $order->get_meta( '_hub_idf_order' ) ) {
			$source = 'idefix';
		}
		return array(
			'tax'       => $tax,
			'name'      => $first,
			'surname'   => $last,
			'corporate' => $corporate,
			'email'     => (string) $order->get_billing_email(),
			'phone'     => (string) $order->get_billing_phone(),
			'address'   => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ),
			'city'      => $city ? $city : 'Istanbul',
			'district'  => $town ? $town : 'Merkez',
			'office'    => (string) $order->get_meta( 'tax_office' ),
			'source'    => $source,
		);
	}

	/**
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function pay_type( $order ) {
		$title = strtolower( (string) $order->get_payment_method_title() );
		if ( false !== strpos( $title, 'kapıda' ) || false !== strpos( $title, 'kapida' ) ) {
			return 'pay-at-door';
		}
		if ( false !== strpos( $title, 'havale' ) || false !== strpos( $title, 'eft' ) ) {
			return 'bank-transfer';
		}
		return 'payment-platform';
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $token    Token.
	 * @param string $method   Method.
	 * @param string $path     Path.
	 * @param array  $body     Body.
	 * @param bool   $json     JSON body.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $token, $method, $path, $body = array(), $json = false ) {
		$channel = (string) ( $settings['channel'] ?? '' );
		if ( '' === $channel || '' === (string) ( $settings['api_key'] ?? '' ) ) {
			return new WP_Error( 'hub_kb_cfg', __( 'KolayBi API anahtarı ve Channel gerekli.', 'hub-entegrasyon' ) );
		}
		$host = 'test' === ( $settings['environment'] ?? 'live' ) ? 'https://ofis-sandbox-api.kolaybi.com/kolaybi/v1' : 'https://ofis-api.kolaybi.com/kolaybi/v1';
		$headers = array(
			'Accept'  => 'application/json',
			'Channel' => $channel,
		);
		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => $headers,
		);
		if ( 'GET' !== $method && $body ) {
			if ( $json ) {
				$headers['Content-Type'] = 'application/json';
				$args['headers']         = $headers;
				$args['body']            = wp_json_encode( $body );
			} else {
				$headers['Content-Type'] = 'application/x-www-form-urlencoded';
				$args['headers']         = $headers;
				$args['body']            = http_build_query( $body );
			}
		}
		$res = wp_remote_request( $host . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ( is_array( $data ) && isset( $data['success'] ) && ! $data['success'] ) ) {
			$msg = '';
			if ( is_array( $data ) ) {
				if ( isset( $data['message'] ) && is_string( $data['message'] ) ) {
					$msg = $data['message'];
				} elseif ( isset( $data['error'] ) && is_string( $data['error'] ) ) {
					$msg = $data['error'];
				}
			}
			if ( '' === $msg ) {
				$msg = sprintf( __( 'KolayBi yanıtı %d.', 'hub-entegrasyon' ), $code );
			}
			return new WP_Error( 'hub_kb', $msg );
		}
		return is_array( $data ) ? $data : array();
	}
}
