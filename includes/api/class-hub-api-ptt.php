<?php
/**
 * PTT Kargo SOAP client.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Ptt
 */
class Hub_API_Ptt {

	const WSDL_UPLOAD_LIVE = 'https://pttws.ptt.gov.tr/PttVeriYukleme/services/Sorgu?wsdl';
	const WSDL_UPLOAD_TEST = 'https://pttws.ptt.gov.tr/PttVeriYuklemeTest/services/Sorgu?wsdl';
	const WSDL_TRACK       = 'https://pttws.ptt.gov.tr/GonderiTakipV2/services/Sorgu?wsdl';

	/**
	 * Test.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['customer_id'] ) || empty( $settings['password'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'Müşteri numarası ve şifre gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$client = self::client( 'live' === ( $settings['environment'] ?? 'test' ) ? self::WSDL_UPLOAD_LIVE : self::WSDL_UPLOAD_TEST );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		return array( 'message' => __( 'PTT WSDL erişilebilir, kimlik bilgileri kayıtlı.', 'hub-entegrasyon' ) );
	}

	/**
	 * Create shipment.
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order ) {
		$settings = Hub_Settings::get( 'ptt' );
		$wsdl     = 'live' === ( $settings['environment'] ?? 'test' ) ? self::WSDL_UPLOAD_LIVE : self::WSDL_UPLOAD_TEST;
		$client   = self::client( $wsdl );
		if ( is_wp_error( $client ) ) {
			return $client;
		}

		$barcode = self::next_barcode( $settings );
		$place   = Hub_Place::get( $order, 'shipping' );
		$phone   = substr( preg_replace( '/\D+/', '', (string) $order->get_billing_phone() ), -10 );
		$address = trim( $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2() );
		if ( '' === $address ) {
			$address = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );
		}
		$payload = array(
			'input' => array(
				'dongu'      => array(
					array(
						'aAdres'            => $address,
						'agirlik'           => 1000,
						'aliciAdi'          => trim( $order->get_formatted_shipping_full_name() ) ?: $order->get_formatted_billing_full_name(),
						'aliciEmail'        => $order->get_billing_email(),
						'aliciIlAdi'        => $place['il'],
						'aliciIlceAdi'      => $place['ilce'],
						'aliciSms'          => $phone,
						'aliciTel'          => $phone,
						'barkodNo'          => $barcode,
						'boy'               => 1,
						'deger_ucreti'      => 0,
						'desi'              => 1,
						'ekhizmet'          => '',
						'en'                => 1,
						'mp_id'             => 0,
						'musteriReferansNo' => (string) $order->get_id(),
						'odeme_sart_ucreti' => 0,
						'odemesekli'        => 'MH',
						'rezerve1'          => '',
						'ucret'             => 0,
						'yukseklik'         => 1,
					),
				),
				'dosyaAdi'   => gmdate( 'Ymd-His' ) . '-' . $order->get_id(),
				'gonderiTip' => 'NORMAL',
				'gonderiTur' => 'KARGO',
				'kullanici'  => 'PttWs',
				'musteriId'  => (int) $settings['customer_id'],
				'sifre'      => $settings['password'],
			),
		);

		try {
			if ( is_callable( array( $client, 'kabulEkle2' ) ) ) {
				$result = $client->kabulEkle2( $payload );
			} else {
				$result = $client->__soapCall( 'kabulEkle2', array( $payload ) );
			}
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_ptt', $e->getMessage() );
		}

		$bad = self::refused( $result );
		if ( '' !== $bad ) {
			return new WP_Error( 'hub_ptt', $bad );
		}

		return array(
			'tracking' => $barcode,
			'raw'      => $result,
		);
	}

	/**
	 * Error text when PTT refused the shipment.
	 *
	 * @param mixed $result SOAP result.
	 * @return string Empty when accepted.
	 */
	protected static function refused( $result ) {
		$out = is_object( $result ) && isset( $result->return ) ? $result->return : null;
		if ( ! is_object( $out ) ) {
			return __( 'PTT cevabı okunamadı.', 'hub-entegrasyon' );
		}
		$rows = isset( $out->dongu ) ? $out->dongu : array();
		foreach ( is_array( $rows ) ? $rows : array( $rows ) as $row ) {
			if ( isset( $row->donguSonuc ) && ! filter_var( $row->donguSonuc, FILTER_VALIDATE_BOOLEAN ) ) {
				return 'PTT: ' . ( ! empty( $row->donguAciklama ) ? (string) $row->donguAciklama : ( $row->donguHataKodu ?? '?' ) );
			}
		}
		// Every row accepted: done. Otherwise PTT uses 1 for success.
		if ( ! $rows && 1 !== (int) ( $out->hataKodu ?? 0 ) ) {
			return 'PTT: ' . trim( ( $out->hataKodu ?? '' ) . ' ' . (string) ( $out->aciklama ?? '' ) );
		}
		return '';
	}

	/**
	 * Track shipment.
	 *
	 * @param array  $settings Settings.
	 * @param string $barcode Barcode.
	 * @return array|WP_Error
	 */
	public static function track( $settings, $barcode ) {
		$client = self::client( self::WSDL_TRACK );
		if ( is_wp_error( $client ) ) {
			return $client;
		}
		try {
			$result = $client->gonderiSorgu(
				array(
					'input' => array(
						'barkod'    => $barcode,
						'kullanici' => $settings['customer_id'],
						'sifre'     => $settings['password'],
					),
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_ptt', $e->getMessage() );
		}
		return self::parse_track( $result );
	}

	/**
	 * Parse tracking result.
	 *
	 * @param mixed $result SOAP result.
	 * @return array|WP_Error
	 */
	protected static function parse_track( $result ) {
		$out   = is_object( $result ) && isset( $result->return ) ? $result->return : null;
		$rows  = is_object( $out ) && isset( $out->dongu ) ? $out->dongu : array();
		$rows  = is_array( $rows ) ? $rows : array( $rows );
		$label = '';
		$code  = '';
		$done  = false;
		$top   = -1;
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || empty( $row->ISLEM ) ) {
				continue;
			}
			$done = $done || Hub_Place::delivered( $row->ISLEM );
			if ( (int) ( $row->siraNo ?? 0 ) >= $top ) {
				$top   = (int) ( $row->siraNo ?? 0 );
				$label = trim( (string) $row->ISLEM );
				$code  = (string) ( $row->IKODU ?? '' );
			}
		}
		if ( '' === $label ) {
			$text = is_object( $out ) ? trim( (string) ( $out->sonucAciklama ?? '' ) ) : '';
			return new WP_Error( 'hub_ptt', '' !== $text ? $text : __( 'PTT takip kaydı bulunamadı.', 'hub-entegrasyon' ) );
		}
		return array(
			'code'  => $code,
			'label' => $label,
			'done'  => $done,
		);
	}

	/**
	 * Next 13-digit barcode from 12-digit start.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function next_barcode( $settings ) {
		$base = preg_replace( '/\D+/', '', (string) ( $settings['barcode_current'] ?: $settings['barcode_start'] ) );
		if ( strlen( $base ) < 12 ) {
			$base = str_pad( (string) time(), 12, '0', STR_PAD_LEFT );
		}
		$base  = substr( $base, 0, 12 );
		$sum   = 0;
		$chars = str_split( $base );
		foreach ( $chars as $i => $d ) {
			$sum += (int) $d * ( 0 === $i % 2 ? 1 : 3 );
		}
		$check = ( 10 - ( $sum % 10 ) ) % 10;
		$full  = $base . $check;

		$next = str_pad( (string) ( intval( $base ) + 1 ), 12, '0', STR_PAD_LEFT );
		Hub_Settings::update( 'ptt', array_merge( $settings, array( 'barcode_current' => $next ) ) );

		return $full;
	}

	/**
	 * Client.
	 *
	 * @param string $wsdl WSDL.
	 * @return SoapClient|WP_Error
	 */
	protected static function client( $wsdl ) {
		if ( ! class_exists( 'SoapClient' ) ) {
			return new WP_Error( 'hub_no_soap', __( 'PHP SoapClient yüklü değil.', 'hub-entegrasyon' ) );
		}
		try {
			return new SoapClient(
				$wsdl,
				array(
					'trace'      => true,
					'exceptions' => true,
					'cache_wsdl' => WSDL_CACHE_NONE,
					'encoding'   => 'UTF-8',
				)
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'hub_wsdl', $e->getMessage() );
		}
	}
}
