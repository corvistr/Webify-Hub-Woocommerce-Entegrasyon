<?php
/**
 * GİB e-Arşiv Portal client (mlevent/fatura ile aynı servis).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Gib_Earsiv
 */
class Hub_API_Gib_Earsiv {

	const PROD = 'https://earsivportal.efatura.gov.tr';
	const TEST = 'https://earsivportaltest.efatura.gov.tr';

	/**
	 * Login + profil sorgusu.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		$hint = '';
		if ( 'live' !== ( $settings['environment'] ?? 'test' ) && 'yes' === ( $settings['auto_test_user'] ?? 'no' ) ) {
			$tmp = self::test_user();
			if ( is_wp_error( $tmp ) ) {
				return $tmp;
			}
			$settings['username']        = $tmp['username'];
			$settings['password']        = $tmp['password'];
			$settings['auto_test_user']  = 'no';
			$hint = ' ' . sprintf( __( 'Test kullanıcı kodu: %s (parola: 1)', 'hub-entegrasyon' ), $tmp['username'] );
		}

		$token = self::login( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$user = self::dispatch( $settings, $token, 'EARSIV_PORTAL_KULLANICI_BILGILERI_GETIR', 'RG_KULLANICI' );
		self::logout( $settings, $token );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		$name = is_array( $user ) ? ( $user['unvan'] ?? $user['adi'] ?? __( 'oturum açıldı', 'hub-entegrasyon' ) ) : __( 'oturum açıldı', 'hub-entegrasyon' );
		return array( 'message' => sprintf( __( 'GİB e-Arşiv bağlantısı başarılı: %s', 'hub-entegrasyon' ), $name ) . $hint );
	}

	/**
	 * Create sales draft from WooCommerce order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @return array|WP_Error
	 */
	public static function create_draft_for_order( $order, $settings ) {
		$token = self::login( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$payload = self::invoice_payload( $order, $settings );
		$res     = self::dispatch( $settings, $token, 'EARSIV_PORTAL_FATURA_OLUSTUR', 'RG_BASITFATURA', $payload );
		if ( is_wp_error( $res ) ) {
			self::logout( $settings, $token );
			return $res;
		}

		$ok = is_string( $res ) ? $res : wp_json_encode( $res );
		if ( false === stripos( (string) $ok, 'başarıyla' ) && false === stripos( (string) $ok, 'basariyla' ) ) {
			self::logout( $settings, $token );
			return new WP_Error( 'hub_gib', is_string( $res ) ? $res : __( 'Taslak oluşturulamadı.', 'hub-entegrasyon' ) );
		}

		$uuid = $payload['faturaUuid'];
		self::logout( $settings, $token );

		return array(
			'uuid'    => $uuid,
			'message' => sprintf( __( 'GİB e-Arşiv taslak kaydedildi. ETTN: %s', 'hub-entegrasyon' ), $uuid ),
		);
	}

	/**
	 * Send the portal SMS and return the operation id.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function start_sms( $settings ) {
		if ( 'live' !== ( $settings['environment'] ?? 'test' ) ) {
			return new WP_Error( 'hub_gib_sms', __( 'SMS imzası test hesabında çalışmaz. Canlı kullanıcı kodu gerekir.', 'hub-entegrasyon' ) );
		}
		$token = self::login( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$phone = self::dispatch( $settings, $token, 'EARSIV_PORTAL_TELEFONNO_SORGULA', 'RG_BASITTASLAKLAR' );
		$gsm   = is_array( $phone ) && ! empty( $phone['telefon'] ) ? (string) $phone['telefon'] : '';
		if ( '' === $gsm ) {
			self::logout( $settings, $token );
			return new WP_Error( 'hub_gib_sms', __( 'Portalda kayıtlı cep telefonu yok.', 'hub-entegrasyon' ) );
		}
		$sent = self::dispatch(
			$settings,
			$token,
			'EARSIV_PORTAL_SMSSIFRE_GONDER',
			'RG_SMSONAY',
			array(
				'CEPTEL'  => $gsm,
				'KCEPTEL' => false,
				'TIP'     => '',
			)
		);
		self::logout( $settings, $token );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		$oid = is_array( $sent ) && ! empty( $sent['oid'] ) ? (string) $sent['oid'] : '';
		if ( '' === $oid ) {
			return new WP_Error( 'hub_gib_sms', __( 'SMS işlem kimliği dönmedi.', 'hub-entegrasyon' ) );
		}
		return array(
			'oid'   => $oid,
			'phone' => $gsm,
		);
	}

	/**
	 * Sign the draft with the SMS code. This issues the invoice.
	 *
	 * @param array  $settings Settings.
	 * @param string $code     SMS code.
	 * @param string $oid      Operation id.
	 * @param string $uuid     Draft ETTN.
	 * @return true|WP_Error
	 */
	public static function sign_sms( $settings, $code, $oid, $uuid ) {
		if ( 'live' !== ( $settings['environment'] ?? 'test' ) ) {
			return new WP_Error( 'hub_gib_sms', __( 'SMS imzası test hesabında çalışmaz. Canlı kullanıcı kodu gerekir.', 'hub-entegrasyon' ) );
		}
		$code = preg_replace( '/\D+/', '', (string) $code );
		if ( '' === $code || '' === $oid || '' === $uuid ) {
			return new WP_Error( 'hub_gib_sms', __( 'SMS kodu, işlem kimliği ve ETTN gerekli.', 'hub-entegrasyon' ) );
		}
		$token = self::login( $settings );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$res = self::dispatch(
			$settings,
			$token,
			'0lhozfib5410mp',
			'RG_SMSONAY',
			array(
				'DATA'  => array(
					array(
						'belgeTuru' => 'FATURA',
						'ettn'      => $uuid,
					),
				),
				'SIFRE' => $code,
				'OID'   => $oid,
				'OPR'   => 1,
			)
		);
		self::logout( $settings, $token );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$ok = is_array( $res ) && isset( $res['sonuc'] ) ? (string) $res['sonuc'] : '';
		if ( '1' !== $ok ) {
			return new WP_Error( 'hub_gib_sms', __( 'SMS kodu kabul edilmedi.', 'hub-entegrasyon' ) );
		}
		return true;
	}

	/**
	 * Login, return token.
	 *
	 * @param array $settings Settings.
	 * @return string|WP_Error
	 */
	public static function login( $settings ) {
		$test = 'live' !== ( $settings['environment'] ?? 'test' );
		$user = $settings['username'] ?? '';
		$pass = $settings['password'] ?? '';

		if ( $test && 'yes' === ( $settings['auto_test_user'] ?? 'no' ) ) {
			$tmp = self::test_user();
			if ( is_wp_error( $tmp ) ) {
				return $tmp;
			}
			$user = $tmp['username'];
			$pass = $tmp['password'];
		}

		if ( ! $user || ! $pass ) {
			return new WP_Error( 'hub_cfg', __( 'GİB kullanıcı kodu ve parola gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}

		$json = self::post(
			self::base( $settings ) . '/earsiv-services/assos-login',
			array(
				'assoscmd' => $test ? 'login' : 'anologin',
				'userid'   => $user,
				'sifre'    => $pass,
				'sifre2'   => $pass,
				'parola'   => $pass,
			)
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		if ( empty( $json['token'] ) ) {
			$err = $json['error'] ?? $json['messages'] ?? __( 'GİB girişi başarısız.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_gib', is_array( $err ) ? wp_json_encode( $err ) : (string) $err );
		}
		return $json['token'];
	}

	/**
	 * Logout.
	 *
	 * @param array  $settings Settings.
	 * @param string $token Token.
	 */
	public static function logout( $settings, $token ) {
		self::post(
			self::base( $settings ) . '/earsiv-services/assos-login',
			array(
				'assoscmd' => 'logout',
				'token'    => $token,
			)
		);
	}

	/**
	 * Dispatch command.
	 *
	 * @param array  $settings Settings.
	 * @param string $token Token.
	 * @param string $cmd Command.
	 * @param string $page Page.
	 * @param array  $payload JSON payload.
	 * @return mixed|WP_Error
	 */
	public static function dispatch( $settings, $token, $cmd, $page, $payload = array() ) {
		$json = self::post(
			self::base( $settings ) . '/earsiv-services/dispatch',
			array(
				'callid'   => wp_generate_uuid4(),
				'token'    => $token,
				'cmd'      => $cmd,
				'pageName' => $page,
				'jp'       => wp_json_encode( $payload ? $payload : new stdClass() ),
			)
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		if ( ! empty( $json['error'] ) || ! empty( $json['data']['hata'] ) ) {
			$err = $json['data']['hata'] ?? $json['error'] ?? __( 'GİB hatası.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_gib', is_array( $err ) ? wp_json_encode( $err ) : (string) $err );
		}
		return $json['data'] ?? $json;
	}

	/**
	 * Test userid from GİB.
	 *
	 * @return array|WP_Error
	 */
	public static function test_user() {
		$json = self::post(
			self::TEST . '/earsiv-services/esign',
			array(
				'assoscmd' => 'kullaniciOner',
				'rtype'    => 'json',
			)
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		if ( empty( $json['userid'] ) ) {
			return new WP_Error( 'hub_gib', __( 'Şu anda sistemdeki tüm test hesapları kullanılıyor.', 'hub-entegrasyon' ) );
		}
		return array(
			'username' => $json['userid'],
			'password' => '1',
		);
	}

	/**
	 * Invoice JSON (createInvoiceWithoutModel.php alan adları).
	 *
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @return array
	 */
	public static function invoice_payload( $order, $settings ) {
		$uuid  = wp_generate_uuid4();
		$date  = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'd/m/Y' ) : gmdate( 'd/m/Y' );
		$time  = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'H:i:s' ) : gmdate( 'H:i:s' );
		$vkn   = self::buyer_vkn( $order, $settings );
		$first = $order->get_billing_first_name() ?: 'Musteri';
		$last  = $order->get_billing_last_name() ?: '-';
		$city  = Hub_Place::il( $order, 'billing' ) ?: '-';
		$town  = Hub_Place::ilce( $order, 'billing' ) ?: $city;
		$addr  = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';

		$lines   = array();
		$matrah  = 0.0;
		$kdv_sum = 0.0;
		$gross   = 0.0;

		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			$qty  = max( 1, (float) $item->get_quantity() );
			$net  = (float) $item->get_total();
			$tax  = (float) $item->get_total_tax();
			$unit = $qty > 0 ? $net / $qty : $net;
			$rate = Hub_UBL::vat_percent( $item );
			$matrah  += $net;
			$kdv_sum += $tax;
			$gross   += $net;
			$lines[]  = array(
				'malHizmet'        => wp_strip_all_tags( $item->get_name() ),
				'miktar'           => $qty,
				'birim'            => 'C62',
				'birimFiyat'       => round( $unit, 2 ),
				'fiyat'            => round( $net, 2 ),
				'iskontoArttm'     => 'İskonto',
				'iskontoOrani'     => 0,
				'iskontoTutari'    => 0,
				'iskontoNedeni'    => '',
				'malHizmetTutari'  => round( $net, 2 ),
				'kdvOrani'         => $rate,
				'kdvTutari'        => round( $tax, 2 ),
				'vergininKdvTutari'=> 0,
				'ozelMatrahTutari' => 0,
			);
		}

		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$net = (float) $ship->get_total();
			if ( $net <= 0 ) {
				continue;
			}
			$tax  = (float) $ship->get_total_tax();
			$rate = Hub_UBL::vat_percent( $ship );
			$matrah  += $net;
			$kdv_sum += $tax;
			$gross   += $net;
			$lines[]  = array(
				'malHizmet'        => $ship->get_name() ?: __( 'Kargo', 'hub-entegrasyon' ),
				'miktar'           => 1,
				'birim'            => 'C62',
				'birimFiyat'       => round( $net, 2 ),
				'fiyat'            => round( $net, 2 ),
				'iskontoArttm'     => 'İskonto',
				'iskontoOrani'     => 0,
				'iskontoTutari'    => 0,
				'iskontoNedeni'    => '',
				'malHizmetTutari'  => round( $net, 2 ),
				'kdvOrani'         => $rate,
				'kdvTutari'        => round( $tax, 2 ),
				'vergininKdvTutari'=> 0,
				'ozelMatrahTutari' => 0,
			);
		}

		$payable = round( $matrah + $kdv_sum, 2 );
		$hangi   = 'live' === ( $settings['environment'] ?? 'test' ) ? '5000/30000' : '5000/30000';

		return array(
			'faturaUuid'              => $uuid,
			'belgeNumarasi'           => '',
			'faturaTarihi'            => $date,
			'saat'                    => $time,
			'paraBirimi'              => 'TRY',
			'dovzTLkur'               => 0,
			'faturaTipi'              => 'SATIS',
			'hangiTip'                => $hangi,
			'siparisNumarasi'         => (string) $order->get_order_number(),
			'siparisTarihi'           => $date,
			'irsaliyeNumarasi'        => '',
			'irsaliyeTarihi'          => '',
			'fisNo'                   => '',
			'fisTarihi'               => '',
			'fisSaati'                => '',
			'fisTipi'                 => '',
			'zRaporNo'                => '',
			'okcSeriNo'               => '',
			'vknTckn'                 => $vkn,
			'aliciUnvan'              => $order->get_billing_company() ?: '',
			'aliciAdi'                => $first,
			'aliciSoyadi'             => $last,
			'bulvarcaddesokak'        => $addr,
			'binaAdi'                 => '',
			'binaNo'                  => '',
			'kapiNo'                  => '',
			'kasabaKoy'               => '',
			'mahalleSemtIlce'         => $town,
			'sehir'                   => $city,
			'postaKodu'               => $order->get_billing_postcode(),
			'ulke'                    => 'Türkiye',
			'tel'                     => $order->get_billing_phone(),
			'fax'                     => '',
			'eposta'                  => $order->get_billing_email(),
			'websitesi'               => '',
			'vergiDairesi'            => '',
			'iadeTable'               => array(),
			'malHizmetTable'          => $lines,
			'tip'                     => 'İskonto',
			'matrah'                  => round( $matrah, 2 ),
			'malhizmetToplamTutari'   => round( $gross, 2 ),
			'toplamIskonto'           => 0,
			'hesaplanankdv'           => round( $kdv_sum, 2 ),
			'vergilerToplami'         => round( $kdv_sum, 2 ),
			'vergilerDahilToplamTutar'=> $payable,
			'toplamMasraflar'         => 0,
			'odenecekTutar'           => $payable,
			'not'                     => sprintf( 'WooCommerce sipariş #%s', $order->get_order_number() ),
		);
	}

	/**
	 * Buyer VKN/TCKN.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @return string
	 */
	protected static function buyer_vkn( $order, $settings ) {
		$keys = array_filter(
			array(
				$settings['vkn_meta'] ?? '',
				'vat_number',
				'_vat_number',
				'_billing_vat_number',
				'_billing_tax_id',
			)
		);
		foreach ( array_unique( $keys ) as $key ) {
			$val = preg_replace( '/\D+/', '', (string) $order->get_meta( $key ) );
			if ( strlen( $val ) >= 10 ) {
				return $val;
			}
		}
		return '11111111111';
	}

	/**
	 * Base URL.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function base( $settings ) {
		return 'live' === ( $settings['environment'] ?? 'test' ) ? self::PROD : self::TEST;
	}

	/**
	 * Form POST JSON.
	 *
	 * @param string $url URL.
	 * @param array  $body Body.
	 * @return array|WP_Error
	 */
	protected static function post( $url, $body ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type' => 'application/x-www-form-urlencoded; charset=UTF-8',
					'User-Agent'   => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
				),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$json = json_decode( $raw, true );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'hub_gib', sprintf( __( 'GİB yanıtı JSON değil (HTTP %s).', 'hub-entegrasyon' ), $code ) );
		}
		return $json;
	}
}
