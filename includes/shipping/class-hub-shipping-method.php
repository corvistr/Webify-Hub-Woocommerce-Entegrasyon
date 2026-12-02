<?php
/**
 * WooCommerce shipping methods for hub carriers.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Shipping_Method' ) ) {
	return;
}

/**
 * Abstract hub shipping method.
 */
abstract class Hub_Shipping_Base extends WC_Shipping_Method {

	/**
	 * Hub integration id.
	 *
	 * @var string
	 */
	protected $hub_id = '';

	/**
	 * Constructor.
	 *
	 * @param int $instance_id Instance.
	 */
	public function __construct( $instance_id = 0 ) {
		$this->instance_id = absint( $instance_id );
		$this->supports    = array( 'shipping-zones', 'instance-settings' );
		$this->init();
	}

	/**
	 * Init.
	 */
	public function init() {
		$settings          = Hub_Settings::get( $this->hub_id );
		$this->enabled     = Hub_Settings::is_enabled( $this->hub_id ) ? 'yes' : 'no';
		$panel_title       = ! empty( $settings['method_title'] ) ? $settings['method_title'] : $this->method_title;
		$this->init_form_fields();
		$this->instance_form_fields['title']['default'] = $panel_title;
		$this->init_settings();
		$own               = $this->instance_id ? (string) $this->get_option( 'title', $panel_title ) : '';
		$this->title       = '' !== $own ? $own : $panel_title;
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Form fields.
	 */
	public function init_form_fields() {
		$this->instance_form_fields = array(
			'title' => array(
				'title'   => __( 'Başlık', 'hub-entegrasyon' ),
				'type'    => 'text',
				'default' => $this->method_title,
			),
			'cost'  => array(
				'title'       => __( 'Ücret', 'hub-entegrasyon' ),
				'type'        => 'text',
				'default'     => '',
				'description' => __( 'Boş bırakılırsa Entegrasyon Merkezi’ndeki varsayılan ücret kullanılır.', 'hub-entegrasyon' ),
			),
		);
	}

	/**
	 * Calculate.
	 *
	 * @param array $package Package.
	 */
	public function calculate_shipping( $package = array() ) {
		if ( ! Hub_Settings::is_enabled( $this->hub_id ) ) {
			return;
		}
		$settings = Hub_Settings::get( $this->hub_id );
		$mode     = isset( $settings['pricing_mode'] ) ? $settings['pricing_mode'] : 'flat';
		$cost     = (string) $this->get_option( 'cost', '' );
		$cost     = wc_format_decimal( '' !== trim( $cost ) ? $cost : ( $settings['method_cost'] ?? '0' ) );

		if ( 'flat' !== $mode ) {
			$dynamic = $this->dynamic_cost( $settings, $mode, $package );
			if ( null !== $dynamic ) {
				$cost = $dynamic;
			}
		}

		$free_above = isset( $settings['free_above'] ) ? (float) $settings['free_above'] : 0;
		if ( $free_above > 0 && isset( $package['contents_cost'] ) && (float) $package['contents_cost'] >= $free_above ) {
			$cost = 0;
		}

		$this->add_rate(
			array(
				'id'    => $this->get_rate_id(),
				'label' => $this->title,
				'cost'  => $cost,
			)
		);
	}

	/**
	 * Compute dynamic cost from pricing table.
	 *
	 * @param array  $settings Settings.
	 * @param string $mode     Pricing mode.
	 * @param array  $package  Package.
	 * @return float|null
	 */
	protected function dynamic_cost( $settings, $mode, $package ) {
		$table = isset( $settings['pricing_table'] ) ? $settings['pricing_table'] : '';
		if ( '' === $table ) {
			return null;
		}
		$json = json_decode( $table, true );
		if ( ! is_array( $json ) ) {
			return null;
		}
		$zones = isset( $json['zones'] ) && is_array( $json['zones'] ) ? $json['zones'] : array();
		if ( empty( $zones ) ) {
			return null;
		}

		$to   = isset( $package['destination'] ) && is_array( $package['destination'] ) ? $package['destination'] : array();
		$city = Hub_Place::resolve( $to['state'] ?? '', $to['city'] ?? '', $to['country'] ?? 'TR' )['il'];
		$city_fold = self::fold_city( $city );

		$desi = self::calc_desi( $package );

		$zone = null;
		$wildcard = null;
		foreach ( $zones as $z ) {
			$cities = isset( $z['cities'] ) && is_array( $z['cities'] ) ? $z['cities'] : array();
			if ( in_array( '*', $cities, true ) ) {
				$wildcard = $z;
				continue;
			}
			foreach ( $cities as $c ) {
				if ( self::fold_city( $c ) === $city_fold ) {
					$zone = $z;
					break 2;
				}
			}
		}
		if ( null === $zone ) {
			$zone = $wildcard;
		}
		if ( null === $zone ) {
			return null;
		}

		$base     = isset( $zone['base'] ) ? (float) $zone['base'] : 0;
		$per_desi = isset( $zone['per_desi'] ) ? (float) $zone['per_desi'] : 0;

		if ( 'city' === $mode ) {
			return $base;
		}
		if ( 'desi' === $mode ) {
			return $base + ( $desi * $per_desi );
		}
		return $base + ( $desi * $per_desi );
	}

	/**
	 * Calculate effective desi for package.
	 * Desi = L x W x H / 3000 (cm). Takes max of volumetric vs actual weight.
	 *
	 * @param array $package Package.
	 * @return float
	 */
	protected static function calc_desi( $package ) {
		$total_vol = 0;
		$total_kg  = 0;
		$items     = isset( $package['contents'] ) && is_array( $package['contents'] ) ? $package['contents'] : array();
		foreach ( $items as $item ) {
			$product = isset( $item['data'] ) ? $item['data'] : null;
			$qty     = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
			if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
				continue;
			}
			$l = (float) $product->get_length();
			$w = (float) $product->get_width();
			$h = (float) $product->get_height();
			$kg = (float) $product->get_weight();

			$dim_unit = get_option( 'woocommerce_dimension_unit' );
			if ( 'mm' === $dim_unit ) {
				$l /= 10; $w /= 10; $h /= 10;
			} elseif ( 'm' === $dim_unit ) {
				$l *= 100; $w *= 100; $h *= 100;
			} elseif ( 'in' === $dim_unit ) {
				$l *= 2.54; $w *= 2.54; $h *= 2.54;
			}

			if ( $l > 0 && $w > 0 && $h > 0 ) {
				$total_vol += ( $l * $w * $h / 3000 ) * $qty;
			}

			$wt_unit = get_option( 'woocommerce_weight_unit' );
			if ( 'g' === $wt_unit ) {
				$kg /= 1000;
			} elseif ( 'lbs' === $wt_unit ) {
				$kg *= 0.4536;
			} elseif ( 'oz' === $wt_unit ) {
				$kg *= 0.02835;
			}
			$total_kg += $kg * $qty;
		}
		return max( $total_vol, $total_kg, 1 );
	}

	/**
	 * Fold Turkish city name for comparison.
	 *
	 * @param string $city City.
	 * @return string
	 */
	protected static function fold_city( $city ) {
		$text = strtr(
			(string) $city,
			array(
				'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's',
				'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u',
				'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c',
			)
		);
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $text ), 'UTF-8' ) : strtolower( trim( $text ) );
	}

	/**
	 * Tracking URL for a carrier.
	 *
	 * @param string $carrier Carrier id.
	 * @param string $tracking Tracking number.
	 * @return string
	 */
	public static function tracking_url( $carrier, $tracking ) {
		$map = array(
			'yurtici'     => 'https://www.yurticikargo.com/tr/online-servisler/gonderi-sorgula?code=',
			'aras'        => 'https://kargotakip.araskargo.com.tr/mainpage.aspx?code=',
			'ptt'         => 'https://gonderitakip.ptt.gov.tr/Track/Verify?q=',
			'dhl'         => 'https://www.mngkargo.com.tr/gonderi-takip/?code=',
			'kolaygelsin' => 'https://www.kolaygelsin.com/gonderi-takip?trackingId=',
			'surat'       => 'https://www.suratkargo.com.tr/kargo-takip?code=',
		);
		if ( isset( $map[ $carrier ] ) ) {
			return $map[ $carrier ] . rawurlencode( $tracking );
		}
		return '';
	}
}

/**
 * Yurtiçi method.
 */
class Hub_Shipping_Yurtici extends Hub_Shipping_Base {
	protected $hub_id = 'yurtici';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_yurtici';
		$this->method_title       = __( 'Yurtiçi Kargo', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Yurtiçi Kargo', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}

/**
 * PTT method.
 */
class Hub_Shipping_Ptt extends Hub_Shipping_Base {
	protected $hub_id = 'ptt';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_ptt';
		$this->method_title       = __( 'PTT Kargo', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — PTT Kargo', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}

/**
 * Aras method.
 */
class Hub_Shipping_Aras extends Hub_Shipping_Base {
	protected $hub_id = 'aras';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_aras';
		$this->method_title       = __( 'Aras Kargo', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Aras Kargo', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}

/**
 * DHL eCommerce (MNG) method.
 */
class Hub_Shipping_Dhl extends Hub_Shipping_Base {
	protected $hub_id = 'dhl';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_dhl';
		$this->method_title       = __( 'DHL eCommerce', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — DHL eCommerce', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}

/**
 * Kolay Gelsin method.
 */
class Hub_Shipping_Kolaygelsin extends Hub_Shipping_Base {
	protected $hub_id = 'kolaygelsin';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_kolaygelsin';
		$this->method_title       = __( 'Kolay Gelsin', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Kolay Gelsin', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}

/**
 * Sürat method.
 */
class Hub_Shipping_Surat extends Hub_Shipping_Base {
	protected $hub_id = 'surat';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_surat';
		$this->method_title       = __( 'Sürat Kargo', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Sürat Kargo', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}

/**
 * HepsiJET method.
 */
class Hub_Shipping_Hepsijet extends Hub_Shipping_Base {
	protected $hub_id = 'hepsijet';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_hepsijet';
		$this->method_title       = __( 'HepsiJET', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — HepsiJET', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}

/**
 * Geliver method.
 */
class Hub_Shipping_Geliver extends Hub_Shipping_Base {
	protected $hub_id = 'geliver';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_geliver';
		$this->method_title       = __( 'Geliver', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Geliver', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}

/**
 * Navlungo method.
 */
class Hub_Shipping_Navlungo extends Hub_Shipping_Base {
	protected $hub_id = 'navlungo';

	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'hub_navlungo';
		$this->method_title       = __( 'Navlungo', 'hub-entegrasyon' );
		$this->method_description = __( 'Entegrasyon Merkezi — Navlungo', 'hub-entegrasyon' );
		parent::__construct( $instance_id );
	}
}
