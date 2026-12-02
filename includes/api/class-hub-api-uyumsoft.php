<?php
/**
 * Uyumsoft e-Fatura / e-Arşiv. Sipariş verisi WooCommerce’ten gider.
 *
 * Basic Integration REST: Action + parameters.userInfo.
 * Test: https://efatura-test.uyumsoft.com.tr/api/BasicIntegrationApi
 * Canlı: https://efatura.uyumsoft.com.tr/api/BasicIntegrationApi
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Uyumsoft
 */
class Hub_API_Uyumsoft {

	/**
	 * Credential check via IsEInvoiceUser.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$res = self::call(
			$settings,
			'IsEInvoiceUser',
			array(
				'vknTckn' => '11111111111',
				'alias'   => '',
			)
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Create and send an invoice for a WooCommerce order.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order    Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $settings, $order ) {
		$buyer = self::buyer( $order, $settings );
		$route = self::route( $settings, $buyer );
		if ( is_wp_error( $route ) ) {
			return $route;
		}
		$built = self::invoice( $order, $buyer, $route );
		if ( is_wp_error( $built ) ) {
			return $built;
		}
		$info = array(
			'Invoice'         => $built['invoice'],
			'LocalDocumentId' => 'wc-' . $order->get_id(),
			'Scenario'        => $route['scenario'],
		);
		if ( 'efatura' === $route['type'] ) {
			$info['TargetCustomer'] = array(
				'VknTckn' => $buyer['tax'],
				'Alias'   => $route['alias'],
				'Title'   => $buyer['title'],
			);
		} else {
			$info['EArchiveInvoiceInfo'] = self::earchive_info( $order, $settings );
			if ( 'yes' === ( $settings['email_customer'] ?? 'yes' ) && false !== strpos( $buyer['email'], '@' ) ) {
				$info['Notification'] = array(
					'Mailing' => array(
						array(
							'Subject'            => sprintf( 'Faturanız %s', $order->get_order_number() ),
							'EnableNotification' => true,
							'To'                 => $buyer['email'],
							'Attachment'         => array(
								'Xml' => true,
								'Pdf' => true,
							),
						),
					),
				);
			}
		}
		$sent = self::call( $settings, 'SendInvoice', array( 'invoices' => array( $info ) ) );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		list( $uuid, $number ) = self::identity( $sent['data'], $built['uuid'] );
		$pdf = '';
		$saved = self::save_pdf( $settings, $order, $uuid );
		if ( ! is_wp_error( $saved ) ) {
			$pdf = $saved;
		}
		return array(
			'uuid'    => $uuid,
			'number'  => $number,
			'type'    => $route['type'],
			'pdf'     => $pdf,
			'message' => $number ? sprintf( __( 'Uyumsoft faturası %s kesildi.', 'hub-entegrasyon' ), $number ) : __( 'Uyumsoft faturası gönderildi.', 'hub-entegrasyon' ),
		);
	}

	/**
	 * Cancel a formalized e-archive invoice.
	 *
	 * @param array  $settings Settings.
	 * @param string $uuid     ETTN.
	 * @param string $type     earsiv or efatura.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $uuid, $type ) {
		if ( 'earsiv' !== $type ) {
			return new WP_Error( 'hub_uy_cancel', __( 'Resmileşmiş e-Fatura Uyumsoft iptal ucu ile iptal edilmez. İade faturası gerekir.', 'hub-entegrasyon' ) );
		}
		$res = self::call(
			$settings,
			'CancelEArchiveInvoice',
			array(
				'request' => array(
					'InvoiceIds' => array( $uuid ),
					'CancelDate' => current_time( 'Y-m-d' ),
				),
			)
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * e-Invoice user check and mailbox alias.
	 *
	 * @param array $settings Settings.
	 * @param array $buyer    Buyer.
	 * @return array|WP_Error
	 */
	protected static function route( $settings, $buyer ) {
		$profile = 'EARSIVFATURA';
		$type    = 'earsiv';
		$alias   = '';
		$scenario = 2;
		if ( 10 === strlen( $buyer['tax'] ) ) {
			$check = self::call(
				$settings,
				'IsEInvoiceUser',
				array(
					'vknTckn' => $buyer['tax'],
					'alias'   => (string) ( $settings['efatura_alias'] ?? '' ),
				)
			);
			if ( is_wp_error( $check ) ) {
				return $check;
			}
			if ( self::is_user( $check['data'] ) ) {
				$alias = trim( (string) ( $settings['efatura_alias'] ?? '' ) );
				if ( '' === $alias ) {
					$boxes = self::call( $settings, 'GetUserAliasses', array( 'vknTckn' => $buyer['tax'] ) );
					if ( is_wp_error( $boxes ) ) {
						return $boxes;
					}
					$alias = self::find_alias( $boxes['data'] );
				}
				if ( '' === $alias ) {
					return new WP_Error( 'hub_uy_alias', __( 'Alıcı e-Fatura mükellefi ama posta kutusu bulunamadı. Ayarlara etiket yazın.', 'hub-entegrasyon' ) );
				}
				$profile  = 'ticari' === ( $settings['efatura_senaryo'] ?? 'temel' ) ? 'TICARIFATURA' : 'TEMELFATURA';
				$type     = 'efatura';
				$scenario = 1;
			}
		}
		return array(
			'profile'  => $profile,
			'type'     => $type,
			'alias'    => $alias,
			'scenario' => $scenario,
		);
	}

	/**
	 * @param array $data Response.
	 * @return bool
	 */
	protected static function is_user( $data ) {
		$value = isset( $data['Data']['Value'] ) ? $data['Data']['Value'] : null;
		if ( true === $value || 1 === $value || 'true' === $value ) {
			return true;
		}
		if ( is_array( $value ) && $value ) {
			return true;
		}
		return false;
	}

	/**
	 * @param mixed $node Response node.
	 * @return string
	 */
	protected static function find_alias( $node ) {
		if ( ! is_array( $node ) ) {
			return '';
		}
		if ( isset( $node['Alias'] ) && is_string( $node['Alias'] ) && false !== strpos( $node['Alias'], 'urn:mail:' ) ) {
			return $node['Alias'];
		}
		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				$found = self::find_alias( $child );
				if ( '' !== $found ) {
					return $found;
				}
			}
		}
		return '';
	}

	/**
	 * @param WC_Order $order    Order.
	 * @param array    $buyer    Buyer.
	 * @param array    $route    Route.
	 * @return array|WP_Error
	 */
	protected static function invoice( $order, $buyer, $route ) {
		$uuid  = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'uy', true );
		$date  = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : current_time( 'Y-m-d' );
		$time  = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'H:i:s' ) : current_time( 'H:i:s' );
		$lines = self::lines( $order );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$ref = $order->get_order_number();
		if ( $order->get_meta( '_hub_ty_order' ) ) {
			$ref = (string) $order->get_meta( '_hub_ty_order' );
		} elseif ( $order->get_meta( '_hub_hb_order' ) ) {
			$ref = (string) $order->get_meta( '_hub_hb_order' );
		} elseif ( $order->get_meta( '_hub_cs_order' ) ) {
			$ref = (string) $order->get_meta( '_hub_cs_order' );
		} elseif ( $order->get_meta( '_hub_n11_order' ) ) {
			$ref = (string) $order->get_meta( '_hub_n11_order' );
		} elseif ( $order->get_meta( '_hub_idf_order' ) ) {
			$ref = (string) $order->get_meta( '_hub_idf_order' );
		}
		$invoice = array(
			'UblVersionId'          => self::val( '2.1' ),
			'CustomizationId'       => self::val( 'TR1.2' ),
			'ProfileId'             => self::val( $route['profile'] ),
			'CopyIndicator'         => self::val( false ),
			'Uuid'                  => self::val( $uuid ),
			'IssueDate'             => self::val( $date ),
			'IssueTime'             => self::val( $time ),
			'InvoiceTypeCode'       => self::val( 'SATIS' ),
			'Note'                  => array(
				self::val( sprintf( 'WooCommerce #%s', $order->get_order_number() ) ),
			),
			'DocumentCurrencyCode'  => self::val( 'TRY' ),
			'LineCountNumeric'      => self::val( count( $lines['rows'] ) ),
			'OrderReference'        => array(
				'Id'        => self::val( $ref ),
				'IssueDate' => self::val( $date ),
			),
			'AccountingCustomerParty' => array( 'Party' => self::party( $buyer, false ) ),
			'TaxTotal'              => array( $lines['tax'] ),
			'LegalMonetaryTotal'    => array(
				'LineExtensionAmount'  => self::money( $lines['net'] ),
				'TaxExclusiveAmount'   => self::money( $lines['net'] ),
				'TaxInclusiveAmount'   => self::money( $lines['gross'] ),
				'AllowanceTotalAmount' => self::money( 0 ),
				'PayableAmount'        => self::money( $lines['gross'] ),
			),
			'InvoiceLine'           => $lines['rows'],
		);
		return array(
			'uuid'    => $uuid,
			'invoice' => $invoice,
		);
	}

	/**
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	protected static function lines( $order ) {
		$rows  = array();
		$nets  = array();
		$taxes = array();
		$n     = 0;
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';
		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			++$n;
			$qty = max( 1, (float) $item->get_quantity() );
			$net = (float) $item->get_total();
			$tax = (float) $item->get_total_tax();
			$rate = Hub_UBL::vat_percent( $item );
			$rows[] = self::line( $n, wp_strip_all_tags( $item->get_name() ), $qty, $net, $tax, $rate );
			$rate = (string) $rate; // A float key would be cut to a whole number.
			$nets[ $rate ]  = ( isset( $nets[ $rate ] ) ? $nets[ $rate ] : 0 ) + $net;
			$taxes[ $rate ] = ( isset( $taxes[ $rate ] ) ? $taxes[ $rate ] : 0 ) + $tax;
		}
		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$net = (float) $ship->get_total();
			if ( $net <= 0 && (float) $ship->get_total_tax() <= 0 ) {
				continue;
			}
			++$n;
			$tax = (float) $ship->get_total_tax();
			$name = $ship->get_name() ? $ship->get_name() : __( 'Kargo', 'hub-entegrasyon' );
			$rate = Hub_UBL::vat_percent( $ship );
			$rows[] = self::line( $n, $name, 1, $net, $tax, $rate );
			$rate = (string) $rate; // A float key would be cut to a whole number.
			$nets[ $rate ]  = ( isset( $nets[ $rate ] ) ? $nets[ $rate ] : 0 ) + $net;
			$taxes[ $rate ] = ( isset( $taxes[ $rate ] ) ? $taxes[ $rate ] : 0 ) + $tax;
		}
		if ( ! $rows ) {
			return new WP_Error( 'hub_uy_lines', __( 'Fatura satırı yok.', 'hub-entegrasyon' ) );
		}
		$subs = array();
		$sum_tax = 0.0;
		$sum_net = 0.0;
		foreach ( $nets as $rate => $net ) {
			$sum_net += $net;
			$sum_tax += $taxes[ $rate ];
			$subs[] = array(
				'TaxableAmount' => self::money( $net ),
				'TaxAmount'     => self::money( $taxes[ $rate ] ),
				'Percent'       => self::val( (float) $rate ),
				'TaxCategory'   => array(
					'TaxScheme' => array(
						'Name'        => self::val( 'KDV' ),
						'TaxTypeCode' => self::val( '0015' ),
					),
				),
			);
		}
		return array(
			'rows'  => $rows,
			'net'   => $sum_net,
			'gross' => $sum_net + $sum_tax,
			'tax'   => array(
				'TaxAmount'   => self::money( $sum_tax ),
				'TaxSubtotal' => $subs,
			),
		);
	}

	/**
	 * @param int    $no   Line no.
	 * @param string $name Name.
	 * @param float  $qty  Qty.
	 * @param float  $net  Net line total.
	 * @param float  $tax  Tax.
	 * @return array
	 */
	protected static function line( $no, $name, $qty, $net, $tax, $rate ) {
		$unit = $qty > 0 ? $net / $qty : $net;
		return array(
			'Id'                  => self::val( (string) $no ),
			'InvoicedQuantity'    => array(
				'unitCode' => 'C62',
				'value'    => self::qty( $qty ),
			),
			'LineExtensionAmount' => self::money( $net ),
			'TaxTotal'            => array(
				'TaxAmount'   => self::money( $tax ),
				'TaxSubtotal' => array(
					array(
						'TaxableAmount' => self::money( $net ),
						'TaxAmount'     => self::money( $tax ),
						'Percent'       => self::val( $rate ),
						'TaxCategory'   => array(
							'TaxScheme' => array(
								'Name'        => self::val( 'KDV' ),
								'TaxTypeCode' => self::val( '0015' ),
							),
						),
					),
				),
			),
			'Item'                => array(
				'Name' => self::val( $name ),
			),
			'Price'               => array(
				'PriceAmount' => self::money( $unit ),
			),
		);
	}

	/**
	 * @param array $who  Party fields.
	 * @param bool  $firm Supplier.
	 * @return array
	 */
	protected static function party( $who, $firm ) {
		$scheme = 11 === strlen( $who['tax'] ) ? 'TCKN' : 'VKN';
		$party  = array(
			'PartyIdentification' => array(
				array(
					'Id' => array(
						'schemeId' => $scheme,
						'value'    => $who['tax'],
					),
				),
			),
			'PostalAddress'       => array(
				'StreetName'          => self::val( $who['address'] ),
				'CitySubdivisionName' => self::val( $who['district'] ),
				'CityName'            => self::val( $who['city'] ),
				'Country'             => array(
					'Name' => self::val( 'Türkiye' ),
				),
			),
			'PartyTaxScheme'      => array(
				'TaxScheme' => array(
					'Name' => self::val( $who['office'] ? $who['office'] : $who['title'] ),
				),
			),
		);
		if ( 'VKN' === $scheme ) {
			$party['PartyName'] = array(
				'Name' => self::val( $who['title'] ),
			);
		} else {
			$party['Person'] = array(
				'FirstName'  => self::val( $who['first'] ),
				'FamilyName' => self::val( $who['last'] ),
			);
			if ( $firm ) {
				$party['PartyName'] = array(
					'Name' => self::val( $who['title'] ),
				);
			}
		}
		if ( '' !== $who['phone'] || '' !== $who['email'] ) {
			$contact = array();
			if ( '' !== $who['phone'] ) {
				$contact['Telephone'] = self::val( $who['phone'] );
			}
			if ( '' !== $who['email'] ) {
				$contact['ElectronicMail'] = self::val( $who['email'] );
			}
			$party['Contact'] = $contact;
		}
		return $party;
	}

	/**
	 * @param WC_Order $order    Order.
	 * @param array    $settings Settings.
	 * @return array
	 */
	protected static function earchive_info( $order, $settings ) {
		$date = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : current_time( 'Y-m-d' );
		$info = array(
			'WebAddress'        => home_url( '/' ),
			'PaymentMidierName' => $order->get_payment_method_title() ? $order->get_payment_method_title() : 'WooCommerce',
			'PaymentDate'       => $date,
			'PaymentType'       => self::pay_type( $order ),
		);
		$carrier = '';
		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$carrier = $ship->get_method_title() ? $ship->get_method_title() : $ship->get_name();
			break;
		}
		if ( '' !== $carrier ) {
			$info['InternetShipmentInfo'] = array(
				'ShipmentDate' => $date,
				'Carier'       => array(
					'SenderName' => $carrier,
				),
			);
		}
		unset( $settings );
		return array(
			'DeliveryType'      => 'Electronic',
			'InternetSalesInfo' => $info,
		);
	}

	/**
	 * @param WC_Order $order    Order.
	 * @param array    $settings Settings.
	 * @return array
	 */
	protected static function buyer( $order, $settings ) {
		$meta = (string) ( $settings['vkn_meta'] ?? 'vat_number' );
		$tax  = preg_replace( '/\D+/', '', (string) $order->get_meta( $meta ) );
		if ( strlen( $tax ) < 10 ) {
			$tax = '11111111111';
		}
		$first   = trim( (string) $order->get_billing_first_name() );
		$last    = trim( (string) $order->get_billing_last_name() );
		$company = trim( (string) $order->get_billing_company() );
		$title   = $company ? $company : trim( $first . ' ' . $last );
		if ( 10 === strlen( $tax ) && strlen( $company ) >= 2 ) {
			$title = $company;
		}
		if ( strlen( $first ) < 2 ) {
			$first = 'Alici';
		}
		if ( strlen( $last ) < 2 ) {
			$last = 'Musteri';
		}
		if ( strlen( $title ) < 2 ) {
			$title = $first . ' ' . $last;
		}
		$city = trim( (string) Hub_Place::il( $order, 'billing' ) );
		$town = trim( (string) Hub_Place::ilce( $order, 'billing' ) );
		return array(
			'tax'      => $tax,
			'title'    => $title,
			'first'    => $first,
			'last'     => $last,
			'address'  => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ) ? trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ) : 'Adres',
			'city'     => $city ? $city : 'Istanbul',
			'district' => $town ? $town : 'Merkez',
			'office'   => (string) $order->get_meta( 'tax_office' ),
			'phone'    => (string) $order->get_billing_phone(),
			'email'    => (string) $order->get_billing_email(),
		);
	}

	/**
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function pay_type( $order ) {
		$title = strtolower( (string) $order->get_payment_method_title() );
		if ( false !== strpos( $title, 'kapıda' ) || false !== strpos( $title, 'kapida' ) ) {
			return 'KAPIDAODEME';
		}
		if ( false !== strpos( $title, 'havale' ) || false !== strpos( $title, 'eft' ) ) {
			return 'EFT/HAVALE';
		}
		if ( false !== strpos( $title, 'kart' ) || false !== strpos( $title, 'card' ) ) {
			return 'KREDIKARTI/BANKAKARTI';
		}
		return 'ODEMEARACISI';
	}

	/**
	 * @param array  $data Response.
	 * @param string $uuid Sent ETTN.
	 * @return array{0:string,1:string}
	 */
	protected static function identity( $data, $uuid ) {
		$number = '';
		$value  = isset( $data['Data']['Value'] ) ? $data['Data']['Value'] : null;
		$row    = array();
		if ( is_array( $value ) && isset( $value[0] ) && is_array( $value[0] ) ) {
			$row = $value[0];
		} elseif ( is_array( $value ) ) {
			$row = $value;
		}
		if ( isset( $row['Id'] ) && is_string( $row['Id'] ) && strlen( $row['Id'] ) > 8 ) {
			$uuid = $row['Id'];
		}
		if ( isset( $row['Number'] ) && is_string( $row['Number'] ) ) {
			$number = $row['Number'];
		} elseif ( isset( $row['InvoiceNumber'] ) ) {
			$number = (string) $row['InvoiceNumber'];
		}
		return array( $uuid, $number );
	}

	/**
	 * @param array    $settings Settings.
	 * @param WC_Order $order    Order.
	 * @param string   $uuid     ETTN.
	 * @return string|WP_Error
	 */
	protected static function save_pdf( $settings, $order, $uuid ) {
		$res = self::call( $settings, 'GetOutboxInvoicePdf', array( 'invoiceId' => $uuid ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$raw = self::pdf_bytes( isset( $res['data']['Data']['Value'] ) ? $res['data']['Data']['Value'] : null );
		if ( '' === $raw ) {
			return new WP_Error( 'hub_uy_pdf', __( 'Uyumsoft PDF henüz hazır değil.', 'hub-entegrasyon' ) );
		}
		return Hub_Invoice_Row::store_pdf( 'hub-uyumsoft', $order->get_id(), $raw );
	}

	/**
	 * @param mixed $value Response value.
	 * @return string
	 */
	protected static function pdf_bytes( $value ) {
		$blob = '';
		if ( is_string( $value ) ) {
			$blob = $value;
		} elseif ( is_array( $value ) && isset( $value['Data'] ) && is_string( $value['Data'] ) ) {
			$blob = $value['Data'];
		}
		$raw = base64_decode( $blob, true );
		if ( is_string( $raw ) && 0 === strpos( $raw, '%PDF' ) ) {
			return $raw;
		}
		if ( 0 === strpos( $blob, '%PDF' ) ) {
			return $blob;
		}
		return '';
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $action   Action.
	 * @param array  $params   Parameters without userInfo.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $action, $params ) {
		$user = (string) ( $settings['username'] ?? '' );
		$pass = (string) ( $settings['password'] ?? '' );
		if ( '' === $user || '' === $pass ) {
			return new WP_Error( 'hub_uy_cfg', __( 'Uyumsoft kullanıcı adı ve şifre gerekli.', 'hub-entegrasyon' ) );
		}
		$params['userInfo'] = array(
			'Username' => $user,
			'Password' => $pass,
		);
		$host = 'test' === ( $settings['environment'] ?? 'test' ) ? 'https://efatura-test.uyumsoft.com.tr' : 'https://efatura.uyumsoft.com.tr';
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
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$ok = $code >= 200 && $code < 300;
		if ( $ok && isset( $data['Data']['IsSucceded'] ) && ! $data['Data']['IsSucceded'] ) {
			$ok = false;
		}
		if ( ! $ok ) {
			$msg = '';
			if ( isset( $data['Data']['Message'] ) && is_string( $data['Data']['Message'] ) ) {
				$msg = $data['Data']['Message'];
			} elseif ( isset( $data['Message'] ) && is_string( $data['Message'] ) ) {
				$msg = $data['Message'];
			}
			if ( '' === $msg ) {
				$msg = sprintf( __( 'Uyumsoft yanıtı %d.', 'hub-entegrasyon' ), $code );
			}
			return new WP_Error( 'hub_uy', $msg );
		}
		return array( 'data' => $data );
	}

	/**
	 * @param mixed $value Value.
	 * @return array
	 */
	protected static function val( $value ) {
		return array( 'value' => $value );
	}

	/**
	 * @param float $amount Amount.
	 * @return array
	 */
	protected static function money( $amount ) {
		return array(
			'currencyId' => 'TRY',
			'value'      => number_format( (float) $amount, 2, '.', '' ),
		);
	}

	/**
	 * @param float $qty Quantity.
	 * @return string
	 */
	protected static function qty( $qty ) {
		return number_format( (float) $qty, 2, '.', '' );
	}
}
