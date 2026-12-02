<?php
/**
 * VakıfBank 3D GET724 gateway.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	return;
}

/**
 * Class Hub_Gateway_Vakifbank
 */
class Hub_Gateway_Vakifbank extends WC_Payment_Gateway {

	const MPI_LIVE  = 'https://3dsecure.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx';
	const MPI_TEST  = 'https://3dsecuretest.vakifbank.com.tr:4443/MPIAPI/MPI_Enrollment.aspx';
	const VPOS_LIVE = 'https://onlineodeme.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx';
	const VPOS_TEST = 'https://onlineodemetest.vakifbank.com.tr:4443/VposService/v3/Vposreq.aspx';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'hub_vakifbank';
		$this->method_title       = __( 'VakıfBank Sanal POS', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — VakıfBank 3D Secure.', 'hub-entegrasyon' );
		$this->has_fields         = true;
		$this->supports           = array( 'products' );

		$s                 = Hub_Settings::get( 'vakifbank' );
		$this->enabled     = Hub_Settings::is_enabled( 'vakifbank' ) ? 'yes' : 'no';
		$this->title       = $s['title'] ?: __( 'Kredi kartı (VakıfBank)', 'hub-entegrasyon' );
		$this->description = $s['description'] ?: '';
		$this->icon        = Hub_Assets::logo_url( 'vakifbank', 'vakifbank.jpg' );

		add_action( 'woocommerce_api_hub_vakifbank', array( $this, 'handle_return' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );
	}

	/**
	 * Admin.
	 */
	public function admin_options() {
		echo '<h2>' . esc_html( $this->method_title ) . '</h2>';
		echo '<p>' . esc_html__( 'Ayarlar Entegrasyon Merkezi panelinden yönetilir.', 'hub-entegrasyon' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=hub-entegrasyon' ) ) . '">' . esc_html__( 'Panele git', 'hub-entegrasyon' ) . '</a></p>';
	}

	/**
	 * Card fields.
	 */
	public function payment_fields() {
		if ( $this->description ) {
			echo '<p>' . wp_kses_post( $this->description ) . '</p>';
		}
		echo '<fieldset class="hub-card-fields">';
		echo '<p class="form-row form-row-wide"><label>' . esc_html__( 'Kart numarası', 'hub-entegrasyon' ) . '</label>';
		echo '<input type="text" name="hub_vb_pan" maxlength="19" autocomplete="cc-number" /></p>';
		echo '<p class="form-row form-row-first"><label>' . esc_html__( 'SKT (AAYY)', 'hub-entegrasyon' ) . '</label>';
		echo '<input type="text" name="hub_vb_expiry" maxlength="4" autocomplete="cc-exp" /></p>';
		echo '<p class="form-row form-row-last"><label>' . esc_html__( 'CVV', 'hub-entegrasyon' ) . '</label>';
		echo '<input type="text" name="hub_vb_cvv" maxlength="4" autocomplete="cc-csc" /></p>';
		echo '</fieldset>';
	}

	/**
	 * Start 3D enrollment.
	 *
	 * @param int $order_id Order id.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$s     = Hub_Settings::get( 'vakifbank' );

		$pan    = preg_replace( '/\D+/', '', (string) wp_unslash( $_POST['hub_vb_pan'] ?? '' ) ); // phpcs:ignore
		$expiry = preg_replace( '/\D+/', '', (string) wp_unslash( $_POST['hub_vb_expiry'] ?? '' ) ); // phpcs:ignore
		$cvv    = preg_replace( '/\D+/', '', (string) wp_unslash( $_POST['hub_vb_cvv'] ?? '' ) ); // phpcs:ignore
		$month  = (int) substr( $expiry, 0, 2 );

		if ( strlen( $pan ) < 15 || strlen( $pan ) > 19 || 4 !== strlen( $expiry ) || $month < 1 || $month > 12 || strlen( $cvv ) < 3 || strlen( $cvv ) > 4 ) {
			wc_add_notice( __( 'Kart bilgilerini kontrol edin.', 'hub-entegrasyon' ), 'error' );
			return array( 'result' => 'fail' );
		}
		if ( ! Hub_Pay_Guard::supports( 'vakifbank', $order->get_currency() ) ) {
			wc_add_notice( __( 'Bu para birimi desteklenmiyor.', 'hub-entegrasyon' ), 'error' );
			return array( 'result' => 'fail' );
		}

		$brand = self::brand( $pan );
		if ( ! $brand ) {
			wc_add_notice( __( 'Bu kart türü desteklenmiyor. Visa, Mastercard veya Troy kullanın.', 'hub-entegrasyon' ), 'error' );
			return array( 'result' => 'fail' );
		}

		$yy  = substr( $expiry, 2, 2 );
		$mm  = substr( $expiry, 0, 2 );
		$req = bin2hex( random_bytes( 16 ) );
		if ( ! $this->hold_card( $req, array( 'pan' => $pan, 'exp' => '20' . $yy . $mm, 'cvv' => $cvv, 'brand' => $brand ) ) ) {
			wc_add_notice( __( 'Sunucuda şifreleme (OpenSSL) kapalı olduğu için ödeme alınamıyor.', 'hub-entegrasyon' ), 'error' );
			return array( 'result' => 'fail' );
		}

		$amt = number_format( (float) $order->get_total(), 2, '.', '' );
		$order->update_meta_data( '_hub_vb_enroll_id', $req );
		$order->update_meta_data( '_hub_vb_amount', $amt );
		$order->save();

		$mpi = ! empty( $s['mpi_url'] ) ? $s['mpi_url'] : ( 'live' === ( $s['environment'] ?? 'test' ) ? self::MPI_LIVE : self::MPI_TEST );
		$ok  = WC()->api_request_url( 'hub_vakifbank' );

		$response = wp_remote_post(
			$mpi,
			array(
				'timeout' => 30,
				'body'    => array(
					'MerchantId'                => $s['merchant_id'],
					'MerchantPassword'          => $s['merchant_password'],
					'VerifyEnrollmentRequestId' => $req,
					'Pan'                       => $pan,
					'ExpiryDate'                => $yy . $mm,
					'PurchaseAmount'            => $amt,
					'Currency'                  => '949',
					'BrandName'                 => $brand,
					'SuccessUrl'                => $ok,
					'FailureUrl'                => $ok,
					'SessionInfo'               => (string) $order_id,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$this->take_card( $req );
			wc_add_notice( $response->get_error_message(), 'error' );
			return array( 'result' => 'fail' );
		}

		libxml_use_internal_errors( true );
		$doc = simplexml_load_string( wp_remote_retrieve_body( $response ) );
		$ver = $doc && isset( $doc->Message->VERes ) ? $doc->Message->VERes : null;
		if ( ! $ver || 'Y' !== (string) $ver->Status ) {
			$this->take_card( $req );
			$code = $doc ? (string) $doc->MessageErrorCode : '';
			Hub_Logger::add( 'vakifbank', 'error', sprintf( __( 'Sipariş #%1$s 3D kaydı reddedildi. Kod: %2$s', 'hub-entegrasyon' ), $order_id, sanitize_text_field( $code ) ) );
			wc_add_notice( __( 'Kartınız 3D Secure doğrulamasına uygun değil.', 'hub-entegrasyon' ), 'error' );
			return array( 'result' => 'fail' );
		}

		$order->update_meta_data(
			'_hub_vb_acs',
			array(
				'acs'  => (string) $ver->ACSUrl,
				'pa'   => (string) $ver->PaReq,
				'md'   => (string) $ver->MD,
				'term' => (string) $ver->TermUrl,
			)
		);
		$order->save();

		return array(
			'result'   => 'success',
			'redirect' => $order->get_checkout_payment_url( true ),
		);
	}

	/**
	 * ACS auto-submit.
	 *
	 * @param int $order_id Order id.
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );
		$data  = $order ? $order->get_meta( '_hub_vb_acs' ) : '';
		if ( ! is_array( $data ) || empty( $data['acs'] ) ) {
			echo '<p>' . esc_html__( '3D Secure oturumu bulunamadı. Ödemeyi yeniden deneyin.', 'hub-entegrasyon' ) . '</p>';
			return;
		}
		$order->delete_meta_data( '_hub_vb_acs' );
		$order->save();
		echo '<p>' . esc_html__( 'Banka 3D doğrulama sayfasına yönlendiriliyorsunuz…', 'hub-entegrasyon' ) . '</p>';
		echo '<form id="hub-vb-acs" method="post" action="' . esc_url( $data['acs'] ) . '">';
		echo '<input type="hidden" name="PaReq" value="' . esc_attr( $data['pa'] ) . '" />';
		echo '<input type="hidden" name="TermUrl" value="' . esc_attr( $data['term'] ) . '" />';
		echo '<input type="hidden" name="MD" value="' . esc_attr( $data['md'] ) . '" />';
		echo '</form><script>document.getElementById("hub-vb-acs").submit();</script>';
	}

	/**
	 * Bank brand code. Amex is not part of the MPI enrollment list.
	 *
	 * @param string $pan Card number.
	 * @return string
	 */
	public static function brand( $pan ) {
		if ( 0 === strpos( $pan, '4' ) ) {
			return '100';
		}
		if ( 0 === strpos( $pan, '9792' ) || 0 === strpos( $pan, '65' ) ) {
			return '300';
		}
		return in_array( $pan[0], array( '2', '5', '6' ), true ) ? '200' : '';
	}

	/**
	 * Encryption key for the short-lived card store.
	 *
	 * @return string
	 */
	protected function card_key() {
		return hash( 'sha256', 'hub-vb|' . wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true );
	}

	/**
	 * Keep card data encrypted for at most 15 minutes, outside the order.
	 *
	 * @param string $req  Enrollment id.
	 * @param array  $card Card.
	 * @return bool
	 */
	protected function hold_card( $req, $card ) {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return false;
		}
		$iv  = random_bytes( 12 );
		$tag = '';
		$raw = openssl_encrypt( wp_json_encode( $card ), 'aes-256-gcm', $this->card_key(), OPENSSL_RAW_DATA, $iv, $tag, $req );
		if ( false === $raw ) {
			return false;
		}
		return set_transient( 'hub_vb_' . $req, base64_encode( $iv . $tag . $raw ), 15 * MINUTE_IN_SECONDS ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Read and delete the card. Only the first caller gets it, so one 3D session is charged once.
	 *
	 * @param string $req Enrollment id.
	 * @return array|null
	 */
	protected function take_card( $req ) {
		$key = 'hub_vb_' . $req;
		$raw = get_transient( $key );
		if ( ! is_string( $raw ) || ! delete_transient( $key ) ) {
			return null;
		}
		$raw = (string) base64_decode( $raw, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( strlen( $raw ) < 29 ) {
			return null;
		}
		$json = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $this->card_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), $req );
		$card = is_string( $json ) ? json_decode( $json, true ) : null;
		return is_array( $card ) ? $card : null;
	}

	/**
	 * ACS return + VPOS sale.
	 */
	public function handle_return() {
		$s      = Hub_Pay_Guard::settings_or_die( 'vakifbank', array( 'merchant_password' ) );
		$posted = array();
		foreach ( wp_unslash( $_POST ) as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( is_scalar( $value ) ) {
				$posted[ strtolower( (string) $key ) ] = trim( (string) $value );
			}
		}

		$req   = $posted['verifyenrollmentrequestid'] ?? '';
		$order = Hub_Pay_Guard::find( '_hub_vb_enroll_id', $req, $this->id );
		if ( ! $order || (string) $order->get_id() !== ( $posted['sessioninfo'] ?? '' ) ) {
			Hub_Pay_Guard::back( __( 'Sipariş eşleştirilemedi.', 'hub-entegrasyon' ) );
		}
		if ( $order->is_paid() ) {
			Hub_Pay_Guard::already_paid( $order );
		}

		$card   = $this->take_card( $req );
		$status = strtoupper( $posted['status'] ?? '' );
		if ( ! $card ) {
			Hub_Pay_Guard::back( __( '3D Secure oturumunun süresi doldu. Ödemeyi yeniden deneyin.', 'hub-entegrasyon' ), $order );
		}
		if ( ! in_array( $status, array( 'Y', 'A' ), true ) ) {
			Hub_Pay_Guard::back( __( '3D Secure doğrulaması tamamlanmadı.', 'hub-entegrasyon' ), $order );
		}

		$amt = number_format( (float) $order->get_total(), 2, '.', '' );
		if ( $amt !== (string) $order->get_meta( '_hub_vb_amount' ) ) {
			Hub_Pay_Guard::back( __( 'Sipariş tutarı değişti. Ödemeyi yeniden başlatın.', 'hub-entegrasyon' ), $order );
		}

		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
		$vpos = ! empty( $s['vpos_url'] ) ? $s['vpos_url'] : ( 'live' === ( $s['environment'] ?? 'test' ) ? self::VPOS_LIVE : self::VPOS_TEST );
		$txn  = bin2hex( random_bytes( 16 ) );
		$xml  = self::sale_xml(
			array(
				'MerchantId'              => $s['merchant_id'],
				'Password'                => $s['merchant_password'],
				'TerminalNo'              => $s['terminal_no'],
				'Pan'                     => $card['pan'],
				'Expiry'                  => $card['exp'],
				'CurrencyAmount'          => $amt,
				'CurrencyCode'            => '949',
				'TransactionType'         => 'Sale',
				'TransactionId'           => $txn,
				'Cvv'                     => $card['cvv'],
				'ECI'                     => $posted['eci'] ?? '',
				'CAVV'                    => $posted['cavv'] ?? '',
				'MpiTransactionId'        => $req,
				'OrderId'                 => 'WC' . $order->get_id(),
				'ClientIp'                => $ip,
				'TransactionDeviceSource' => '0',
			)
		);

		$response = wp_remote_post(
			$vpos,
			array(
				'timeout' => 60,
				'body'    => array( 'prmstr' => $xml ),
			)
		);
		unset( $card, $xml );

		if ( is_wp_error( $response ) ) {
			// The bank may have charged the card although the answer was lost.
			$order->update_status(
				'on-hold',
				sprintf(
					/* translators: 1: error, 2: transaction id */
					__( 'VakıfBank yanıtı alınamadı (%1$s). Banka panelinden %2$s numaralı işlemi kontrol edin.', 'hub-entegrasyon' ),
					$response->get_error_message(),
					$txn
				)
			);
			Hub_Logger::add( 'vakifbank', 'error', sprintf( __( 'Sipariş #%s için banka yanıtı alınamadı, beklemeye alındı.', 'hub-entegrasyon' ), $order->get_id() ) );
			Hub_Pay_Guard::back( __( 'Ödeme sonucu bankadan alınamadı. Tekrar denemeden önce mağazayla iletişime geçin.', 'hub-entegrasyon' ) );
		}

		libxml_use_internal_errors( true );
		$doc  = simplexml_load_string( wp_remote_retrieve_body( $response ) );
		$code = $doc ? (string) $doc->ResultCode : '';
		if ( '0000' === $code ) {
			$bank_txn = (string) $doc->TransactionId;
			$order->update_meta_data( '_hub_vb_txn', $bank_txn ? $bank_txn : $txn );
			$order->add_order_note( __( 'VakıfBank 3D ödemesi başarılı.', 'hub-entegrasyon' ) );
			Hub_Pay_Guard::complete( $order, $bank_txn ? $bank_txn : $txn );
			Hub_Logger::add( 'vakifbank', 'success', sprintf( __( 'Sipariş #%s ödendi.', 'hub-entegrasyon' ), $order->get_id() ) );
			wp_safe_redirect( $this->get_return_url( $order ) );
			exit;
		}

		$detail = $doc ? sanitize_text_field( $code . ' ' . (string) $doc->ResultDetail ) : '';
		$order->update_status( 'failed', trim( __( 'VakıfBank satış reddedildi.', 'hub-entegrasyon' ) . ' ' . $detail ) );
		Hub_Logger::add( 'vakifbank', 'error', sprintf( __( 'Sipariş #%s satış başarısız.', 'hub-entegrasyon' ), $order->get_id() ) );
		Hub_Pay_Guard::back( __( 'Ödeme alınamadı.', 'hub-entegrasyon' ) );
	}

	/**
	 * VPOS request body. Empty nodes are left out.
	 *
	 * @param array $nodes Nodes.
	 * @return string
	 */
	public static function sale_xml( $nodes ) {
		$xml = '<?xml version="1.0" encoding="utf-8"?><VposRequest>';
		foreach ( $nodes as $tag => $value ) {
			if ( '' === (string) $value ) {
				continue;
			}
			$xml .= '<' . $tag . '>' . htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</' . $tag . '>';
		}
		return $xml . '</VposRequest>';
	}
}
