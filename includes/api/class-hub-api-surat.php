<?php
/**
 * Sürat Kargo SOAP client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Surat
 */
class Hub_API_Surat {

	const WSDL_TEST = 'https://prova.suratkargo.com.tr/services.asmx?WSDL';
	const WSDL_LIVE = 'https://webservices.suratkargo.com.tr/services.asmx?WSDL';

	/**
	 * Open the WSDL.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['cari_kodu'] ) || empty( $settings['password'] ) || empty( $settings['web_password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Cari kodu, cari şifre ve web servis şifresi gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		return array( 'message' => __( 'Sürat Kargo servisi erişilebilir.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create shipment and read the barcode.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'surat' );
		$client   = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		$who = self::who( $order );
		if ( is_wp_error( $who ) ) {
			return $who;
		}
		$code = 'WC' . $order->get_id();
		try {
			$result = $client->GonderiyiKargoyaGonderYeniSiparisBarkodOlustur(
				array(
					'KullaniciAdi' => $settings['cari_kodu'],
					'Sifre'        => $settings['password'],
					'Gonderi'      => array(
						'KisiKurum'                => $who['name'],
						'SahisBirim'               => '',
						'AliciAdresi'              => $who['address'],
						'Il'                       => $who['city'],
						'Ilce'                     => $who['district'],
						'TelefonEv'                => '',
						'TelefonIs'                => '',
						'TelefonCep'               => $who['phone'],
						'Email'                    => $who['email'],
						'AliciKodu'                => '',
						'KargoTuru'                => 3,
						'OdemeTipi'                => (int) ( $settings['payment_type'] ?? 1 ),
						'IrsaliyeSeriNo'           => '',
						'IrsaliyeSiraNo'           => '',
						'ReferansNo'               => $code,
						'OzelKargoTakipNo'         => $code,
						'Adet'                     => 1,
						'BirimDesi'                => '1',
						'BirimKg'                  => (string) self::kg( $order ),
						'KargoIcerigi'             => 'WooCommerce',
						'KapidanOdemeTahsilatTipi' => 0,
						'KapidanOdemeTutari'       => '',
						'EkHizmetler'              => '',
						'SevkAdresi'               => '',
						'TeslimSekli'              => 1,
						'TasimaSekli'              => 0,
						'GonderiSekli'             => 0,
						'TeslimSubeKodu'           => '',
						'Pazaryerimi'              => 0,
						'EntegrasyonFirmasi'       => '',
						'Iademi'                   => false,
					),
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_surat', $e->getMessage() );
		}
		$row = self::result( $result, 'GonderiyiKargoyaGonderYeniSiparisBarkodOlusturResult' );
		if ( ! $row || ! empty( $row->isError ) ) {
			$msg = ( $row && isset( $row->Message ) ) ? (string) $row->Message : __( 'Sürat gönderisi oluşmadı.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_surat', $msg );
		}
		$barcode = isset( $row->Barcode ) ? (string) $row->Barcode : $code;
		return array(
			'tracking'  => $code,
			'reference' => $code,
			'barcode'   => $barcode,
		);
	}

	/**
	 * Last movement line.
	 *
	 * @param array  $settings Settings.
	 * @param string $tracking Custom tracking code.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $tracking ) {
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$result = $client->KargoTakipHareketDetayliV2(
				array(
					'CariKodu'       => $settings['cari_kodu'],
					'Sifre'          => $settings['web_password'],
					'WebSiparisKodu' => $tracking,
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_surat', $e->getMessage() );
		}
		$text = '';
		if ( is_object( $result ) && isset( $result->KargoTakipHareketDetayliV2Result ) ) {
			$text = (string) $result->KargoTakipHareketDetayliV2Result;
		}
		$lines = preg_split( '/\r\n|\r|\n/', trim( $text ) );
		$last  = $lines ? trim( (string) end( $lines ) ) : '';
		$part  = $last ? trim( explode( '|', $last )[0] ) : '';
		if ( ! $part ) {
			return new WP_Error( 'hub_surat', __( 'Sürat takip kaydı yok.', 'hub-entegrasyon' ) );
		}
		return array(
			'code'  => $part,
			'label' => $part,
			'done'  => Hub_Place::delivered( $part ),
		);
	}

	/**
	 * Pull the shipment back.
	 *
	 * @param array  $settings Settings.
	 * @param string $tracking Custom tracking code.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $tracking ) {
		$client = self::client( $settings );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$result = $client->GonderiGeriCek(
				array(
					'KullaniciAdi'     => $settings['cari_kodu'],
					'Sifre'            => $settings['password'],
					'OzelKargoTakipNo' => $tracking,
					'IptalNeden'       => 'Musteri iptali',
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_surat', $e->getMessage() );
		}
		$row = self::result( $result, 'GonderiGeriCekResult' );
		if ( $row && ! empty( $row->isError ) ) {
			$msg = isset( $row->Message ) ? (string) $row->Message : __( 'Sürat iptali başarısız.', 'hub-entegrasyon' );
			return new WP_Error( 'hub_surat', $msg );
		}
		return true;
	}

	/**
	 * Soap client.
	 *
	 * @param array $settings Settings.
	 * @return SoapClient|WP_Error
	 */
	protected static function client( $settings ) {
		if ( ! class_exists( 'SoapClient' ) ) {
			return new WP_Error( 'hub_no_soap', __( 'PHP SoapClient yüklü değil.', 'hub-entegrasyon' ) );
		}
		$wsdl = 'live' === ( $settings['environment'] ?? 'test' ) ? self::WSDL_LIVE : self::WSDL_TEST;
		try {
			return new SoapClient(
				$wsdl,
				array(
					'trace'      => true,
					'exceptions' => true,
					'cache_wsdl' => WSDL_CACHE_NONE,
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_wsdl', $e->getMessage() );
		}
	}

	/**
	 * Nested SOAP result.
	 *
	 * @param mixed  $result Result.
	 * @param string $key Key.
	 * @return object|null
	 */
	protected static function result( $result, $key ) {
		if ( is_object( $result ) && isset( $result->$key ) && is_object( $result->$key ) ) {
			return $result->$key;
		}
		if ( is_object( $result ) && isset( $result->isError ) ) {
			return $result;
		}
		return null;
	}

	/**
	 * Recipient.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	protected static function who( $order ) {
		$phone = preg_replace( '/\D+/', '', (string) $order->get_billing_phone() );
		if ( 0 === strpos( $phone, '90' ) && 12 === strlen( $phone ) ) {
			$phone = substr( $phone, 2 );
		}
		if ( 10 === strlen( $phone ) ) {
			$phone = '0' . $phone;
		}
		if ( strlen( $phone ) < 10 ) {
			return new WP_Error( 'hub_surat', __( 'Alıcı cep telefonu gerekli.', 'hub-entegrasyon' ) );
		}
		$name = $order->get_formatted_shipping_full_name() ? $order->get_formatted_shipping_full_name() : $order->get_formatted_billing_full_name();
		$city = Hub_Place::il( $order, 'shipping' ) ? Hub_Place::il( $order, 'shipping' ) : Hub_Place::il( $order, 'billing' );
		$state = Hub_Place::ilce( $order, 'shipping' );
		if ( ! $state || preg_match( '/^TR/i', $state ) ) {
			$state = $city;
		}
		$address = trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() );
		if ( ! $address ) {
			$address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		}
		return array(
			'name'     => $name ? $name : 'Alici',
			'phone'    => $phone,
			'email'    => $order->get_billing_email() ? $order->get_billing_email() : get_option( 'admin_email' ),
			'city'     => $city ? $city : 'Istanbul',
			'district' => $state ? $state : 'Merkez',
			'address'  => $address ? $address : 'Adres',
		);
	}

	/**
	 * Kilograms, at least 1.
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	protected static function kg( $order ) {
		$kg = 0;
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			if ( $product ) {
				$kg += (float) $product->get_weight() * (int) $item->get_quantity();
			}
		}
		if ( 'g' === get_option( 'woocommerce_weight_unit' ) ) {
			$kg = $kg / 1000;
		}
		return max( 1, (int) round( $kg ) );
	}
}
