<?php
/**
 * Yapı Kredi Posnet 3D Secure (ortak ödeme sayfası).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Posnet
 */
class Hub_API_Posnet {

	/**
	 * Encrypt a token amount to prove the account answers.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$xid = str_pad( 'TEST' . gmdate( 'ymdHis' ), 20, '0' );
		$res = self::encrypt( $settings, $xid, '100', 'TL' );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Step 1: encrypt the order. Card stays on the bank page.
	 *
	 * @param array  $settings Settings.
	 * @param string $xid      Order id, 20 alphanumeric.
	 * @param string $amount   Minor units.
	 * @param string $currency TL, US or EU.
	 * @return array|WP_Error
	 */
	public static function encrypt( $settings, $xid, $amount, $currency ) {
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>';
		$xml .= '<posnetRequest>';
		$xml .= '<mid>' . self::xe( $settings['merchant_id'] ?? '' ) . '</mid>';
		$xml .= '<tid>' . self::xe( $settings['terminal_id'] ?? '' ) . '</tid>';
		$xml .= '<oosRequestData>';
		$xml .= '<posnetid>' . self::xe( $settings['posnet_id'] ?? '' ) . '</posnetid>';
		$xml .= '<XID>' . self::xe( $xid ) . '</XID>';
		$xml .= '<amount>' . self::xe( $amount ) . '</amount>';
		$xml .= '<currencyCode>' . self::xe( $currency ) . '</currencyCode>';
		$xml .= '<installment>00</installment>';
		$xml .= '<tranType>Sale</tranType>';
		$xml .= '</oosRequestData>';
		$xml .= '</posnetRequest>';
		$res = self::post( $settings, $xml, $xid );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = isset( $res->oosRequestDataResponse ) ? $res->oosRequestDataResponse : null;
		$one  = $data ? (string) $data->data1 : '';
		$sign = $data ? (string) $data->sign : '';
		if ( '' === $one || '' === $sign ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet şifreli veri dönmedi.', 'hub-entegrasyon' ) );
		}
		return array(
			'posnetData'  => $one,
			'posnetData2' => $data ? (string) $data->data2 : '',
			'digest'      => $sign,
			'action'      => self::oos_url( $settings ),
		);
	}

	/**
	 * Resolve 3D result, check MAC, then capture.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order    Order.
	 * @param array    $posted   Bank form.
	 * @return array|WP_Error
	 */
	public static function finish( $settings, $order, $posted ) {
		$xid      = (string) $order->get_meta( '_hub_posnet_xid' );
		$amount   = (string) $order->get_meta( '_hub_posnet_amount' );
		$currency = (string) $order->get_meta( '_hub_posnet_currency' );
		$bank     = isset( $posted['BankPacket'] ) ? (string) $posted['BankPacket'] : '';
		$merchant = isset( $posted['MerchantPacket'] ) ? (string) $posted['MerchantPacket'] : '';
		$sign     = isset( $posted['Sign'] ) ? (string) $posted['Sign'] : '';
		if ( '' === $xid || '' === $bank || '' === $merchant || '' === $sign ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet dönüş verisi eksik.', 'hub-entegrasyon' ) );
		}
		if ( isset( $posted['Xid'] ) && (string) $posted['Xid'] !== $xid ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet sipariş numarası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		$mac = self::mac( $settings, $xid, $amount, $currency );
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>';
		$xml .= '<posnetRequest>';
		$xml .= '<mid>' . self::xe( $settings['merchant_id'] ?? '' ) . '</mid>';
		$xml .= '<tid>' . self::xe( $settings['terminal_id'] ?? '' ) . '</tid>';
		$xml .= '<oosResolveMerchantData>';
		$xml .= '<bankData>' . self::xe( $bank ) . '</bankData>';
		$xml .= '<merchantData>' . self::xe( $merchant ) . '</merchantData>';
		$xml .= '<sign>' . self::xe( $sign ) . '</sign>';
		$xml .= '<mac>' . self::xe( rawurlencode( $mac ) ) . '</mac>';
		$xml .= '</oosResolveMerchantData>';
		$xml .= '</posnetRequest>';
		$res = self::post( $settings, $xml, $xid );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$info = isset( $res->oosResolveMerchantDataResponse ) ? $res->oosResolveMerchantDataResponse : null;
		if ( ! $info ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet doğrulama yanıtı boş.', 'hub-entegrasyon' ) );
		}
		$md = (string) $info->mdStatus;
		if ( '1' !== $md ) {
			$err = (string) $info->mdErrorMessage;
			return new WP_Error( 'hub_posnet', $err ? $err : __( '3D doğrulama başarısız.', 'hub-entegrasyon' ) );
		}
		if ( (string) $info->xid !== $xid || (int) $info->amount !== (int) $amount ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet tutar veya sipariş numarası değişmiş.', 'hub-entegrasyon' ) );
		}
		$expect = self::mac_join( $settings, array( $md, $xid, $amount, $currency, (string) ( $settings['merchant_id'] ?? '' ) ) );
		if ( ! hash_equals( $expect, (string) $info->mac ) ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet doğrulama imzası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		$sale  = '<?xml version="1.0" encoding="UTF-8"?>';
		$sale .= '<posnetRequest>';
		$sale .= '<mid>' . self::xe( $settings['merchant_id'] ?? '' ) . '</mid>';
		$sale .= '<tid>' . self::xe( $settings['terminal_id'] ?? '' ) . '</tid>';
		$sale .= '<oosTranData>';
		$sale .= '<bankData>' . self::xe( $bank ) . '</bankData>';
		$sale .= '<wpAmount>0</wpAmount>';
		$sale .= '<mac>' . self::xe( rawurlencode( $mac ) ) . '</mac>';
		$sale .= '</oosTranData>';
		$sale .= '</posnetRequest>';
		$paid = self::post( $settings, $sale, $xid );
		if ( is_wp_error( $paid ) ) {
			return $paid;
		}
		$host = (string) $paid->hostlogkey;
		$auth = (string) $paid->authCode;
		$sale_mac = self::mac_join( $settings, array( $host, $xid, $amount, $currency, (string) ( $settings['merchant_id'] ?? '' ) ) );
		if ( '' === (string) $paid->mac || ! hash_equals( $sale_mac, (string) $paid->mac ) ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet tahsilat imzası uyuşmuyor.', 'hub-entegrasyon' ) );
		}
		return array(
			'hostlogkey' => $host,
			'authCode'   => $auth,
		);
	}

	/**
	 * Same-day reverse, otherwise return.
	 *
	 * @param array  $settings Settings.
	 * @param string $host     Host log key.
	 * @param string $amount   Minor units.
	 * @param string $currency Currency.
	 * @param bool   $same_day Full cancel today.
	 * @return true|WP_Error
	 */
	public static function refund( $settings, $host, $amount, $currency, $same_day ) {
		if ( '' === $host ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet referans numarası yok.', 'hub-entegrasyon' ) );
		}
		$inner = $same_day
			? '<reverse><transaction>sale</transaction><hostLogKey>' . self::xe( $host ) . '</hostLogKey></reverse>'
			: '<return><amount>' . self::xe( $amount ) . '</amount><currencyCode>' . self::xe( $currency ) . '</currencyCode><hostLogKey>' . self::xe( $host ) . '</hostLogKey></return>';
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>';
		$xml .= '<posnetRequest>';
		$xml .= '<mid>' . self::xe( $settings['merchant_id'] ?? '' ) . '</mid>';
		$xml .= '<tid>' . self::xe( $settings['terminal_id'] ?? '' ) . '</tid>';
		$xml .= $inner;
		$xml .= '</posnetRequest>';
		$res = self::post( $settings, $xml, $host );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * 20 character alphanumeric order id.
	 *
	 * @param int $order_id Order id.
	 * @return string
	 */
	public static function xid( $order_id ) {
		$raw = 'WC' . $order_id . gmdate( 'ymdHis' );
		$raw = preg_replace( '/[^A-Za-z0-9]/', '', $raw );
		if ( strlen( $raw ) < 20 ) {
			$raw = str_pad( $raw, 20, '0' );
		}
		return strtoupper( substr( $raw, 0, 20 ) );
	}

	/**
	 * @param string $currency WooCommerce currency.
	 * @return string|WP_Error
	 */
	public static function currency( $currency ) {
		$map = array(
			'TRY' => 'TL',
			'TL'  => 'TL',
			'USD' => 'US',
			'EUR' => 'EU',
		);
		$code = isset( $map[ $currency ] ) ? $map[ $currency ] : '';
		if ( '' === $code ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet yalnızca TL, USD ve EUR kabul eder.', 'hub-entegrasyon' ) );
		}
		return $code;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $xml      XML.
	 * @param string $xid      Correlation id.
	 * @return SimpleXMLElement|WP_Error
	 */
	protected static function post( $settings, $xml, $xid ) {
		$mid = (string) ( $settings['merchant_id'] ?? '' );
		$tid = (string) ( $settings['terminal_id'] ?? '' );
		$pid = (string) ( $settings['posnet_id'] ?? '' );
		$key = (string) ( $settings['enc_key'] ?? '' );
		if ( '' === $mid || '' === $tid || '' === $pid || '' === $key ) {
			return new WP_Error( 'hub_posnet_cfg', __( 'Posnet üye işyeri, terminal, POSNET no ve şifreleme anahtarı gerekli.', 'hub-entegrasyon' ) );
		}
		$res = wp_remote_post(
			self::xml_url( $settings ),
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type'     => 'application/x-www-form-urlencoded; charset=utf-8',
					'X-MERCHANT-ID'    => $mid,
					'X-TERMINAL-ID'    => $tid,
					'X-POSNET-ID'      => $pid,
					'X-CORRELATION-ID' => $xid,
				),
				'body'    => 'xmldata=' . rawurlencode( $xml ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = (string) wp_remote_retrieve_body( $res );
		$tree = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET );
		if ( ! $tree ) {
			return new WP_Error( 'hub_posnet', __( 'Posnet yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		if ( '1' !== (string) $tree->approved && '2' !== (string) $tree->approved ) {
			$text = (string) $tree->respText;
			$code = (string) $tree->respCode;
			$msg  = $text ? $text : __( 'Posnet işlemi onaylanmadı.', 'hub-entegrasyon' );
			if ( '' !== $code ) {
				$msg = $code . ' ' . $msg;
			}
			return new WP_Error( 'hub_posnet', $msg );
		}
		return $tree;
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function oos_url( $settings ) {
		return 'test' === ( $settings['environment'] ?? 'test' )
			? 'https://setmpos.ykb.com/3DSWebService/YKBPaymentService'
			: 'https://posnet.yapikredi.com.tr/3DSWebService/YKBPaymentService';
	}

	/**
	 * @param array $settings Settings.
	 * @return string
	 */
	protected static function xml_url( $settings ) {
		return 'test' === ( $settings['environment'] ?? 'test' )
			? 'https://setmpos.ykb.com/PosnetWebService/XML'
			: 'https://posnet.yapikredi.com.tr/PosnetWebService/XML';
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $xid      Xid.
	 * @param string $amount   Amount.
	 * @param string $currency Currency.
	 * @return string
	 */
	protected static function mac( $settings, $xid, $amount, $currency ) {
		return self::mac_join( $settings, array( $xid, $amount, $currency, (string) ( $settings['merchant_id'] ?? '' ) ) );
	}

	/**
	 * @param array $settings Settings.
	 * @param array $parts    Parts before the key hash.
	 * @return string
	 */
	protected static function mac_join( $settings, $parts ) {
		$first   = self::hash_mac( (string) ( $settings['enc_key'] ?? '' ) . ';' . (string) ( $settings['terminal_id'] ?? '' ) );
		$parts[] = $first;
		return self::hash_mac( implode( ';', $parts ) );
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	protected static function hash_mac( $value ) {
		return base64_encode( hash( 'sha256', $value, true ) );
	}

	/**
	 * @param string $value Value.
	 * @return string
	 */
	protected static function xe( $value ) {
		return htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}
}
