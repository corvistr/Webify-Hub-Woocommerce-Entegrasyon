<?php
/**
 * Paraşüt API v4 client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Parasut
 */
class Hub_API_Parasut {

	const API   = 'https://api.parasut.com/v4';
	const TOKEN = 'https://api.parasut.com/oauth/token';

	/**
	 * Password grant plus a company read.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		foreach ( array( 'client_id', 'client_secret', 'username', 'password', 'company_id' ) as $key ) {
			if ( empty( $settings[ $key ] ) ) {
				return new WP_Error( 'hub_cfg', __( 'İstemci, kullanıcı ve firma numarası gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
			}
		}
		delete_transient( self::token_key( $settings ) );
		$res = self::call( $settings, 'GET', self::company( $settings ) . '/accounts' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] >= 400 ) {
			return new WP_Error( 'hub_parasut', self::message( $res['body'] ) );
		}
		return array( 'message' => __( 'Paraşüt bağlantısı hazır.', 'hub-entegrasyon' ) );
	}

	/**
	 * Invoice, optional payment, then e-document.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'parasut' );
		$contact  = self::contact( $settings, $order );
		if ( is_wp_error( $contact ) ) {
			return $contact;
		}
		$details = self::details( $settings, $order );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$when = $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$res  = self::call(
			$settings,
			'POST',
			self::company( $settings ) . '/sales_invoices',
			array(
				'data' => array(
					'type'          => 'sales_invoices',
					'attributes'    => array(
						'item_type'    => 'invoice',
						'description'  => sprintf( 'WooCommerce #%s', $order->get_order_number() ),
						'issue_date'   => $when,
						'due_date'     => $when,
						'currency'     => self::currency( $order->get_currency() ),
						'exchange_rate'=> 1,
						'order_no'     => (string) $order->get_order_number(),
						'order_date'   => $when,
						'billing_address' => self::address( $order ),
						'billing_phone'   => (string) $order->get_billing_phone(),
						'tax_office'      => (string) $order->get_meta( 'tax_office' ),
						'tax_number'      => self::tax_no( $order, $settings ),
						'city'            => (string) Hub_Place::il( $order, 'billing' ),
						'district'        => (string) Hub_Place::ilce( $order, 'billing' ),
						'country'         => 'Türkiye',
						'invoice_note'    => sprintf( 'WooCommerce #%s', $order->get_order_number() ),
					),
					'relationships' => array(
						'contact' => array( 'data' => array( 'id' => $contact, 'type' => 'contacts' ) ),
						'details' => array( 'data' => $details ),
					),
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$invoice = (string) ( $res['body']['data']['id'] ?? '' );
		if ( $res['code'] >= 400 || ! $invoice ) {
			return new WP_Error( 'hub_parasut', self::message( $res['body'] ) );
		}
		$paid = self::pay( $settings, $order, $invoice, $when );
		$note = is_wp_error( $paid ) ? ' ' . $paid->get_error_message() : '';
		$out  = array(
			'invoice_id' => $invoice,
			'contact_id' => $contact,
			'paid'       => ! is_wp_error( $paid ) && $paid,
			'doc_type'   => '',
			'doc_id'     => '',
			'job_id'     => '',
			'pdf'        => '',
			'number'     => (string) ( $res['body']['data']['attributes']['invoice_no'] ?? '' ),
			'message'    => __( 'Paraşüt faturası oluştu.', 'hub-entegrasyon' ) . $note,
		);
		if ( 'yes' === ( $settings['formalize'] ?? 'yes' ) ) {
			$doc = self::formalize( $settings, $order, $invoice, $when );
			if ( is_wp_error( $doc ) ) {
				$out['message'] = $doc->get_error_message();
				return $out;
			}
			$out = array_merge( $out, $doc );
		}
		return $out;
	}

	/**
	 * Finish a pending e-document job and mail the PDF.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function finish( $settings, $order ) {
		$job = (string) $order->get_meta( '_hub_parasut_job' );
		if ( ! $job ) {
			return new WP_Error( 'hub_parasut', __( 'Bekleyen resmileştirme yok.', 'hub-entegrasyon' ) );
		}
		$done = self::wait_job( $settings, $job, 1 );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		if ( 'done' !== $done ) {
			return array( 'pending' => true, 'message' => __( 'Resmileştirme sürüyor.', 'hub-entegrasyon' ) );
		}
		return self::collect_document( $settings, $order, (string) $order->get_meta( '_hub_parasut_invoice' ) );
	}

	/**
	 * Cancel the sales invoice.
	 *
	 * @param array  $settings Settings.
	 * @param string $invoice_id Invoice id.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $invoice_id ) {
		$res = self::call( $settings, 'DELETE', self::company( $settings ) . '/sales_invoices/' . rawurlencode( $invoice_id ) . '/cancel' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] >= 400 ) {
			return new WP_Error( 'hub_parasut', self::message( $res['body'] ) );
		}
		return true;
	}

	/**
	 * e-Fatura inbox or e-Arşiv.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $invoice Invoice id.
	 * @param string   $when Date.
	 * @return array|WP_Error
	 */
	protected static function formalize( $settings, $order, $invoice, $when ) {
		$tax   = self::tax_no( $order, $settings );
		$inbox = self::call( $settings, 'GET', self::company( $settings ) . '/e_invoice_inboxes?filter[vkn]=' . rawurlencode( $tax ) );
		$to    = '';
		if ( ! is_wp_error( $inbox ) && ! empty( $inbox['body']['data'][0]['attributes']['e_invoice_address'] ) ) {
			$to = (string) $inbox['body']['data'][0]['attributes']['e_invoice_address'];
		}
		if ( $to && '11111111111' !== $tax ) {
			$body = array(
				'data' => array(
					'type'          => 'e_invoices',
					'attributes'    => array(
						'scenario' => $settings['scenario'] ? $settings['scenario'] : 'basic',
						'to'       => $to,
					),
					'relationships' => array(
						'invoice' => array( 'data' => array( 'id' => $invoice, 'type' => 'sales_invoices' ) ),
					),
				),
			);
			$path = '/e_invoices';
			$type = 'e_invoices';
		} else {
			$body = array(
				'data' => array(
					'type'          => 'e_archives',
					'attributes'    => array(
						'internet_sale' => array(
							'url'              => home_url( '/' ),
							'payment_type'     => self::pay_type( $order ),
							'payment_platform' => 'WooCommerce',
							'payment_date'     => $when,
						),
					),
					'relationships' => array(
						'sales_invoice' => array( 'data' => array( 'id' => $invoice, 'type' => 'sales_invoices' ) ),
					),
				),
			);
			$path = '/e_archives';
			$type = 'e_archives';
		}
		$res = self::call( $settings, 'POST', self::company( $settings ) . $path, $body );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$job = (string) ( $res['body']['data']['id'] ?? '' );
		if ( $res['code'] >= 400 || ! $job ) {
			return new WP_Error( 'hub_parasut', self::message( $res['body'] ) );
		}
		$state = self::wait_job( $settings, $job, 3 );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		if ( 'done' !== $state ) {
			return array(
				'job_id'  => $job,
				'message' => __( 'Paraşüt faturası oluştu, resmileştirme sürüyor.', 'hub-entegrasyon' ),
			);
		}
		$doc = self::collect_document( $settings, $order, $invoice );
		if ( is_wp_error( $doc ) ) {
			return array( 'job_id' => $job, 'message' => $doc->get_error_message() );
		}
		$doc['job_id'] = '';
		return $doc;
	}

	/**
	 * Read the official document and store its PDF.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $invoice Invoice id.
	 * @return array|WP_Error
	 */
	protected static function collect_document( $settings, $order, $invoice ) {
		$show = self::call( $settings, 'GET', self::company( $settings ) . '/sales_invoices/' . rawurlencode( $invoice ) . '?include=active_e_document' );
		if ( is_wp_error( $show ) ) {
			return $show;
		}
		$rel  = $show['body']['data']['relationships']['active_e_document']['data'] ?? array();
		$type = (string) ( $rel['type'] ?? '' );
		$id   = (string) ( $rel['id'] ?? '' );
		$no   = (string) ( $show['body']['data']['attributes']['invoice_no'] ?? '' );
		$pdf  = '';
		if ( $id && in_array( $type, array( 'e_archives', 'e_invoices', 'e_smms' ), true ) ) {
			$pdf = self::save_pdf( $settings, $order, $type, $id );
		}
		$mailed = '';
		if ( is_string( $pdf ) && $pdf && 'yes' === ( $settings['email_customer'] ?? 'yes' ) ) {
			$mailed = self::mail_pdf( $order, $pdf, $no );
		}
		$label = 'e_invoices' === $type ? __( 'e-Fatura', 'hub-entegrasyon' ) : __( 'e-Arşiv', 'hub-entegrasyon' );
		return array(
			'doc_type' => $type,
			'doc_id'   => $id,
			'number'   => $no,
			'pdf'      => is_string( $pdf ) ? $pdf : '',
			'message'  => $mailed
				? sprintf( __( 'Paraşüt %1$s %2$s oluştu ve PDF müşteriye gönderildi.', 'hub-entegrasyon' ), $label, $no )
				: sprintf( __( 'Paraşüt %1$s %2$s oluştu.', 'hub-entegrasyon' ), $label, $no ),
		);
	}

	/**
	 * Poll a trackable job.
	 *
	 * @param array  $settings Settings.
	 * @param string $job Job id.
	 * @param int    $tries Tries.
	 * @return string|WP_Error
	 */
	protected static function wait_job( $settings, $job, $tries ) {
		$status = 'pending';
		for ( $i = 0; $i < $tries; $i++ ) {
			if ( $i ) {
				sleep( 2 );
			}
			$res = self::call( $settings, 'GET', self::company( $settings ) . '/trackable_jobs/' . rawurlencode( $job ) );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$status = (string) ( $res['body']['data']['attributes']['status'] ?? '' );
			if ( 'error' === $status ) {
				$errors = $res['body']['data']['attributes']['errors'] ?? array();
				$text   = is_array( $errors ) ? implode( ' ', $errors ) : '';
				return new WP_Error( 'hub_parasut', $text ? $text : __( 'Resmileştirme başarısız.', 'hub-entegrasyon' ) );
			}
			if ( 'done' === $status ) {
				return 'done';
			}
		}
		return $status ? $status : 'pending';
	}

	/**
	 * Download the short-lived PDF URL into uploads.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $type Document type.
	 * @param string   $id Document id.
	 * @return string|WP_Error
	 */
	protected static function save_pdf( $settings, $order, $type, $id ) {
		$res = self::call( $settings, 'GET', self::company( $settings ) . '/' . $type . '/' . rawurlencode( $id ) . '/pdf' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 204 === $res['code'] ) {
			return new WP_Error( 'hub_parasut', __( 'PDF henüz hazır değil.', 'hub-entegrasyon' ) );
		}
		$url = (string) ( $res['body']['data']['attributes']['url'] ?? '' );
		if ( ! $url ) {
			return new WP_Error( 'hub_parasut', __( 'PDF adresi yok.', 'hub-entegrasyon' ) );
		}
		$file = wp_remote_get( $url, array( 'timeout' => 45 ) );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$raw = wp_remote_retrieve_body( $file );
		if ( 0 !== strpos( $raw, '%PDF' ) ) {
			return new WP_Error( 'hub_parasut', __( 'PDF indirilemedi.', 'hub-entegrasyon' ) );
		}
		return Hub_Invoice_Row::store_pdf( 'hub-parasut', $order->get_id(), $raw );
	}

	/**
	 * Mail the stored PDF.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $rel Relative path.
	 * @param string   $number Invoice no.
	 * @return bool
	 */
	public static function mail_pdf( $order, $rel, $number ) {
		$email = $order->get_billing_email();
		$upload = wp_upload_dir();
		$path   = trailingslashit( $upload['basedir'] ) . $rel;
		if ( ! $email || ! is_readable( $path ) ) {
			return false;
		}
		return (bool) wp_mail(
			$email,
			sprintf( __( 'Faturanız %s', 'hub-entegrasyon' ), $number ? $number : '#' . $order->get_order_number() ),
			__( 'Faturanız ektedir.', 'hub-entegrasyon' ),
			array(),
			array( $path )
		);
	}

	/**
	 * Record the order total on a cash or bank account.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @param string   $invoice Invoice id.
	 * @param string   $when Date.
	 * @return true|WP_Error
	 */
	protected static function pay( $settings, $order, $invoice, $when ) {
		if ( 'yes' !== ( $settings['record_payment'] ?? 'yes' ) || ! $order->is_paid() ) {
			return false;
		}
		$account = (string) ( $settings['account_id'] ?? '' );
		if ( ! $account ) {
			$list = self::call( $settings, 'GET', self::company( $settings ) . '/accounts' );
			if ( ! is_wp_error( $list ) && ! empty( $list['body']['data'][0]['id'] ) ) {
				$account = (string) $list['body']['data'][0]['id'];
			}
		}
		if ( ! $account ) {
			return false;
		}
		$res = self::call(
			$settings,
			'POST',
			self::company( $settings ) . '/sales_invoices/' . rawurlencode( $invoice ) . '/payments',
			array(
				'data' => array(
					'type'       => 'payments',
					'attributes' => array(
						'account_id'  => (int) $account,
						'date'        => $when,
						'amount'      => (float) $order->get_total(),
						'description' => sprintf( 'WooCommerce #%s', $order->get_order_number() ),
					),
				),
			)
		);
		if ( is_wp_error( $res ) || $res['code'] >= 400 ) {
			return is_wp_error( $res ) ? $res : new WP_Error( 'hub_parasut', self::message( $res['body'] ) );
		}
		return true;
	}

	/**
	 * Find or create the buyer.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @return string|WP_Error
	 */
	protected static function contact( $settings, $order ) {
		$tax   = self::tax_no( $order, $settings );
		$email = (string) $order->get_billing_email();
		$query = ( '11111111111' !== $tax ) ? 'filter[tax_number]=' . rawurlencode( $tax ) : 'filter[email]=' . rawurlencode( $email );
		// Without a tax number and e-mail the filter would match a stranger.
		$found = '11111111111' === $tax && '' === $email ? array() : self::call( $settings, 'GET', self::company( $settings ) . '/contacts?' . $query );
		if ( ! is_wp_error( $found ) && ! empty( $found['body']['data'][0]['id'] ) ) {
			return (string) $found['body']['data'][0]['id'];
		}
		$name = $order->get_billing_company() ? $order->get_billing_company() : $order->get_formatted_billing_full_name();
		$res  = self::call(
			$settings,
			'POST',
			self::company( $settings ) . '/contacts',
			array(
				'data' => array(
					'type'       => 'contacts',
					'attributes' => array(
						'name'         => $name ? $name : 'Alici',
						'email'        => $email,
						'contact_type' => 10 === strlen( $tax ) ? 'company' : 'person',
						'account_type' => 'customer',
						'tax_number'   => $tax,
						'tax_office'   => (string) $order->get_meta( 'tax_office' ),
						'city'         => (string) Hub_Place::il( $order, 'billing' ),
						'district'     => (string) Hub_Place::ilce( $order, 'billing' ),
						'address'      => self::address( $order ),
						'phone'        => (string) $order->get_billing_phone(),
						'country'      => 'Türkiye',
					),
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id = (string) ( $res['body']['data']['id'] ?? '' );
		if ( $res['code'] >= 400 || ! $id ) {
			return new WP_Error( 'hub_parasut', self::message( $res['body'] ) );
		}
		return $id;
	}

	/**
	 * Invoice lines.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	protected static function details( $settings, $order ) {
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';
		$rows = array();
		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			$product = $item->get_product();
			$code    = ( $product && $product->get_sku() ) ? $product->get_sku() : 'WC' . ( $product ? $product->get_id() : $item->get_id() );
			$rate    = Hub_UBL::vat_percent( $item );
			$pid     = self::product( $settings, $code, $item->get_name(), $rate, self::unit( $item ) );
			if ( is_wp_error( $pid ) ) {
				return $pid;
			}
			$rows[] = self::line( $pid, $item->get_name(), (float) $item->get_quantity(), self::unit( $item ), $rate, self::discount( (float) $item->get_subtotal(), (float) $item->get_total() ) );
		}
		$ship = (float) $order->get_shipping_total();
		if ( $ship > 0 ) {
			$ship_item = null;
			foreach ( $order->get_items( 'shipping' ) as $one ) {
				$ship_item = $one;
				break;
			}
			$ship_rate = $ship_item ? Hub_UBL::vat_percent( $ship_item ) : 0;
			$pid = self::product( $settings, 'KARGO', __( 'Kargo', 'hub-entegrasyon' ), $ship_rate, $ship );
			if ( is_wp_error( $pid ) ) {
				return $pid;
			}
			$rows[] = self::line( $pid, __( 'Kargo', 'hub-entegrasyon' ), 1, $ship, $ship_rate, 0 );
		}
		if ( ! $rows ) {
			return new WP_Error( 'hub_parasut', __( 'Fatura satırı yok.', 'hub-entegrasyon' ) );
		}
		return $rows;
	}

	/**
	 * One detail row.
	 *
	 * @param string $product Product id.
	 * @param string $name Name.
	 * @param float  $qty Qty.
	 * @param float  $unit Unit price.
	 * @param float  $rate VAT.
	 * @param float  $discount Discount percent.
	 * @return array
	 */
	protected static function line( $product, $name, $qty, $unit, $rate, $discount ) {
		return array(
			'type'          => 'sales_invoice_details',
			'attributes'    => array(
				'quantity'       => $qty > 0 ? $qty : 1,
				'unit_price'     => round( $unit, 4 ),
				'vat_rate'       => $rate,
				'discount_type'  => 'percentage',
				'discount_value' => $discount,
				'description'    => $name,
			),
			'relationships' => array(
				'product' => array( 'data' => array( 'id' => $product, 'type' => 'products' ) ),
			),
		);
	}

	/**
	 * Find or create a product by code.
	 *
	 * @param array  $settings Settings.
	 * @param string $code Code.
	 * @param string $name Name.
	 * @param float  $rate VAT.
	 * @param float  $price Price.
	 * @return string|WP_Error
	 */
	protected static function product( $settings, $code, $name, $rate, $price ) {
		$found = self::call( $settings, 'GET', self::company( $settings ) . '/products?filter[code]=' . rawurlencode( $code ) );
		if ( ! is_wp_error( $found ) && ! empty( $found['body']['data'][0]['id'] ) ) {
			return (string) $found['body']['data'][0]['id'];
		}
		$res = self::call(
			$settings,
			'POST',
			self::company( $settings ) . '/products',
			array(
				'data' => array(
					'type'       => 'products',
					'attributes' => array(
						'code'               => $code,
						'name'               => $name,
						'vat_rate'           => $rate,
						'unit'               => 'Adet',
						'list_price'         => round( $price, 2 ),
						'currency'           => 'TRL',
						'inventory_tracking' => false,
					),
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id = (string) ( $res['body']['data']['id'] ?? '' );
		if ( $res['code'] >= 400 || ! $id ) {
			return new WP_Error( 'hub_parasut', self::message( $res['body'] ) );
		}
		return $id;
	}

	/**
	 * Authenticated JSON call. Refreshes the token once on 401.
	 *
	 * @param array      $settings Settings.
	 * @param string     $method Method.
	 * @param string     $url URL.
	 * @param array|null $body Body.
	 * @param bool       $retry Retry flag.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $method, $url, $body = null, $retry = true ) {
		$token = self::token( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 401 === $code && $retry ) {
			delete_transient( self::token_key( $settings ) );
			return self::call( $settings, $method, $url, $body, false );
		}
		return array(
			'code' => $code,
			'body' => is_array( $json ) ? $json : array(),
		);
	}

	/**
	 * Access token.
	 *
	 * @param array $settings Settings.
	 * @return string|WP_Error
	 */
	protected static function token( $settings ) {
		$key = self::token_key( $settings );
		$hit = get_transient( $key );
		if ( is_string( $hit ) && $hit ) {
			return $hit;
		}
		$refresh = get_transient( $key . '_refresh' );
		$body    = $refresh
			? array(
				'grant_type'    => 'refresh_token',
				'client_id'     => $settings['client_id'],
				'client_secret' => $settings['client_secret'],
				'refresh_token' => $refresh,
			)
			: array(
				'grant_type'    => 'password',
				'client_id'     => $settings['client_id'],
				'client_secret' => $settings['client_secret'],
				'username'      => $settings['username'],
				'password'      => $settings['password'],
				'redirect_uri'  => 'urn:ietf:wg:oauth:2.0:oob',
			);
		$res = wp_remote_post( self::TOKEN, array( 'timeout' => 30, 'body' => $body ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $json['access_token'] ) ) {
			delete_transient( $key . '_refresh' );
			$err = is_array( $json ) ? (string) ( $json['error_description'] ?? $json['error'] ?? '' ) : '';
			return new WP_Error( 'hub_parasut', $err ? $err : __( 'Paraşüt oturumu açılmadı.', 'hub-entegrasyon' ) );
		}
		set_transient( $key, $json['access_token'], 100 * MINUTE_IN_SECONDS );
		if ( ! empty( $json['refresh_token'] ) ) {
			set_transient( $key . '_refresh', $json['refresh_token'], 14 * DAY_IN_SECONDS );
		}
		return $json['access_token'];
	}

	/**
	 * Company base.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function company( $settings ) {
		return self::API . '/' . rawurlencode( (string) $settings['company_id'] );
	}

	/**
	 * Cache key.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function token_key( $settings ) {
		return 'hub_parasut_' . md5( ( $settings['client_id'] ?? '' ) . '|' . ( $settings['username'] ?? '' ) . '|' . ( $settings['company_id'] ?? '' ) );
	}

	/**
	 * 10 or 11 digit tax id, otherwise a person placeholder.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @return string
	 */
	protected static function tax_no( $order, $settings ) {
		$meta = preg_replace( '/\D+/', '', (string) $order->get_meta( $settings['vkn_meta'] ? $settings['vkn_meta'] : 'vat_number' ) );
		if ( 10 === strlen( $meta ) || 11 === strlen( $meta ) ) {
			return $meta;
		}
		return '11111111111';
	}

	/**
	 * Billing address.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function address( $order ) {
		$parts = array_filter( array( $order->get_billing_address_1(), $order->get_billing_address_2(), Hub_Place::il( $order, 'billing' ) ) );
		$text  = trim( implode( ' ', $parts ) );
		return $text ? $text : 'Adres';
	}

	/**
	 * Paraşüt currency.
	 *
	 * @param string $code Woo code.
	 * @return string
	 */
	protected static function currency( $code ) {
		$map = array( 'TRY' => 'TRL', 'USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP' );
		return isset( $map[ $code ] ) ? $map[ $code ] : 'TRL';
	}

	/**
	 * Internet sale payment type.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function pay_type( $order ) {
		$method = $order->get_payment_method();
		if ( 'cod' === $method ) {
			return 'KAPIDAODEME';
		}
		if ( 'bacs' === $method ) {
			return 'EFT/HAVALE';
		}
		return 'KREDIKARTI/BANKAKARTI';
	}

	/**
	 * Ex-tax unit price.
	 *
	 * @param WC_Order_Item_Product $item Item.
	 * @return float
	 */
	protected static function unit( $item ) {
		$qty = (float) $item->get_quantity();
		$net = (float) $item->get_subtotal();
		return $qty > 0 ? $net / $qty : $net;
	}

	/**
	 * Discount percent.
	 *
	 * @param float $gross Gross.
	 * @param float $net Net.
	 * @return float
	 */
	protected static function discount( $gross, $net ) {
		if ( $gross <= 0 || $net >= $gross ) {
			return 0;
		}
		return round( ( ( $gross - $net ) / $gross ) * 100, 2 );
	}

	/**
	 * Error text.
	 *
	 * @param array $body Body.
	 * @return string
	 */
	protected static function message( $body ) {
		if ( ! empty( $body['errors'][0]['detail'] ) ) {
			return (string) $body['errors'][0]['detail'];
		}
		if ( ! empty( $body['errors'][0]['title'] ) ) {
			return (string) $body['errors'][0]['title'];
		}
		return __( 'Paraşüt isteği başarısız.', 'hub-entegrasyon' );
	}
}
