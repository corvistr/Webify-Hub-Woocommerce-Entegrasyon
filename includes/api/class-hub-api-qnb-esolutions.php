<?php
/**
 * QNB eSolutions connector + e-Arşiv SOAP.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Qnb_Esolutions
 */
class Hub_API_Qnb_Esolutions {

	const NS_CONNECTOR = 'http://service.connector.uut.cs.com.tr/';
	const NS_EARSIV    = 'http://service.earsiv.uut.cs.com.tr/';
	const NS_WSSE      = 'http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd';

	const TEST_CONNECTOR = 'https://erpefaturatest.cs.com.tr/efatura/ws/connectorService';
	const LIVE_CONNECTOR = 'https://connector.qnbesolutions.com.tr/connector/ws/connectorService';
	const TEST_EARSIV    = 'https://earsivtest.qnbesolutions.com.tr/earsiv/ws/EarsivWebService';
	const LIVE_EARSIV    = 'https://earsiv.qnbesolutions.com.tr/earsiv/ws/EarsivWebService';

	/**
	 * Connection test: own VKN lookup.
	 *
	 * @param array $settings Settings.
	 * @return array|WP_Error
	 */
	public static function test( $settings ) {
		if ( empty( $settings['ws_username'] ) || empty( $settings['ws_password'] ) || empty( $settings['vkn'] ) ) {
			return new WP_Error( 'hub_cfg', __( 'WS kullanıcı, şifre ve VKN gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
		$info = self::efatura_kullanici_bilgisi( $settings, $settings['vkn'] );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		$unvan = isset( $info['unvan'] ) ? $info['unvan'] : __( 'kayıt bulundu', 'hub-entegrasyon' );
		return array(
			'message' => sprintf( __( 'e-Fatura sorgusu başarılı: %s', 'hub-entegrasyon' ), $unvan ),
			'data'    => $info,
		);
	}

	/**
	 * efaturaKullaniciBilgisi
	 *
	 * @param array  $settings Settings.
	 * @param string $vkn VKN/TCKN.
	 * @return array|WP_Error
	 */
	public static function efatura_kullanici_bilgisi( $settings, $vkn ) {
		$body = '<ser:efaturaKullaniciBilgisi><vergiTcKimlikNo>' . self::x( $vkn ) . '</vergiTcKimlikNo></ser:efaturaKullaniciBilgisi>';
		$xml  = self::post( self::connector_url( $settings ), $settings, $body, self::NS_CONNECTOR );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$ret = self::first_return( $xml );
		if ( ! $ret ) {
			return new WP_Error( 'hub_efatura', __( 'Mükellef bilgisi dönmedi (e-Arşiv adayı).', 'hub-entegrasyon' ) );
		}
		return $ret;
	}

	/**
	 * eIrsaliyeKullanicisi — same payload shape as efaturaKullaniciBilgisi.
	 *
	 * @param array  $settings Settings.
	 * @param string $vkn VKN/TCKN.
	 * @return array|WP_Error
	 */
	public static function eirsaliye_kullanicisi( $settings, $vkn ) {
		$body = '<ser:eIrsaliyeKullanicisi><vergiTcKimlikNo>' . self::x( $vkn ) . '</vergiTcKimlikNo></ser:eIrsaliyeKullanicisi>';
		$xml  = self::post( self::connector_url( $settings ), $settings, $body, self::NS_CONNECTOR );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$ret = self::first_return( $xml );
		return $ret ? $ret : new WP_Error( 'hub_eirs', __( 'e-İrsaliye mükellefi değil.', 'hub-entegrasyon' ) );
	}

	/**
	 * belgeGonderExt
	 *
	 * @param array  $settings Settings.
	 * @param string $belge_turu FATURA_UBL / IRSALIYE_UBL.
	 * @param string $belge_no Local no.
	 * @param string $xml_ubl UBL XML.
	 * @param array  $extra Extra tags.
	 * @return string|WP_Error belgeOid
	 */
	public static function belge_gonder_ext( $settings, $belge_turu, $belge_no, $xml_ubl, $extra = array() ) {
		$veri = base64_encode( $xml_ubl );
		$hash = strtoupper( md5( $xml_ubl ) );
		$vers = ( 0 === strpos( $belge_turu, 'IRSALIYE' ) ) ? '1.2' : '1.0';
		$mime = 'application/xml';

		$inner  = '<vergiTcKimlikNo>' . self::x( $settings['vkn'] ) . '</vergiTcKimlikNo>';
		$inner .= '<belgeTuru>' . self::x( $belge_turu ) . '</belgeTuru>';
		$inner .= '<belgeNo>' . self::x( $belge_no ) . '</belgeNo>';
		$inner .= '<veri>' . $veri . '</veri>';
		$inner .= '<belgeHash>' . self::x( $hash ) . '</belgeHash>';
		$inner .= '<mimeType>' . self::x( $mime ) . '</mimeType>';
		$inner .= '<belgeVersiyon>' . self::x( $vers ) . '</belgeVersiyon>';
		$inner .= '<erpKodu>' . self::x( $settings['erp_kodu'] ?? '' ) . '</erpKodu>';
		$inner .= '<alanEtiket>' . self::x( $extra['alanEtiket'] ?? ( $settings['pk_etiket'] ?? '' ) ) . '</alanEtiket>';
		$inner .= '<gonderenEtiket>' . self::x( $extra['gonderenEtiket'] ?? ( $settings['gb_etiket'] ?? '' ) ) . '</gonderenEtiket>';
		$inner .= '<xsltAdi/><xsltVeri/><subeKodu>' . self::x( $settings['sube'] ?? '' ) . '</subeKodu><donusTipiVersiyon/>';

		$body = '<ser:belgeGonderExt><parametreler>' . $inner . '</parametreler></ser:belgeGonderExt>';
		$xml  = self::post( self::connector_url( $settings ), $settings, $body, self::NS_CONNECTOR );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$oid = self::xpath_text( $xml, '//*[local-name()="belgeOid"]' );
		if ( ! $oid ) {
			$ret = self::first_return( $xml );
			$oid = is_array( $ret ) ? ( $ret['belgeOid'] ?? $ret['value'] ?? '' ) : '';
		}
		if ( ! $oid ) {
			return new WP_Error( 'hub_efatura', __( 'belgeOid alınamadı.', 'hub-entegrasyon' ) );
		}
		return $oid;
	}

	/**
	 * gidenBelgeDurumSorgulaExt
	 *
	 * @param array  $settings Settings.
	 * @param string $belge_no OID or local.
	 * @param string $tip OID|YEREL|ETTN.
	 * @param string $tur FATURA|IRSALIYE.
	 * @return array|WP_Error
	 */
	public static function giden_belge_durum( $settings, $belge_no, $tip = 'OID', $tur = 'FATURA' ) {
		$body  = '<ser:gidenBelgeDurumSorgulaExt>';
		$body .= '<vergiTcKimlikNo>' . self::x( $settings['vkn'] ) . '</vergiTcKimlikNo>';
		$body .= '<parametreler>';
		$body .= '<belgeNo>' . self::x( $belge_no ) . '</belgeNo>';
		$body .= '<belgeNoTipi>' . self::x( $tip ) . '</belgeNoTipi>';
		$body .= '<belgeTuru>' . self::x( $tur ) . '</belgeTuru>';
		$body .= '<donusTipiVersiyon>6.0</donusTipiVersiyon>';
		$body .= '</parametreler></ser:gidenBelgeDurumSorgulaExt>';

		$xml = self::post( self::connector_url( $settings ), $settings, $body, self::NS_CONNECTOR );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$ret = self::first_return( $xml );
		return $ret ? $ret : new WP_Error( 'hub_efatura', __( 'Durum yanıtı boş.', 'hub-entegrasyon' ) );
	}

	/**
	 * gidenBelgeleriIndir / Ext
	 *
	 * @param array  $settings Settings.
	 * @param string $oid OID.
	 * @param string $tur FATURA.
	 * @param string $format UBL|PDF|HTML.
	 * @return string|WP_Error Base64 zip.
	 */
	public static function giden_belgeleri_indir( $settings, $oid, $tur = 'FATURA', $format = 'PDF' ) {
		$body  = '<ser:gidenBelgeleriIndir>';
		$body .= '<vergiTcKimlikNo>' . self::x( $settings['vkn'] ) . '</vergiTcKimlikNo>';
		$body .= '<belgeOidListesi>' . self::x( $oid ) . '</belgeOidListesi>';
		$body .= '<belgeTuru>' . self::x( $tur ) . '</belgeTuru>';
		$body .= '<belgeFormati>' . self::x( $format ) . '</belgeFormati>';
		$body .= '</ser:gidenBelgeleriIndir>';
		$xml   = self::post( self::connector_url( $settings ), $settings, $body, self::NS_CONNECTOR );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$ret = self::xpath_text( $xml, '//*[local-name()="return"]' );
		return $ret ? $ret : new WP_Error( 'hub_efatura', __( 'İndirme boş döndü.', 'hub-entegrasyon' ) );
	}

	/**
	 * gelenBelgeleriListeleExt
	 *
	 * @param array $settings Settings.
	 * @param array $params Params.
	 * @return array|WP_Error
	 */
	public static function gelen_belgeleri_listele( $settings, $params ) {
		$body  = '<ser:gelenBelgeleriListeleExt><parametreler>';
		$body .= '<belgeTuru>' . self::x( $params['belgeTuru'] ?? 'FATURA' ) . '</belgeTuru>';
		$body .= '<donusTipiVersiyon>6.0</donusTipiVersiyon>';
		$body .= '<sonAlinanBelgeSiraNumarasi>' . self::x( $params['sonAlinanBelgeSiraNumarasi'] ?? '0' ) . '</sonAlinanBelgeSiraNumarasi>';
		$body .= '<vergiTcKimlikNo>' . self::x( $settings['vkn'] ) . '</vergiTcKimlikNo>';
		$body .= '</parametreler></ser:gelenBelgeleriListeleExt>';
		$xml   = self::post( self::connector_url( $settings ), $settings, $body, self::NS_CONNECTOR );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$items = array();
		foreach ( $xml->xpath( '//*[local-name()="return"]' ) as $node ) {
			$items[] = self::node_to_array( $node );
		}
		return $items;
	}

	/**
	 * gelenBelgeleriIndirExt
	 *
	 * @param array  $settings Settings.
	 * @param string $ettn ETTN.
	 * @param string $tur FATURA.
	 * @param string $format UBL.
	 * @return string|WP_Error
	 */
	public static function gelen_belgeleri_indir( $settings, $ettn, $tur = 'FATURA', $format = 'UBL' ) {
		$body  = '<ser:gelenBelgeleriIndirExt><parametreler>';
		$body .= '<belgeFormati>' . self::x( $format ) . '</belgeFormati>';
		$body .= '<belgeTuru>' . self::x( $tur ) . '</belgeTuru>';
		$body .= '<ettn>' . self::x( $ettn ) . '</ettn>';
		$body .= '<vergiTcKimlikNo>' . self::x( $settings['vkn'] ) . '</vergiTcKimlikNo>';
		$body .= '</parametreler></ser:gelenBelgeleriIndirExt>';
		$xml   = self::post( self::connector_url( $settings ), $settings, $body, self::NS_CONNECTOR );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$ret = self::xpath_text( $xml, '//*[local-name()="return"]' );
		return $ret ? $ret : new WP_Error( 'hub_efatura', __( 'Gelen belge indirilemedi.', 'hub-entegrasyon' ) );
	}

	/**
	 * faturaOlustur (e-Arşiv, senkron).
	 *
	 * @param array  $settings Settings.
	 * @param string $islem_id UUID.
	 * @param string $xml_ubl UBL.
	 * @return array|WP_Error
	 */
	public static function fatura_olustur( $settings, $islem_id, $xml_ubl ) {
		$gz   = function_exists( 'gzencode' ) ? gzencode( $xml_ubl, 9 ) : $xml_ubl;
		$b64  = base64_encode( $gz );
		$input = wp_json_encode(
			array(
				'islemId'           => $islem_id,
				'vkn'               => $settings['vkn'],
				'sube'              => $settings['sube'] ?: 'DFLT',
				'kasa'              => $settings['kasa'] ?: 'DFLT',
				'donenBelgeFormati' => (string) ( $settings['donen_format'] ?? '9' ),
				'erpKodu'           => $settings['erp_kodu'] ?? '',
				'numaraVerilsinMi'  => 1,
				'faturaSeri'        => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $settings['fatura_seri'] ?: 'WEB' ), 0, 3 ) ),
			)
		);

		$body  = '<ser:faturaOlustur><input><![CDATA[' . $input . ']]></input>';
		$body .= '<fatura><belgeFormati>UBL</belgeFormati><belgeIcerigi>' . $b64 . '</belgeIcerigi></fatura></ser:faturaOlustur>';

		$xml = self::post( self::earsiv_url( $settings ), $settings, $body, self::NS_EARSIV );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}

		$code = self::xpath_text( $xml, '//*[local-name()="resultCode"]' );
		$text = self::xpath_text( $xml, '//*[local-name()="resultText"]' );
		if ( $code && 'AE00000' !== $code ) {
			return new WP_Error( 'hub_earsiv', $text ? $text : $code );
		}

		$extra = array();
		foreach ( $xml->xpath( '//*[local-name()="entry"]' ) as $entry ) {
			$key = self::xpath_text( $entry, './/*[local-name()="key"]' );
			$val = self::xpath_text( $entry, './/*[local-name()="value"]' );
			if ( $key ) {
				$extra[ $key ] = $val;
			}
		}

		return array(
			'resultCode' => $code,
			'resultText' => $text,
			'extra'      => $extra,
			'faturaNo'   => $extra['faturaNo'] ?? '',
			'uuid'       => $extra['uuid'] ?? $islem_id,
			'faturaURL'  => $extra['faturaURL'] ?? '',
		);
	}

	/**
	 * Connector URL.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function connector_url( $settings ) {
		if ( ! empty( $settings['connector_url'] ) ) {
			return untrailingslashit( $settings['connector_url'] );
		}
		return 'live' === ( $settings['environment'] ?? 'test' ) ? self::LIVE_CONNECTOR : self::TEST_CONNECTOR;
	}

	/**
	 * e-Arşiv URL.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function earsiv_url( $settings ) {
		if ( ! empty( $settings['earsiv_url'] ) ) {
			return untrailingslashit( $settings['earsiv_url'] );
		}
		return 'live' === ( $settings['environment'] ?? 'test' ) ? self::LIVE_EARSIV : self::TEST_EARSIV;
	}

	/**
	 * POST SOAP envelope.
	 *
	 * @param string $url Endpoint.
	 * @param array  $settings Settings.
	 * @param string $body Inner body.
	 * @param string $ns Service ns.
	 * @return SimpleXMLElement|WP_Error
	 */
	protected static function post( $url, $settings, $body, $ns ) {
		$envelope  = '<?xml version="1.0" encoding="UTF-8"?>';
		$envelope .= '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ser="' . $ns . '">';
		$envelope .= '<soapenv:Header><wsse:Security xmlns:wsse="' . self::NS_WSSE . '"><wsse:UsernameToken>';
		$envelope .= '<wsse:Username>' . self::x( $settings['ws_username'] ) . '</wsse:Username>';
		$envelope .= '<wsse:Password>' . self::x( $settings['ws_password'] ) . '</wsse:Password>';
		$envelope .= '</wsse:UsernameToken></wsse:Security></soapenv:Header>';
		$envelope .= '<soapenv:Body>' . $body . '</soapenv:Body></soapenv:Envelope>';

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 60,
				'headers' => array(
					'Content-Type' => 'text/xml; charset=utf-8',
					'SOAPAction'   => '',
				),
				'body'    => $envelope,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		libxml_use_internal_errors( true );
		$xml = simplexml_load_string( $raw );
		if ( ! $xml ) {
			return new WP_Error( 'hub_soap', sprintf( __( 'SOAP XML okunamadı (HTTP %s).', 'hub-entegrasyon' ), $code ) );
		}

		$fault = self::xpath_text( $xml, '//*[local-name()="faultstring"]' );
		if ( $fault ) {
			return new WP_Error( 'hub_soap', $fault );
		}

		return $xml;
	}

	/**
	 * First return node as array.
	 *
	 * @param SimpleXMLElement $xml XML.
	 * @return array|null
	 */
	protected static function first_return( $xml ) {
		$nodes = $xml->xpath( '//*[local-name()="return"]' );
		if ( empty( $nodes[0] ) ) {
			return null;
		}
		return self::node_to_array( $nodes[0] );
	}

	/**
	 * Node to array.
	 *
	 * @param SimpleXMLElement $node Node.
	 * @return array
	 */
	protected static function node_to_array( $node ) {
		$out = array();
		foreach ( $node->children() as $child ) {
			$name         = $child->getName();
			$out[ $name ] = (string) $child;
		}
		if ( ! $out ) {
			$out['value'] = (string) $node;
		}
		return $out;
	}

	/**
	 * XPath text.
	 *
	 * @param SimpleXMLElement $xml Context.
	 * @param string           $path Path.
	 * @return string
	 */
	protected static function xpath_text( $xml, $path ) {
		$nodes = $xml->xpath( $path );
		if ( empty( $nodes[0] ) ) {
			return '';
		}
		return trim( (string) $nodes[0] );
	}

	/**
	 * Escape XML.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	protected static function x( $value ) {
		return htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
