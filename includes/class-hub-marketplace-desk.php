<?php
/**
 * Marketplace order desk: channel split and invoice from an enabled provider.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Marketplace_Desk
 */
class Hub_Marketplace_Desk {

	/**
	 * Recent orders with channel and invoice state.
	 *
	 * @return array<string,mixed>
	 */
	public static function list_orders() {
		$orders = array();
		if ( function_exists( 'wc_get_orders' ) ) {
			$found = wc_get_orders(
				array(
					'limit'   => 40,
					'orderby' => 'date',
					'order'   => 'DESC',
					'status'  => array( 'processing', 'completed', 'on-hold' ),
				)
			);
			foreach ( $found as $order ) {
				$orders[] = self::row( $order );
			}
		}
		return array(
			'orders'   => $orders,
			'invoices' => self::invoice_providers(),
		);
	}

	/**
	 * Create an invoice with one enabled provider.
	 *
	 * @param int    $order_id Order id.
	 * @param string $provider Integration id.
	 * @return array|WP_Error
	 */
	public static function invoice( $order_id, $provider ) {
		$provider = sanitize_key( $provider );
		$allowed  = wp_list_pluck( self::invoice_providers(), 'id' );
		if ( ! in_array( $provider, $allowed, true ) ) {
			return new WP_Error( 'hub_invoice_off', __( 'Bu fatura kartı kapalı.', 'hub-entegrasyon' ) );
		}
		if ( 'qnb_esolutions' === $provider ) {
			require_once HUB_PATH . 'includes/invoice/class-hub-invoice-service.php';
			return Hub_Invoice_Service::create_for_order( $order_id );
		}
		if ( 'gib_earsiv' === $provider ) {
			return Hub_Loader::create_gib_for_order( $order_id );
		}
		if ( 'bizimhesap' === $provider ) {
			return Hub_Loader::create_bizimhesap_for_order( $order_id );
		}
		if ( 'parasut' === $provider ) {
			return Hub_Loader::create_parasut_for_order( $order_id );
		}
		if ( 'birfatura' === $provider ) {
			return Hub_Loader::create_birfatura_for_order( $order_id );
		}
		if ( 'trendyol_efaturam' === $provider ) {
			return Hub_Loader::create_tyf_for_order( $order_id );
		}
		if ( 'hb_efaturam' === $provider ) {
			return Hub_Loader::create_hbf_for_order( $order_id );
		}
		if ( 'dia' === $provider ) {
			return Hub_Loader::create_dia_for_order( $order_id );
		}
		if ( 'kolaybi' === $provider ) {
			return Hub_Loader::create_kolaybi_for_order( $order_id );
		}
		if ( 'uyumsoft' === $provider ) {
			return Hub_Loader::create_uyumsoft_for_order( $order_id );
		}
		return new WP_Error( 'hub_invoice_off', __( 'Bu fatura kartı kapalı.', 'hub-entegrasyon' ) );
	}

	/**
	 * @param WC_Order $order Order.
	 * @return array<string,mixed>
	 */
	protected static function row( $order ) {
		$channel = 'shop';
		$ref     = '';
		if ( $order->get_meta( '_hub_ty_order' ) ) {
			$channel = 'trendyol';
			$ref     = (string) $order->get_meta( '_hub_ty_order' );
		} elseif ( $order->get_meta( '_hub_hb_order' ) ) {
			$channel = 'hepsiburada';
			$ref     = (string) $order->get_meta( '_hub_hb_order' );
		} elseif ( $order->get_meta( '_hub_cs_order' ) ) {
			$channel = 'ciceksepeti';
			$ref     = (string) $order->get_meta( '_hub_cs_order' );
		} elseif ( $order->get_meta( '_hub_az_order' ) ) {
			$channel = 'amazon';
			$ref     = (string) $order->get_meta( '_hub_az_order' );
		} elseif ( $order->get_meta( '_hub_n11_order' ) ) {
			$channel = 'n11';
			$ref     = (string) $order->get_meta( '_hub_n11_order' );
		} elseif ( $order->get_meta( '_hub_idf_order' ) ) {
			$channel = 'idefix';
			$ref     = (string) $order->get_meta( '_hub_idf_order' );
		} elseif ( $order->get_meta( '_hub_shopier_order' ) ) {
			$channel = 'shopier';
			$ref     = (string) $order->get_meta( '_hub_shopier_order' );
		}
		$created = $order->get_date_created();
		return array(
			'id'           => $order->get_id(),
			'number'       => $order->get_order_number(),
			'channel'      => $channel,
			'channelLabel' => self::channel_label( $channel ),
			'ref'          => $ref,
			'total'        => wp_strip_all_tags( $order->get_formatted_order_total() ),
			'status'       => wc_get_order_status_name( $order->get_status() ),
			'date'         => $created ? $created->date_i18n( 'd.m.Y H:i' ) : '',
			'invoice'      => self::invoice_label( $order ),
			'invoiced'     => '' !== self::invoice_label( $order ),
		);
	}

	/**
	 * @param string $channel Channel id.
	 * @return string
	 */
	protected static function channel_label( $channel ) {
		if ( 'trendyol' === $channel ) {
			return 'Trendyol';
		}
		if ( 'hepsiburada' === $channel ) {
			return 'Hepsiburada';
		}
		if ( 'ciceksepeti' === $channel ) {
			return 'Çiçeksepeti';
		}
		if ( 'amazon' === $channel ) {
			return 'Amazon';
		}
		if ( 'n11' === $channel ) {
			return 'n11';
		}
		if ( 'idefix' === $channel ) {
			return 'idefix';
		}
		if ( 'shopier' === $channel ) {
			return 'Shopier';
		}
		return __( 'Mağaza', 'hub-entegrasyon' );
	}

	/**
	 * @param WC_Order $order Order.
	 * @return string
	 */
	protected static function invoice_label( $order ) {
		if ( $order->get_meta( '_hub_tyf_uuid' ) ) {
			$no = (string) $order->get_meta( '_hub_tyf_no' );
			return 'Trendyol E-Faturam' . ( $no ? ' ' . $no : '' );
		}
		if ( $order->get_meta( '_hub_hbf_uuid' ) ) {
			return 'Hepsiburada e-Faturam';
		}
		if ( $order->get_meta( '_hub_dia_key' ) ) {
			$no = (string) $order->get_meta( '_hub_dia_no' );
			return 'DİA' . ( $no ? ' ' . $no : '' );
		}
		if ( $order->get_meta( '_hub_kb_uuid' ) || $order->get_meta( '_hub_kb_no' ) ) {
			$no = (string) $order->get_meta( '_hub_kb_no' );
			return 'KolayBi' . ( $no ? ' ' . $no : '' );
		}
		if ( $order->get_meta( '_hub_uy_uuid' ) ) {
			$no = (string) $order->get_meta( '_hub_uy_no' );
			return 'Uyumsoft' . ( $no ? ' ' . $no : '' );
		}
		if ( $order->get_meta( '_hub_parasut_no' ) || $order->get_meta( '_hub_parasut_invoice' ) ) {
			$no = (string) $order->get_meta( '_hub_parasut_no' );
			return 'Paraşüt' . ( $no ? ' ' . $no : '' );
		}
		if ( $order->get_meta( '_hub_bf_uuid' ) ) {
			$no = (string) $order->get_meta( '_hub_bf_no' );
			return 'BirFatura' . ( $no ? ' ' . $no : '' );
		}
		if ( $order->get_meta( '_hub_bh_guid' ) ) {
			return 'BizimHesap';
		}
		if ( $order->get_meta( '_hub_gib_uuid' ) ) {
			return 'GİB';
		}
		if ( $order->get_meta( '_hub_invoice_no' ) || $order->get_meta( '_hub_invoice_oid' ) ) {
			$no = (string) $order->get_meta( '_hub_invoice_no' );
			return 'QNB' . ( $no ? ' ' . $no : '' );
		}
		return '';
	}

	/**
	 * @return array<int,array<string,string>>
	 */
	protected static function invoice_providers() {
		$out = array();
		foreach ( Hub_Registry::all() as $meta ) {
			if ( 'invoice' !== $meta['type'] || 'ready' !== $meta['status'] ) {
				continue;
			}
			if ( ! Hub_Settings::is_enabled( $meta['id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'   => $meta['id'],
				'name' => $meta['name'],
			);
		}
		return $out;
	}
}
