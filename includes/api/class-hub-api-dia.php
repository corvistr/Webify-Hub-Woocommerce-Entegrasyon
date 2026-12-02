<?php
/**
 * DİA Web Servis. Satış faturası, cari ve stok eşlemesi.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_API_Dia
 */
class Hub_API_Dia {

	/**
	 * Login and firm list.
	 *
	 * @param array $settings Settings.
	 * @return true|WP_Error
	 */
	public static function test( $settings ) {
		$session = self::session( $settings, true );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$res = self::call(
			$settings,
			'sis',
			'sis_yetkili_firma_donem_sube_depo',
			array( 'session_id' => $session ),
			$session
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * Create a sales invoice for a WooCommerce order.
	 *
	 * @param array    $settings Settings.
	 * @param WC_Order $order    Order.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $settings, $order ) {
		$session = self::session( $settings, true );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$buyer = self::buyer( $order, $settings );
		$cari  = self::ensure_cari( $settings, $session, $buyer );
		if ( is_wp_error( $cari ) ) {
			return $cari;
		}
		$lines = self::lines( $settings, $session, $order );
		if ( is_wp_error( $lines ) ) {
			return $lines;
		}
		$earsiv = '' === $buyer['alias'];
		$senaryo = $earsiv ? '3' : ( 'ticari' === ( $settings['efatura_senaryo'] ?? 'temel' ) ? '2' : '1' );
		$number  = self::number( $settings, $session, $senaryo );
		if ( is_wp_error( $number ) ) {
			return $number;
		}
		$uuid = $order->get_meta( '_hub_dia_uuid' );
		if ( ! $uuid ) {
			$uuid = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : uniqid( 'dia', true );
			$order->update_meta_data( '_hub_dia_uuid', $uuid );
			$order->save();
		}
		$kart = array(
			'_key_scf_carikart'          => $cari,
			'_key_scf_carikart_adresleri' => array( '_key_scf_carikart' => $cari ),
			'_key_sis_depo_source'        => array( 'depokodu' => (string) $settings['depo_kodu'] ),
			'_key_sis_sube_source'        => array( 'subekodu' => (string) $settings['sube_kodu'] ),
			'_key_sis_doviz'              => array( 'adi' => 'TL' ),
			'_key_sis_doviz_raporlama'    => array( 'adi' => 'TL' ),
			'_uuid'                       => $uuid,
			'belgeno'                     => (string) $order->get_order_number(),
			'belgeno2'                    => $number,
			'dovizkuru'                   => '1.000000',
			'efaturatipkodu'              => 'SATIS',
			'efaturasenaryosu'            => $senaryo,
			'fisno'                       => 'WS' . $order->get_id(),
			'konsinyeurunfaturasi'        => 'f',
			'm_kalemler'                  => $lines,
			'mustahsil_tamam'             => 'f',
			'odemeislemli'                => $order->is_paid() ? 't' : 'f',
			'raporlamadovizkuru'          => '1.000000',
			'saat'                        => current_time( 'H:i:s' ),
			'sevkadresi1'                 => $buyer['adres'],
			'tarih'                       => current_time( 'Y-m-d' ),
			'turu'                        => 2,
			'aciklama1'                   => sprintf( 'WooCommerce #%s', $order->get_order_number() ),
		);
		if ( '' !== (string) ( $settings['odeme_plani'] ?? '' ) ) {
			$kart['_key_scf_odeme_plani'] = array( 'kodu' => (string) $settings['odeme_plani'] );
		}
		if ( $earsiv ) {
			$kart['wsearsiventegratoreilet'] = true;
			$kart['efatalias']               = '';
			$kart['earsivgonderimsekli']     = 'E';
			$kart['earsivodemetarihi']       = current_time( 'Y-m-d' );
			if ( false !== strpos( $buyer['email'], '@' ) ) {
				$kart['earsivgonderimeposta'] = $buyer['email'];
			}
		} else {
			$kart['efatalias'] = $buyer['alias'];
		}
		$res = self::call(
			$settings,
			'scf',
			'scf_fatura_ekle',
			array(
				'session_id' => $session,
				'firma_kodu' => (int) $settings['firma_kodu'],
				'donem_kodu' => (int) ( $settings['donem_kodu'] ?? 0 ),
				'kart'       => $kart,
			),
			$session
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$key = isset( $res['key'] ) ? (string) $res['key'] : '';
		if ( '' === $key && isset( $res['result'] ) && ! is_array( $res['result'] ) ) {
			$key = (string) $res['result'];
		}
		return array(
			'key'     => $key,
			'number'  => $number,
			'uuid'    => $uuid,
			'type'    => $earsiv ? 'earsiv' : 'efatura',
			'message' => sprintf( __( 'DİA faturası %s kesildi.', 'hub-entegrasyon' ), $number ),
		);
	}

	/**
	 * Mark the invoice cancelled.
	 *
	 * @param array  $settings Settings.
	 * @param string $key      DİA invoice key.
	 * @return true|WP_Error
	 */
	public static function cancel( $settings, $key ) {
		$session = self::session( $settings, true );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$res = self::call(
			$settings,
			'scf',
			'scf_fatura_guncelle',
			array(
				'session_id' => $session,
				'firma_kodu' => (int) $settings['firma_kodu'],
				'donem_kodu' => (int) ( $settings['donem_kodu'] ?? 0 ),
				'kart'       => array(
					'_key'          => (int) $key,
					'iptal'         => 'X',
					'irsaliyeiptal' => 'Evet',
				),
			),
			$session
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * @param array $settings Settings.
	 * @param bool  $fresh    Force a new login.
	 * @return string|WP_Error
	 */
	protected static function session( $settings, $fresh = false ) {
		$cache = 'hub_dia_' . md5( (string) ( $settings['server'] ?? '' ) . '|' . (string) ( $settings['username'] ?? '' ) );
		if ( ! $fresh ) {
			$saved = get_transient( $cache );
			if ( is_string( $saved ) && '' !== $saved ) {
				return $saved;
			}
		}
		$res = self::call(
			$settings,
			'sis',
			'login',
			array(
				'username'             => (string) ( $settings['username'] ?? '' ),
				'password'             => (string) ( $settings['password'] ?? '' ),
				'disconnect_same_user' => true,
				'lang'                 => 'tr',
				'params'               => array( 'apikey' => (string) ( $settings['api_key'] ?? '' ) ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$session = isset( $res['msg'] ) ? (string) $res['msg'] : '';
		if ( '' === $session ) {
			return new WP_Error( 'hub_dia_auth', __( 'DİA oturumu açılmadı.', 'hub-entegrasyon' ) );
		}
		set_transient( $cache, $session, 50 * MINUTE_IN_SECONDS );
		return $session;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $session  Session.
	 * @param array  $buyer    Buyer.
	 * @return int|string|WP_Error
	 */
	protected static function ensure_cari( $settings, $session, $buyer ) {
		$field = 11 === strlen( $buyer['tax'] ) ? 'tckimlikno' : 'verginumarasi';
		// 11111111111 is shared by every retail buyer; the lookup would return somebody else's card.
		$list  = '11111111111' === $buyer['tax'] ? array() : self::liste(
			$settings,
			$session,
			'scf_carikart_listele',
			array(
				array(
					'field'    => $field,
					'operator' => '=',
					'value'    => $buyer['tax'],
				),
			),
			1
		);
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		if ( $list && isset( $list[0]['_key'] ) ) {
			return $list[0]['_key'];
		}
		$code = self::number( $settings, $session, '', 'scf_carikart', 'carikartkodu', 'CARIKART_KODU', 1, '' );
		if ( is_wp_error( $code ) ) {
			return $code;
		}
		$kart = array(
			'carikartkodu'  => $code,
			'carikarttipi'  => 'AL',
			'carikayitturu' => 'KRLS',
			'unvan'         => $buyer['unvan'],
			'eposta'        => $buyer['email'],
			'yabanciuyruklu' => 'f',
			'm_adresler'    => array(
				array(
					'adresadi'  => 'Fatura Adresi',
					'adrestipi' => 'F',
					'anaadres'  => '1',
					'adres1'    => trim( $buyer['adres'] . ' ' . $buyer['il'] ),
					'ilce'      => $buyer['ilce'],
					'ulkeno'    => '90',
					'ceptel'    => $buyer['tel'],
					'kayitturu' => 'SHS',
				),
			),
		);
		if ( 11 === strlen( $buyer['tax'] ) ) {
			$kart['tckimlikno'] = $buyer['tax'];
		} else {
			$kart['verginumarasi'] = $buyer['tax'];
		}
		$res = self::call(
			$settings,
			'scf',
			'scf_carikart_ekle',
			array(
				'session_id' => $session,
				'firma_kodu' => (int) $settings['firma_kodu'],
				'donem_kodu' => (int) ( $settings['donem_kodu'] ?? 0 ),
				'kart'       => $kart,
			),
			$session
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['key'] ) ) {
			return new WP_Error( 'hub_dia_cari', __( 'DİA cari kartı açılmadı.', 'hub-entegrasyon' ) );
		}
		return $res['key'];
	}

	/**
	 * @param array    $settings Settings.
	 * @param string   $session  Session.
	 * @param WC_Order $order    Order.
	 * @return array|WP_Error
	 */
	protected static function lines( $settings, $session, $order ) {
		$rows = array();
		$n    = 0;
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';
		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			$qty = max( 1, (float) $item->get_quantity() );
			$net = (float) $item->get_total();
			$rate = Hub_UBL::vat_percent( $item );
			$sku  = '';
			$product = $item->get_product();
			if ( $product ) {
				$sku = (string) $product->get_sku();
			}
			$built = self::line( $settings, $session, $sku, wp_strip_all_tags( $item->get_name() ), $qty, $net / $qty, $rate, ++$n );
			if ( is_wp_error( $built ) ) {
				return $built;
			}
			$rows[] = $built;
		}
		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			$net = (float) $ship->get_total();
			if ( $net <= 0 ) {
				continue;
			}
			$rate = Hub_UBL::vat_percent( $ship );
			$built = self::line( $settings, $session, '', $ship->get_name() ? $ship->get_name() : __( 'Kargo', 'hub-entegrasyon' ), 1, $net, $rate, ++$n );
			if ( is_wp_error( $built ) ) {
				return $built;
			}
			$rows[] = $built;
		}
		if ( ! $rows ) {
			return new WP_Error( 'hub_dia_lines', __( 'Fatura satırı yok.', 'hub-entegrasyon' ) );
		}
		return $rows;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $session  Session.
	 * @param string $sku      SKU.
	 * @param string $name     Name.
	 * @param float  $qty      Qty.
	 * @param float  $price    Unit net.
	 * @param float  $rate     VAT.
	 * @param int    $n        Row.
	 * @return array|WP_Error
	 */
	protected static function line( $settings, $session, $sku, $name, $qty, $price, $rate, $n ) {
		$stock = null;
		if ( '' !== $sku ) {
			$list = self::liste(
				$settings,
				$session,
				'scf_stokkart_listele',
				array(
					array(
						'field'    => 'stokkartkodu',
						'operator' => '=',
						'value'    => $sku,
					),
				),
				1,
				array( 'birimisimleri' => true )
			);
			if ( ! is_wp_error( $list ) && $list ) {
				$stock = $list[0];
			}
		}
		$row = array(
			'_key_sis_depo_source' => array( 'depokodu' => (string) $settings['depo_kodu'] ),
			'_key_sis_doviz'       => array( 'adi' => 'TL' ),
			'anamiktar'            => self::money( $qty ),
			'miktar'               => self::money( $qty ),
			'birimfiyati'          => self::money( $price ),
			'yerelbirimfiyati'     => self::money( $price ),
			'dovizkuru'            => '1.000000',
			'kdv'                  => self::money( $rate ),
			'kdvdurumu'            => 'H',
			'sirano'               => $n * 10,
		);
		if ( '' !== (string) ( $settings['odeme_plani'] ?? '' ) ) {
			$row['_key_scf_odeme_plani'] = array( 'kodu' => (string) $settings['odeme_plani'] );
		}
		if ( $stock ) {
			$birim = isset( $stock['birimkeyleri'] ) ? (string) $stock['birimkeyleri'] : '';
			$birim = explode( '|', $birim );
			$row['kalemturu']               = 'MLZM';
			$row['_key_kalemturu']          = array( 'stokkartkodu' => $sku );
			$row['_key_scf_kalem_birimleri'] = isset( $birim[0] ) ? $birim[0] : 0;
			return $row;
		}
		$hizmet = (string) ( $settings['hizmet_kodu'] ?? '' );
		if ( '' === $hizmet ) {
			return new WP_Error( 'hub_dia_sku', sprintf( __( 'DİA stok kartı yok: %s. Hizmet kartı kodu da boş.', 'hub-entegrasyon' ), $sku ? $sku : $name ) );
		}
		$list = self::liste(
			$settings,
			$session,
			'scf_hizmetkart_listele',
			array(
				array(
					'field'    => 'hizmetkartkodu',
					'operator' => '=',
					'value'    => $hizmet,
				),
			),
			1,
			array( 'birimisimleri' => true )
		);
		if ( is_wp_error( $list ) ) {
			return $list;
		}
		if ( ! $list ) {
			return new WP_Error( 'hub_dia_hizmet', __( 'DİA hizmet kartı bulunamadı.', 'hub-entegrasyon' ) );
		}
		$birim = isset( $list[0]['birimkeyleri'] ) ? explode( '|', (string) $list[0]['birimkeyleri'] ) : array( 0 );
		$row['kalemturu']                = 'HZMT';
		$row['_key_kalemturu']           = array(
			'hizmetkartkodu' => $hizmet,
			'aciklama'       => $name,
		);
		$row['_key_scf_kalem_birimleri'] = $birim[0];
		return $row;
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $session  Session.
	 * @param string $senaryo  Scenario.
	 * @return string|WP_Error
	 */
	protected static function number( $settings, $session, $senaryo, $table = 'scf_fatura', $column = 'belgeno2', $template = 'FAT_S_FATURANO', $statu = 2, $kategori = 'F' ) {
		$res = self::call(
			$settings,
			'sis',
			'sis_numara_getir',
			array(
				'session_id'         => $session,
				'firma_kodu'         => (int) $settings['firma_kodu'],
				'donem_kodu'         => (int) ( $settings['donem_kodu'] ?? 0 ),
				'table_name'         => $table,
				'column_name'        => $column,
				'template_type'      => $template,
				'tarih'              => current_time( 'Y-m-d' ),
				'statu'              => $statu,
				'on_eki'             => '',
				'subekey'            => 0,
				'depokey'            => 0,
				'kasakey'            => 0,
				'kategori'           => $kategori,
				'efaturasenaryosu'   => $senaryo,
				'eirsaliyesenaryosu' => '',
				'esmmsenaryosu'      => '',
			),
			$session
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( empty( $res['result']['kod'] ) ) {
			return new WP_Error( 'hub_dia_no', __( 'DİA numara şablonu numara vermedi.', 'hub-entegrasyon' ) );
		}
		return (string) $res['result']['kod'];
	}

	/**
	 * @param array $settings Settings.
	 * @param string $session Session.
	 * @param string $service Service.
	 * @param array  $filters Filters.
	 * @param int    $limit   Limit.
	 * @param array  $params  Params.
	 * @return array|WP_Error
	 */
	protected static function liste( $settings, $session, $service, $filters, $limit, $params = array() ) {
		$res = self::call(
			$settings,
			'scf',
			$service,
			array(
				'session_id' => $session,
				'firma_kodu' => (int) $settings['firma_kodu'],
				'donem_kodu' => (int) ( $settings['donem_kodu'] ?? 0 ),
				'filters'    => $filters,
				'sorts'      => array(),
				'params'     => $params,
				'limit'      => $limit,
				'offset'     => 0,
			),
			$session
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return isset( $res['result'] ) && is_array( $res['result'] ) ? $res['result'] : array();
	}

	/**
	 * @param WC_Order $order    Order.
	 * @param array    $settings Settings.
	 * @return array<string,string>
	 */
	protected static function buyer( $order, $settings ) {
		$meta = (string) ( $settings['vkn_meta'] ?? 'vat_number' );
		$tax  = preg_replace( '/\D+/', '', (string) $order->get_meta( $meta ) );
		if ( strlen( $tax ) < 10 ) {
			$tax = '11111111111';
		}
		$name = $order->get_billing_company() ? $order->get_billing_company() : trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
		if ( strlen( $name ) < 2 ) {
			$name = 'Alici';
		}
		$alias = (string) $order->get_meta( 'efatura_alias' );
		if ( '' === $alias ) {
			$alias = (string) ( $settings['efatura_alias'] ?? '' );
		}
		if ( 10 !== strlen( $tax ) ) {
			$alias = '';
		}
		$il   = trim( (string) Hub_Place::il( $order, 'billing' ) );
		$ilce = trim( (string) Hub_Place::ilce( $order, 'billing' ) );
		return array(
			'tax'   => $tax,
			'unvan' => $name,
			'email' => (string) $order->get_billing_email(),
			'tel'   => preg_replace( '/\D+/', '', (string) $order->get_billing_phone() ),
			'adres' => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ),
			'il'    => $il ? $il : 'Istanbul',
			'ilce'  => $ilce ? $ilce : 'Merkez',
			'alias' => $alias,
		);
	}

	/**
	 * @param array  $settings Settings.
	 * @param string $module   sis or scf.
	 * @param string $service  Service or login.
	 * @param array  $body     Body under the service key.
	 * @param string $session  Session used to retry login.
	 * @return array|WP_Error
	 */
	protected static function call( $settings, $module, $service, $body, $session = '' ) {
		$server = strtolower( preg_replace( '/[^a-z0-9-]/i', '', (string) ( $settings['server'] ?? '' ) ) );
		if ( '' === $server || '' === (string) ( $settings['username'] ?? '' ) || '' === (string) ( $settings['password'] ?? '' ) ) {
			return new WP_Error( 'hub_dia_cfg', __( 'DİA sunucu, kullanıcı ve şifre gerekli.', 'hub-entegrasyon' ) );
		}
		$url  = 'https://' . $server . '.ws.dia.com.tr/api/v3/' . $module . '/json';
		$wrap = array( $service => $body );
		$res  = wp_remote_post(
			$url,
			array(
				'timeout' => 45,
				'headers' => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode( $wrap ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'hub_dia', __( 'DİA yanıtı okunamadı.', 'hub-entegrasyon' ) );
		}
		$code = isset( $data['code'] ) ? (string) $data['code'] : '';
		if ( '200' !== $code ) {
			$msg = isset( $data['msg'] ) ? (string) $data['msg'] : '';
			if ( '' !== $session && ( '401' === $code || false !== strpos( strtoupper( $msg ), 'SESSION' ) ) ) {
				delete_transient( 'hub_dia_' . md5( $server . '|' . (string) $settings['username'] ) );
				$again = self::session( $settings, true );
				if ( is_wp_error( $again ) ) {
					return $again;
				}
				$body['session_id'] = $again;
				return self::call( $settings, $module, $service, $body, '' );
			}
			if ( '' === $msg ) {
				$msg = sprintf( __( 'DİA yanıtı %s.', 'hub-entegrasyon' ), $code ? $code : (string) wp_remote_retrieve_response_code( $res ) );
			}
			return new WP_Error( 'hub_dia', $msg );
		}
		return $data;
	}

	/**
	 * @param float $n Number.
	 * @return string
	 */
	protected static function money( $n ) {
		return number_format( (float) $n, 6, '.', '' );
	}
}
