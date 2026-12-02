<?php
/**
 * UBL-TR invoice XML from a WooCommerce order.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_UBL
 */
class Hub_UBL {

	/**
	 * Build invoice XML.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $settings Settings.
	 * @param array    $ctx Context: profile, uuid, belge_no, buyer_vkn, buyer_unvan, buyer_etiket.
	 * @return string
	 */
	public static function invoice( $order, $settings, $ctx ) {
		$uuid    = $ctx['uuid'];
		$no      = $ctx['belge_no'];
		$profile = $ctx['profile'];
		$date    = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$time    = $order->get_date_created() ? $order->get_date_created()->date_i18n( 'H:i:s' ) : gmdate( 'H:i:s' );
		$cur     = $order->get_currency() ?: 'TRY';
		if ( 'TRY' === $cur || 'TL' === $cur ) {
			$cur = 'TRY';
		}

		$lines_xml = '';
		$line_no   = 0;
		$tax_total = 0.0;
		$line_ext  = 0.0;
		$groups    = array();

		foreach ( Hub_Invoice_Row::items( $order ) as $item ) {
			++$line_no;
			$qty   = max( 1, (float) $item->get_quantity() );
			$line  = (float) $item->get_total();
			$tax   = (float) $item->get_total_tax();
			$unit  = $qty > 0 ? ( $line / $qty ) : $line;
			$rate  = self::vat_percent( $item );
			$line_ext += $line;
			$tax_total += $tax;
			self::add_tax_group( $groups, $rate, $line, $tax );
			$lines_xml .= self::invoice_line( $line_no, $item->get_name(), $qty, $unit, $line, $tax, $rate, $cur );
		}

		foreach ( $order->get_items( 'shipping' ) as $ship ) {
			++$line_no;
			$line = (float) $ship->get_total();
			$tax  = (float) $ship->get_total_tax();
			if ( $line <= 0 && $tax <= 0 ) {
				--$line_no;
				continue;
			}
			$rate = self::vat_percent( $ship );
			$line_ext += $line;
			$tax_total += $tax;
			self::add_tax_group( $groups, $rate, $line, $tax );
			$lines_xml .= self::invoice_line( $line_no, $ship->get_name() ?: __( 'Kargo', 'hub-entegrasyon' ), 1, $line, $line, $tax, $rate, $cur );
		}

		// Line totals already contain the coupon discount.
		$payable = $line_ext + $tax_total;
		$allow   = 0;

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>';
		$xml .= '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"';
		$xml .= ' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"';
		$xml .= ' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">';
		$xml .= '<cbc:UBLVersionID>2.1</cbc:UBLVersionID>';
		$xml .= '<cbc:CustomizationID>TR1.2</cbc:CustomizationID>';
		$xml .= '<cbc:ProfileID>' . self::x( $profile ) . '</cbc:ProfileID>';
		$xml .= '<cbc:ID>' . self::x( $no ) . '</cbc:ID>';
		$xml .= '<cbc:CopyIndicator>false</cbc:CopyIndicator>';
		$xml .= '<cbc:UUID>' . self::x( $uuid ) . '</cbc:UUID>';
		$xml .= '<cbc:IssueDate>' . self::x( $date ) . '</cbc:IssueDate>';
		$xml .= '<cbc:IssueTime>' . self::x( $time ) . '</cbc:IssueTime>';
		$xml .= '<cbc:InvoiceTypeCode>SATIS</cbc:InvoiceTypeCode>';
		$xml .= '<cbc:Note>' . self::x( sprintf( 'WooCommerce #%s', $order->get_order_number() ) ) . '</cbc:Note>';
		$xml .= '<cbc:DocumentCurrencyCode>' . self::x( $cur ) . '</cbc:DocumentCurrencyCode>';
		$xml .= '<cbc:LineCountNumeric>' . intval( $line_no ) . '</cbc:LineCountNumeric>';
		$xml .= self::supplier( $settings );
		$xml .= self::customer( $order, $ctx );
		$xml .= '<cac:TaxTotal><cbc:TaxAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $tax_total ) . '</cbc:TaxAmount>';
		foreach ( $groups as $group ) {
			$xml .= '<cac:TaxSubtotal><cbc:TaxableAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $group['net'] ) . '</cbc:TaxableAmount>';
			$xml .= '<cbc:TaxAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $group['tax'] ) . '</cbc:TaxAmount>';
			$xml .= '<cbc:Percent>' . self::amt( $group['rate'] ) . '</cbc:Percent>';
			$xml .= '<cac:TaxCategory><cac:TaxScheme><cbc:Name>KDV</cbc:Name><cbc:TaxTypeCode>0015</cbc:TaxTypeCode></cac:TaxScheme></cac:TaxCategory></cac:TaxSubtotal>';
		}
		$xml .= '</cac:TaxTotal>';
		$xml .= '<cac:LegalMonetaryTotal>';
		$xml .= '<cbc:LineExtensionAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $line_ext ) . '</cbc:LineExtensionAmount>';
		$xml .= '<cbc:TaxExclusiveAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $line_ext - $allow ) . '</cbc:TaxExclusiveAmount>';
		$xml .= '<cbc:TaxInclusiveAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $payable ) . '</cbc:TaxInclusiveAmount>';
		$xml .= '<cbc:AllowanceTotalAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $allow ) . '</cbc:AllowanceTotalAmount>';
		$xml .= '<cbc:PayableAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $payable ) . '</cbc:PayableAmount>';
		$xml .= '</cac:LegalMonetaryTotal>';
		$xml .= $lines_xml;
		$xml .= '</Invoice>';
		return $xml;
	}

	/**
	 * Supplier party.
	 *
	 * @param array $s Settings.
	 * @return string
	 */
	protected static function supplier( $s ) {
		$vkn  = preg_replace( '/\D+/', '', (string) $s['vkn'] );
		$sch  = 11 === strlen( $vkn ) ? 'TCKN' : 'VKN';
		$xml  = '<cac:AccountingSupplierParty><cac:Party>';
		$xml .= '<cbc:WebsiteURI>' . self::x( home_url( '/' ) ) . '</cbc:WebsiteURI>';
		$xml .= '<cac:PartyIdentification><cbc:ID schemeID="' . $sch . '">' . self::x( $vkn ) . '</cbc:ID></cac:PartyIdentification>';
		if ( ! empty( $s['unvan'] ) ) {
			$xml .= '<cac:PartyName><cbc:Name>' . self::x( $s['unvan'] ) . '</cbc:Name></cac:PartyName>';
		}
		$xml .= '<cac:PostalAddress>';
		$xml .= '<cbc:StreetName>' . self::x( $s['adres'] ) . '</cbc:StreetName>';
		$xml .= '<cbc:CitySubdivisionName>' . self::x( $s['ilce'] ) . '</cbc:CitySubdivisionName>';
		$xml .= '<cbc:CityName>' . self::x( $s['il'] ) . '</cbc:CityName>';
		$xml .= '<cac:Country><cbc:Name>Türkiye</cbc:Name></cac:Country></cac:PostalAddress>';
		$xml .= '<cac:PartyTaxScheme><cbc:RegistrationName>' . self::x( $s['unvan'] ) . '</cbc:RegistrationName>';
		$xml .= '<cac:TaxScheme><cbc:Name>' . self::x( $s['vergi_dairesi'] ?: $s['unvan'] ) . '</cbc:Name></cac:TaxScheme></cac:PartyTaxScheme>';
		$xml .= '<cac:Contact>';
		if ( ! empty( $s['telefon'] ) ) {
			$xml .= '<cbc:Telephone>' . self::x( $s['telefon'] ) . '</cbc:Telephone>';
		}
		if ( ! empty( $s['email'] ) ) {
			$xml .= '<cbc:ElectronicMail>' . self::x( $s['email'] ) . '</cbc:ElectronicMail>';
		}
		$xml .= '</cac:Contact></cac:Party></cac:AccountingSupplierParty>';
		return $xml;
	}

	/**
	 * Customer party.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $ctx Context.
	 * @return string
	 */
	protected static function customer( $order, $ctx ) {
		$vkn   = preg_replace( '/\D+/', '', (string) ( $ctx['buyer_vkn'] ?? '' ) );
		$name  = $ctx['buyer_unvan'] ?: ( $order->get_billing_company() ?: trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) );
		$sch   = 10 === strlen( $vkn ) ? 'VKN' : 'TCKN';
		if ( strlen( $vkn ) < 10 ) {
			$vkn = '11111111111';
			$sch = 'TCKN';
		}
		$city = Hub_Place::il( $order, 'billing' );
		$town = Hub_Place::ilce( $order, 'billing' );
		$addr = trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() );

		$xml  = '<cac:AccountingCustomerParty><cac:Party>';
		$xml .= '<cac:PartyIdentification><cbc:ID schemeID="' . $sch . '">' . self::x( $vkn ) . '</cbc:ID></cac:PartyIdentification>';
		$xml .= '<cac:PartyName><cbc:Name>' . self::x( $name ) . '</cbc:Name></cac:PartyName>';
		$xml .= '<cac:PostalAddress><cbc:StreetName>' . self::x( $addr ) . '</cbc:StreetName>';
		$xml .= '<cbc:CitySubdivisionName>' . self::x( $town ) . '</cbc:CitySubdivisionName>';
		$xml .= '<cbc:CityName>' . self::x( $city ) . '</cbc:CityName>';
		$xml .= '<cac:Country><cbc:Name>Türkiye</cbc:Name></cac:Country></cac:PostalAddress>';
		$xml .= '<cac:PartyTaxScheme><cbc:RegistrationName>' . self::x( $name ) . '</cbc:RegistrationName>';
		$xml .= '<cac:TaxScheme><cbc:Name>-</cbc:Name></cac:TaxScheme></cac:PartyTaxScheme>';
		$xml .= '<cac:Contact>';
		if ( $order->get_billing_phone() ) {
			$xml .= '<cbc:Telephone>' . self::x( $order->get_billing_phone() ) . '</cbc:Telephone>';
		}
		if ( $order->get_billing_email() ) {
			$xml .= '<cbc:ElectronicMail>' . self::x( $order->get_billing_email() ) . '</cbc:ElectronicMail>';
		}
		$xml .= '</cac:Contact></cac:Party></cac:AccountingCustomerParty>';
		return $xml;
	}

	/**
	 * Invoice line.
	 *
	 * @param int    $n Line.
	 * @param string $name Name.
	 * @param float  $qty Qty.
	 * @param float  $unit Unit.
	 * @param float  $ext Ext.
	 * @param float  $tax Tax.
	 * @param float  $rate Rate.
	 * @param string $cur Currency.
	 * @return string
	 */
	protected static function invoice_line( $n, $name, $qty, $unit, $ext, $tax, $rate, $cur ) {
		$xml  = '<cac:InvoiceLine>';
		$xml .= '<cbc:ID>' . intval( $n ) . '</cbc:ID>';
		$xml .= '<cbc:InvoicedQuantity unitCode="C62">' . self::amt( $qty ) . '</cbc:InvoicedQuantity>';
		$xml .= '<cbc:LineExtensionAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $ext ) . '</cbc:LineExtensionAmount>';
		$xml .= '<cac:TaxTotal><cbc:TaxAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $tax ) . '</cbc:TaxAmount>';
		$xml .= '<cac:TaxSubtotal><cbc:TaxableAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $ext ) . '</cbc:TaxableAmount>';
		$xml .= '<cbc:TaxAmount currencyID="' . self::x( $cur ) . '">' . self::amt( $tax ) . '</cbc:TaxAmount>';
		$xml .= '<cbc:Percent>' . self::amt( $rate ) . '</cbc:Percent>';
		$xml .= '<cac:TaxCategory><cac:TaxScheme><cbc:Name>KDV</cbc:Name><cbc:TaxTypeCode>0015</cbc:TaxTypeCode></cac:TaxScheme></cac:TaxCategory>';
		$xml .= '</cac:TaxSubtotal></cac:TaxTotal>';
		$xml .= '<cac:Item><cbc:Name>' . self::x( wp_strip_all_tags( $name ) ) . '</cbc:Name></cac:Item>';
		$xml .= '<cac:Price><cbc:PriceAmount currencyID="' . self::x( $cur ) . '">' . number_format( (float) $unit, 8, '.', '' ) . '</cbc:PriceAmount></cac:Price>';
		$xml .= '</cac:InvoiceLine>';
		return $xml;
	}

	/**
	 * Amount.
	 *
	 * @param float $n Number.
	 * @return string
	 */
	protected static function amt( $n ) {
		return number_format( (float) $n, 2, '.', '' );
	}

	/**
	 * Escape.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	protected static function x( $v ) {
		return htmlspecialchars( (string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * KDV percent stored on the WooCommerce line.
	 *
	 * @param WC_Order_Item $item Line.
	 * @return float
	 */
	public static function vat_percent( $item ) {
		if ( is_object( $item ) && method_exists( $item, 'get_taxes' ) && class_exists( 'WC_Tax' ) ) {
			$taxes = $item->get_taxes();
			if ( is_array( $taxes ) && ! empty( $taxes['total'] ) ) {
				foreach ( $taxes['total'] as $rate_id => $amount ) {
					// Rates that did not apply to this line are stored empty.
					if ( ! $rate_id || null === $amount || '' === $amount ) {
						continue;
					}
					$raw = WC_Tax::get_rate_percent( $rate_id );
					if ( ! is_string( $raw ) || '' === $raw ) {
						continue;
					}
					$num = (float) str_replace( ',', '.', str_replace( '%', '', $raw ) );
					return self::clean_percent( $num );
				}
			}
		}
		$net = ( is_object( $item ) && method_exists( $item, 'get_total' ) ) ? (float) $item->get_total() : 0;
		$tax = ( is_object( $item ) && method_exists( $item, 'get_total_tax' ) ) ? (float) $item->get_total_tax() : 0;
		if ( $net <= 0 ) {
			return 0;
		}
		$num = ( $tax / $net ) * 100;
		// A one-kuruş rounding on a small line must not turn 20 into 20,05.
		if ( abs( $num - round( $num ) ) <= ( 1 / $net ) + 0.01 ) {
			return (float) round( $num );
		}
		return self::clean_percent( $num );
	}

	/**
	 * @param array $groups Groups.
	 * @param float $rate Rate.
	 * @param float $net Net.
	 * @param float $tax Tax.
	 */
	protected static function add_tax_group( &$groups, $rate, $net, $tax ) {
		$key = (string) $rate;
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array(
				'rate' => $rate,
				'net'  => 0,
				'tax'  => 0,
			);
		}
		$groups[ $key ]['net'] += $net;
		$groups[ $key ]['tax'] += $tax;
	}

	/**
	 * @param float $num Percent.
	 * @return float
	 */
	protected static function clean_percent( $num ) {
		$num = round( (float) $num, 2 );
		if ( abs( $num - round( $num ) ) < 0.001 ) {
			return (float) round( $num );
		}
		return $num;
	}
}
