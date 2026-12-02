<?php
/**
 * e-Fatura / e-Arşiv business flow (QNB eSolutions flowchart).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Invoice_Service
 */
class Hub_Invoice_Service {

	/**
	 * Create invoice for an order.
	 *
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_for_order( $order_id ) {
		if ( ! Hub_Settings::is_enabled( 'qnb_esolutions' ) ) {
			return new WP_Error( 'hub_off', __( 'QNB E-Solution (Dijital Köprü) kapalı.', 'hub-entegrasyon' ) );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_invoice_oid' ) || $order->get_meta( '_hub_invoice_uuid' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten fatura var.', 'hub-entegrasyon' ) );
		}

		$gate = Hub_Invoice_Row::gate( $order, 'qnb_esolutions' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		require_once HUB_PATH . 'includes/api/class-hub-api-qnb-esolutions.php';
		require_once HUB_PATH . 'includes/invoice/class-hub-ubl.php';

		$settings = Hub_Settings::get( 'qnb_esolutions' );
		$buyer    = self::buyer_vkn( $order, $settings );
		$uuid     = wp_generate_uuid4();
		$belge_no = self::belge_no( $order, $settings );
		$mukellef = null;

		if ( $buyer ) {
			$mukellef = Hub_API_Qnb_Esolutions::efatura_kullanici_bilgisi( $settings, $buyer );
			if ( is_wp_error( $mukellef ) ) {
				// No answer is not "not a taxpayer": an e-Arşiv for an e-Fatura payer is invalid.
				if ( 'hub_efatura' !== $mukellef->get_error_code() ) {
					Hub_Logger::add( 'qnb_esolutions', 'error', sprintf( __( 'Sipariş #%1$s mükellef sorgusu: %2$s', 'hub-entegrasyon' ), $order_id, $mukellef->get_error_message() ) );
					return $mukellef;
				}
				$mukellef = null;
			}
		}

		$issue = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'YmdHis' ) : gmdate( 'YmdHis' );
		$use_efatura = false;
		if ( $mukellef && ! empty( $mukellef['etiket'] ) ) {
			$kayit = preg_replace( '/\D+/', '', (string) ( $mukellef['kayitZamani'] ?? '' ) );
			$use_efatura = ! $kayit || $issue >= str_pad( $kayit, 14, '0' );
		}

		$ctx = array(
			'uuid'         => $uuid,
			'belge_no'     => $belge_no,
			'profile'      => $use_efatura ? ( $settings['profile'] ?: 'TEMELFATURA' ) : 'EARSIVFATURA',
			'buyer_vkn'    => $buyer,
			'buyer_unvan'  => is_array( $mukellef ) ? ( $mukellef['unvan'] ?? '' ) : '',
			'buyer_etiket' => is_array( $mukellef ) ? ( $mukellef['etiket'] ?? '' ) : '',
		);

		$ubl = Hub_UBL::invoice( $order, $settings, $ctx );

		if ( $use_efatura ) {
			$oid = Hub_API_Qnb_Esolutions::belge_gonder_ext(
				$settings,
				'FATURA_UBL',
				$belge_no,
				$ubl,
				array(
					'alanEtiket'     => $ctx['buyer_etiket'],
					'gonderenEtiket' => $settings['gb_etiket'] ?? '',
				)
			);
			if ( is_wp_error( $oid ) ) {
				return $oid;
			}

			$order->update_meta_data( '_hub_invoice_type', 'efatura' );
			$order->update_meta_data( '_hub_invoice_oid', $oid );
			$order->update_meta_data( '_hub_invoice_no', $belge_no );
			$order->update_meta_data( '_hub_invoice_uuid', $uuid );
			$order->update_meta_data( '_hub_invoice_durum', '1' );
			$order->update_meta_data( '_hub_invoice_poll', 'yes' === ( $settings['cron_sync'] ?? 'yes' ) ? 'yes' : 'no' );
			$order->save();
			$order->add_order_note( sprintf( __( 'e-Fatura kuyruğa alındı. OID: %s', 'hub-entegrasyon' ), $oid ) );
		Hub_Logger::add( 'qnb_esolutions', 'success', sprintf( __( 'Sipariş #%s e-Fatura OID %s', 'hub-entegrasyon' ), $order_id, $oid ) );

			self::poll_order( $order );

			return array(
				'message' => sprintf( __( 'e-Fatura gönderildi (OID %s). Durum cron ile izlenir.', 'hub-entegrasyon' ), $oid ),
				'type'    => 'efatura',
				'oid'     => $oid,
			);
		}

		$earsiv = Hub_API_Qnb_Esolutions::fatura_olustur( $settings, $uuid, $ubl );
		if ( is_wp_error( $earsiv ) ) {
			return $earsiv;
		}

		$order->update_meta_data( '_hub_invoice_type', 'earsiv' );
		$order->update_meta_data( '_hub_invoice_uuid', $earsiv['uuid'] );
		$order->update_meta_data( '_hub_invoice_no', $earsiv['faturaNo'] );
		$order->update_meta_data( '_hub_invoice_url', $earsiv['faturaURL'] );
		$order->update_meta_data( '_hub_invoice_durum', '3' );
		$order->update_meta_data( '_hub_invoice_poll', 'no' );
		$order->save();
		$order->add_order_note( sprintf( __( 'e-Arşiv fatura oluştu: %s', 'hub-entegrasyon' ), $earsiv['faturaNo'] ) );
		Hub_Logger::add( 'qnb_esolutions', 'success', sprintf( __( 'Sipariş #%s e-Arşiv %s', 'hub-entegrasyon' ), $order_id, $earsiv['faturaNo'] ) );

		return array(
			'message' => sprintf( __( 'e-Arşiv fatura kesildi: %s', 'hub-entegrasyon' ), $earsiv['faturaNo'] ?: $uuid ),
			'type'    => 'earsiv',
			'uuid'    => $earsiv['uuid'],
		);
	}

	/**
	 * Poll outgoing e-Fatura status (flowchart).
	 *
	 * @param WC_Order $order Order.
	 * @return array|WP_Error|null
	 */
	public static function poll_order( $order ) {
		if ( 'efatura' !== $order->get_meta( '_hub_invoice_type' ) ) {
			return null;
		}
		$oid = $order->get_meta( '_hub_invoice_oid' );
		if ( ! $oid ) {
			return null;
		}

		require_once HUB_PATH . 'includes/api/class-hub-api-qnb-esolutions.php';
		$settings = Hub_Settings::get( 'qnb_esolutions' );
		$status   = Hub_API_Qnb_Esolutions::giden_belge_durum( $settings, $oid, 'OID', 'FATURA' );
		if ( is_wp_error( $status ) ) {
			Hub_Logger::add( 'qnb_esolutions', 'error', $status->get_error_message() );
			return $status;
		}

		$durum     = (string) ( $status['durum'] ?? '' );
		$ulasti    = filter_var( $status['ulastiMi'] ?? false, FILTER_VALIDATE_BOOLEAN );
		$retry     = filter_var( $status['yenidenGonderilebilirMi'] ?? false, FILTER_VALIDATE_BOOLEAN );
		$yanit     = (string) ( $status['yanitDurumu'] ?? '' );
		$aciklama  = $status['gonderimCevabiDetayi'] ?? ( $status['yanitDetayi'] ?? '' );

		$order->update_meta_data( '_hub_invoice_durum', $durum );
		$order->update_meta_data( '_hub_invoice_ettn', $status['ettn'] ?? '' );
		$order->update_meta_data( '_hub_invoice_status_json', wp_json_encode( $status ) );

		if ( '2' === $durum ) {
			$order->update_meta_data( '_hub_invoice_poll', 'no' );
			$order->add_order_note( sprintf( __( 'e-Fatura işleme hatası: %s — belgeGonderExt ile yeniden gönderin.', 'hub-entegrasyon' ), $aciklama ) );
			Hub_Logger::add( 'qnb_esolutions', 'error', sprintf( __( 'OID %s durum 2: %s', 'hub-entegrasyon' ), $oid, $aciklama ) );
		} elseif ( $ulasti || '-1' === $yanit || '2' === $yanit ) {
			$order->update_meta_data( '_hub_invoice_poll', 'no' );
			$order->add_order_note( sprintf( __( 'e-Fatura tamamlandı. ETTN: %s', 'hub-entegrasyon' ), $status['ettn'] ?? '' ) );
		} elseif ( '1' === $yanit ) {
			$order->update_meta_data( '_hub_invoice_poll', 'no' );
			$order->add_order_note( sprintf( __( 'e-Fatura alıcı tarafından reddedildi: %s', 'hub-entegrasyon' ), $aciklama ) );
		} elseif ( $retry ) {
			$order->add_order_note( __( 'e-Fatura yeniden gönderilebilir (belgeleriTekrarGonder).', 'hub-entegrasyon' ) );
		} elseif ( in_array( $durum, array( '1', '3' ), true ) && '0' === $yanit ) {
			$order->update_meta_data( '_hub_invoice_poll', 'yes' );
		} elseif ( in_array( $durum, array( '1' ), true ) ) {
			$order->update_meta_data( '_hub_invoice_poll', 'yes' );
		}

		$order->save();
		return $status;
	}

	/**
	 * Cron: poll pending invoices.
	 */
	public static function cron_poll() {
		if ( ! Hub_Settings::is_enabled( 'qnb_esolutions' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'qnb_esolutions' );
		if ( 'yes' !== ( $settings['cron_sync'] ?? 'yes' ) ) {
			return;
		}
		$orders = wc_get_orders(
			array(
				'limit'      => 15,
				'meta_key'   => '_hub_invoice_poll',
				'meta_value' => 'yes',
			)
		);
		foreach ( $orders as $order ) {
			self::poll_order( $order );
		}
	}

	/**
	 * Buyer tax id from order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @return string
	 */
	public static function buyer_vkn( $order, $settings ) {
		$keys = array_filter(
			array(
				$settings['vkn_meta'] ?? '',
				'vat_number',
				'_vat_number',
				'billing_vat',
				'_billing_vat_number',
				'_billing_tax_id',
				'tax_id',
			)
		);
		foreach ( array_unique( $keys ) as $key ) {
			$val = preg_replace( '/\D+/', '', (string) $order->get_meta( $key ) );
			if ( strlen( $val ) >= 10 ) {
				return $val;
			}
		}
		return '';
	}

	/**
	 * Local invoice number (AAA + YYYY + 9 digits).
	 *
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @return string
	 */
	protected static function belge_no( $order, $settings ) {
		$seri = strtoupper( preg_replace( '/[^A-Z]/', '', (string) ( $settings['fatura_seri'] ?: 'WEB' ) ) );
		$seri = substr( str_pad( $seri, 3, 'X' ), 0, 3 );
		return $seri . gmdate( 'Y' ) . str_pad( (string) $order->get_id(), 9, '0', STR_PAD_LEFT );
	}
}
