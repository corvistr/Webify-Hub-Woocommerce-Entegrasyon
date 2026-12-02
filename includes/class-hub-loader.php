<?php
/**
 * WooCommerce module loader.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Loader
 */
class Hub_Loader {

	/**
	 * Hooks.
	 */
	public static function register() {
		require_once HUB_PATH . 'includes/class-hub-cicekci.php';
		Hub_Cicekci::register();
		require_once HUB_PATH . 'includes/class-hub-havale.php';
		Hub_Havale::register();
		require_once HUB_PATH . 'includes/class-hub-discount.php';
		Hub_Discount::register();
		require_once HUB_PATH . 'includes/class-hub-addon.php';
		Hub_Addon::register();
		require_once HUB_PATH . 'includes/class-hub-price-adjust.php';
		Hub_Price_Adjust::register();
		require_once HUB_PATH . 'includes/class-hub-analytics.php';
		Hub_Analytics::register();
		require_once HUB_PATH . 'includes/class-hub-otp.php';
		Hub_Otp::register();
		require_once HUB_PATH . 'includes/class-hub-passkey.php';
		Hub_Passkey::register();
		require_once HUB_PATH . 'includes/class-hub-captcha.php';
		Hub_Captcha::register();
		require_once HUB_PATH . 'includes/class-hub-ssl.php';
		Hub_Ssl::register();
		require_once HUB_PATH . 'includes/class-hub-forms.php';
		Hub_Forms::register();
		require_once HUB_PATH . 'includes/gateways/class-hub-pay-guard.php';
		Hub_Pay_Guard::register();
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'gateways' ) );
		add_filter( 'woocommerce_shipping_methods', array( __CLASS__, 'shipping_methods' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 20, 4 );
		add_action( 'hub_entegrasyon_tracking_cron', array( __CLASS__, 'cron_tracking' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'customer_tracking_button' ) );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email_tracking_link' ), 20, 3 );
		require_once HUB_PATH . 'includes/marketplace/class-hub-market-kit.php';
		require_once HUB_PATH . 'includes/class-hub-place.php';
		require_once HUB_PATH . 'includes/class-hub-mail-kit.php';
		require_once HUB_PATH . 'includes/invoice/class-hub-invoice-row.php';
		add_filter( 'woocommerce_duplicate_product_exclude_meta', array( 'Hub_Market_Kit', 'duplicate_meta' ) );
		require_once HUB_PATH . 'includes/marketplace/class-hub-trendyol-sync.php';
		add_action( 'woocommerce_update_product', array( 'Hub_Trendyol_Sync', 'enqueue' ) );
		add_action( 'woocommerce_product_set_stock', array( 'Hub_Trendyol_Sync', 'on_stock' ) );
		add_action( 'woocommerce_variation_set_stock', array( 'Hub_Trendyol_Sync', 'on_stock' ) );
		add_action( 'hub_trendyol_flush', array( 'Hub_Trendyol_Sync', 'flush_stock' ) );
		require_once HUB_PATH . 'includes/marketplace/class-hub-hepsiburada-sync.php';
		add_action( 'woocommerce_update_product', array( 'Hub_Hepsiburada_Sync', 'enqueue' ) );
		add_action( 'woocommerce_product_set_stock', array( 'Hub_Hepsiburada_Sync', 'on_stock' ) );
		add_action( 'woocommerce_variation_set_stock', array( 'Hub_Hepsiburada_Sync', 'on_stock' ) );
		add_action( 'hub_hepsiburada_flush', array( 'Hub_Hepsiburada_Sync', 'flush_stock' ) );
		require_once HUB_PATH . 'includes/marketplace/class-hub-ciceksepeti-sync.php';
		add_action( 'woocommerce_update_product', array( 'Hub_Ciceksepeti_Sync', 'enqueue' ) );
		add_action( 'woocommerce_product_set_stock', array( 'Hub_Ciceksepeti_Sync', 'on_stock' ) );
		add_action( 'woocommerce_variation_set_stock', array( 'Hub_Ciceksepeti_Sync', 'on_stock' ) );
		add_action( 'hub_ciceksepeti_flush', array( 'Hub_Ciceksepeti_Sync', 'flush_stock' ) );
		require_once HUB_PATH . 'includes/marketplace/class-hub-amazon-sync.php';
		add_action( 'woocommerce_update_product', array( 'Hub_Amazon_Sync', 'enqueue' ) );
		add_action( 'woocommerce_product_set_stock', array( 'Hub_Amazon_Sync', 'on_stock' ) );
		add_action( 'woocommerce_variation_set_stock', array( 'Hub_Amazon_Sync', 'on_stock' ) );
		add_action( 'hub_amazon_flush', array( 'Hub_Amazon_Sync', 'flush_stock' ) );
		require_once HUB_PATH . 'includes/marketplace/class-hub-n11-sync.php';
		add_action( 'woocommerce_update_product', array( 'Hub_N11_Sync', 'enqueue' ) );
		add_action( 'woocommerce_product_set_stock', array( 'Hub_N11_Sync', 'on_stock' ) );
		add_action( 'woocommerce_variation_set_stock', array( 'Hub_N11_Sync', 'on_stock' ) );
		add_action( 'hub_n11_flush', array( 'Hub_N11_Sync', 'flush_stock' ) );
		require_once HUB_PATH . 'includes/marketplace/class-hub-idefix-sync.php';
		add_action( 'woocommerce_update_product', array( 'Hub_Idefix_Sync', 'enqueue' ) );
		add_action( 'woocommerce_product_set_stock', array( 'Hub_Idefix_Sync', 'on_stock' ) );
		add_action( 'woocommerce_variation_set_stock', array( 'Hub_Idefix_Sync', 'on_stock' ) );
		add_action( 'hub_idefix_flush', array( 'Hub_Idefix_Sync', 'flush_stock' ) );
		require_once HUB_PATH . 'includes/marketplace/class-hub-shopier-sync.php';
		add_action( 'woocommerce_update_product', array( 'Hub_Shopier_Sync', 'enqueue' ) );
		add_action( 'woocommerce_product_set_stock', array( 'Hub_Shopier_Sync', 'on_stock' ) );
		add_action( 'woocommerce_variation_set_stock', array( 'Hub_Shopier_Sync', 'on_stock' ) );
		add_action( 'hub_shopier_flush', array( 'Hub_Shopier_Sync', 'flush_stock' ) );
		require_once HUB_PATH . 'includes/class-hub-catalog.php';
		require_once HUB_PATH . 'includes/catalog/class-hub-catalog-attrs.php';
		require_once HUB_PATH . 'includes/catalog/class-hub-product-box.php';
		require_once HUB_PATH . 'includes/catalog/class-hub-product-push.php';
		Hub_Product_Box::register();
		add_action( 'hub_product_flush', array( 'Hub_Product_Push', 'cron' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'hpos_metabox' ) );
		add_action( 'wp_ajax_hub_create_shipment', array( __CLASS__, 'ajax_create_shipment' ) );
		add_action( 'wp_ajax_hub_dhl_label', array( __CLASS__, 'ajax_dhl_label' ) );
		add_action( 'wp_ajax_hub_cargo_label', array( __CLASS__, 'ajax_cargo_label' ) );
		add_action( 'wp_ajax_hub_create_invoice', array( __CLASS__, 'ajax_create_invoice' ) );
		add_action( 'wp_ajax_hub_create_gib', array( __CLASS__, 'ajax_create_gib' ) );
		add_action( 'wp_ajax_hub_gib_sms', array( __CLASS__, 'ajax_gib_sms' ) );
		add_action( 'wp_ajax_hub_gib_sign', array( __CLASS__, 'ajax_gib_sign' ) );
		add_action( 'wp_ajax_hub_create_bizimhesap', array( __CLASS__, 'ajax_create_bizimhesap' ) );
		add_action( 'wp_ajax_hub_create_parasut', array( __CLASS__, 'ajax_create_parasut' ) );
		add_action( 'wp_ajax_hub_parasut_pdf', array( __CLASS__, 'ajax_parasut_pdf' ) );
		add_action( 'wp_ajax_hub_create_birfatura', array( __CLASS__, 'ajax_create_birfatura' ) );
		add_action( 'wp_ajax_hub_create_tyf', array( __CLASS__, 'ajax_create_tyf' ) );
		add_action( 'wp_ajax_hub_create_hbf', array( __CLASS__, 'ajax_create_hbf' ) );
		add_action( 'wp_ajax_hub_create_dia', array( __CLASS__, 'ajax_create_dia' ) );
		add_action( 'wp_ajax_hub_create_kolaybi', array( __CLASS__, 'ajax_create_kolaybi' ) );
		add_action( 'wp_ajax_hub_kolaybi_pdf', array( __CLASS__, 'ajax_kolaybi_pdf' ) );
		add_action( 'wp_ajax_hub_create_uyumsoft', array( __CLASS__, 'ajax_create_uyumsoft' ) );
		add_action( 'wp_ajax_hub_uyumsoft_pdf', array( __CLASS__, 'ajax_uyumsoft_pdf' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'checkout_assets' ) );
		add_action( 'woocommerce_account_dashboard', array( __CLASS__, 'telegram_account' ) );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'brevo_pre_mail' ), 7, 2 );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'mailgun_pre_mail' ), 8, 2 );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'sendgrid_pre_mail' ), 9, 2 );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'mailjet_pre_mail' ), 10, 2 );
		add_filter( 'pre_wp_mail', array( __CLASS__, 'ses_pre_mail' ), 11, 2 );
		add_action( 'phpmailer_init', array( __CLASS__, 'smtp_mailer' ) );
		add_filter( 'wp_mail_from', array( __CLASS__, 'smtp_from' ), 999 );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'smtp_from_name' ), 999 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'smtp_failed' ) );
	}

	/**
	 * Hand WordPress mail to Brevo when that card routes mail.
	 *
	 * @param mixed               $short Previous short-circuit.
	 * @param array<string,mixed> $atts Mail arguments.
	 * @return mixed
	 */
	public static function brevo_pre_mail( $short, $atts ) {
		if ( self::smtp_active() ) {
			return $short;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-brevo.php';
		return Hub_API_Brevo::pre_mail( $short, $atts );
	}

	/**
	 * Hand WordPress mail to Mailgun when that card routes mail.
	 *
	 * @param mixed               $short Previous short-circuit.
	 * @param array<string,mixed> $atts Mail arguments.
	 * @return mixed
	 */
	public static function mailgun_pre_mail( $short, $atts ) {
		if ( self::smtp_active() ) {
			return $short;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-mailgun.php';
		return Hub_API_Mailgun::pre_mail( $short, $atts );
	}

	/**
	 * Hand WordPress mail to SendGrid when that card routes mail.
	 *
	 * @param mixed               $short Previous short-circuit.
	 * @param array<string,mixed> $atts Mail arguments.
	 * @return mixed
	 */
	public static function sendgrid_pre_mail( $short, $atts ) {
		if ( self::smtp_active() ) {
			return $short;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-sendgrid.php';
		return Hub_API_Sendgrid::pre_mail( $short, $atts );
	}

	/**
	 * Hand WordPress mail to Mailjet when that card is enabled.
	 *
	 * @param mixed               $short Previous short-circuit.
	 * @param array<string,mixed> $atts Mail arguments.
	 * @return mixed
	 */
	public static function mailjet_pre_mail( $short, $atts ) {
		if ( self::smtp_active() ) {
			return $short;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-mailjet.php';
		return Hub_API_Mailjet::pre_mail( $short, $atts );
	}

	/**
	 * Hand WordPress mail to Amazon SES when that card routes mail.
	 *
	 * @param mixed               $short Previous short-circuit.
	 * @param array<string,mixed> $atts Mail arguments.
	 * @return mixed
	 */
	public static function ses_pre_mail( $short, $atts ) {
		if ( self::smtp_active() ) {
			return $short;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-ses.php';
		return Hub_API_Ses::pre_mail( $short, $atts );
	}

	/**
	 * WebifySMTP kartı site postasını üstleniyor mu.
	 *
	 * @return bool
	 */
	protected static function smtp_active() {
		require_once HUB_PATH . 'includes/api/class-hub-api-smtp.php';
		return Hub_API_Smtp::active();
	}

	/**
	 * @param object $phpmailer PHPMailer.
	 * @return void
	 */
	public static function smtp_mailer( $phpmailer ) {
		require_once HUB_PATH . 'includes/api/class-hub-api-smtp.php';
		Hub_API_Smtp::mailer( $phpmailer );
	}

	/**
	 * @param string $email From address.
	 * @return string
	 */
	public static function smtp_from( $email ) {
		require_once HUB_PATH . 'includes/api/class-hub-api-smtp.php';
		return Hub_API_Smtp::filter_from( $email );
	}

	/**
	 * @param string $name From name.
	 * @return string
	 */
	public static function smtp_from_name( $name ) {
		require_once HUB_PATH . 'includes/api/class-hub-api-smtp.php';
		return Hub_API_Smtp::filter_from_name( $name );
	}

	/**
	 * @param WP_Error $error Mail error.
	 * @return void
	 */
	public static function smtp_failed( $error ) {
		require_once HUB_PATH . 'includes/api/class-hub-api-smtp.php';
		Hub_API_Smtp::failed( $error );
	}

	/**
	 * Customer account hint for the Telegram link command.
	 *
	 * @return void
	 */
	public static function telegram_account() {
		require_once HUB_PATH . 'includes/api/class-hub-api-telegram.php';
		Hub_API_Telegram::account_box();
	}

	/**
	 * Checkout styles.
	 */
	public static function checkout_assets() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		$css = '.payment_methods .payment_method_hub_qnb img,.payment_methods .payment_method_hub_vakifbank img,.payment_methods .payment_method_hub_kuveytturk img,.payment_methods .payment_method_hub_ziraatpay img,.payment_methods .payment_method_hub_akbank img,.payment_methods .payment_method_hub_iyzico img,.payment_methods .payment_method_hub_paytr img,.payment_methods .payment_method_hub_tosla img,.payment_methods .payment_method_hub_garanti img,.payment_methods .payment_method_hub_vakifkatilim img,.payment_method_hub_posnet img,.payment_method_hub_isbank img,.payment_method_hub_teb img,.payment_method_hub_turkiyefinans img,.payment_method_hub_ziraatbank img,.payment_method_hub_moka img,.payment_method_hub_wise img,.payment_method_hub_craftgate img{max-height:32px;width:auto;height:32px;object-fit:contain}';
		wp_register_style( 'hub-entegrasyon-checkout', false, array(), HUB_VERSION );
		wp_enqueue_style( 'hub-entegrasyon-checkout' );
		wp_add_inline_style( 'hub-entegrasyon-checkout', $css );
	}

	/**
	 * Payment gateways.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function gateways( $gateways ) {
		require_once HUB_PATH . 'includes/gateways/class-hub-pay-guard.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-qnb.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-vakifbank.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-kuveytturk.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-ziraatpay.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-akbank.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-iyzico.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-paytr.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-shopier-pos.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-tosla.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-garanti.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-vakifkatilim.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-posnet.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-nestpay.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-moka.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-wise.php';
		require_once HUB_PATH . 'includes/gateways/class-hub-gateway-craftgate.php';
		$gateways[] = 'Hub_Gateway_QNB';
		$gateways[] = 'Hub_Gateway_Vakifbank';
		$gateways[] = 'Hub_Gateway_Kuveytturk';
		$gateways[] = 'Hub_Gateway_Ziraatpay';
		$gateways[] = 'Hub_Gateway_Akbank';
		$gateways[] = 'Hub_Gateway_Iyzico';
		$gateways[] = 'Hub_Gateway_Paytr';
		$gateways[] = 'Hub_Gateway_Shopier_Pos';
		$gateways[] = 'Hub_Gateway_Tosla';
		$gateways[] = 'Hub_Gateway_Garanti';
		$gateways[] = 'Hub_Gateway_Vakifkatilim';
		$gateways[] = 'Hub_Gateway_Posnet';
		$gateways[] = 'Hub_Gateway_Isbank';
		$gateways[] = 'Hub_Gateway_Teb';
		$gateways[] = 'Hub_Gateway_Turkiyefinans';
		$gateways[] = 'Hub_Gateway_Ziraatbank';
		$gateways[] = 'Hub_Gateway_Moka';
		$gateways[] = 'Hub_Gateway_Wise';
		$gateways[] = 'Hub_Gateway_Craftgate';
		return $gateways;
	}

	/**
	 * Shipping methods.
	 *
	 * @param array $methods Methods.
	 * @return array
	 */
	public static function shipping_methods( $methods ) {
		require_once HUB_PATH . 'includes/shipping/class-hub-shipping-method.php';
		$methods['hub_yurtici'] = 'Hub_Shipping_Yurtici';
		$methods['hub_ptt']     = 'Hub_Shipping_Ptt';
		$methods['hub_aras']    = 'Hub_Shipping_Aras';
		$methods['hub_dhl']         = 'Hub_Shipping_Dhl';
		$methods['hub_kolaygelsin'] = 'Hub_Shipping_Kolaygelsin';
		$methods['hub_surat']       = 'Hub_Shipping_Surat';
		$methods['hub_hepsijet']    = 'Hub_Shipping_Hepsijet';
		$methods['hub_geliver']     = 'Hub_Shipping_Geliver';
		$methods['hub_navlungo']    = 'Hub_Shipping_Navlungo';
		return $methods;
	}

	/**
	 * Order metabox (legacy).
	 */
	public static function metabox() {
		$screen = class_exists( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )
			? wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
				? wc_get_page_screen_id( 'shop-order' )
				: 'shop_order'
			: 'shop_order';
		add_meta_box(
			'hub-entegrasyon-kargo',
			__( 'Kargo entegrasyonu', 'hub-entegrasyon' ),
			array( __CLASS__, 'render_metabox' ),
			$screen,
			'side',
			'high'
		);
	}

	/**
	 * HPOS extra block fallback.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function hpos_metabox( $order ) {
		// Metabox already registered for HPOS screen.
	}

	/**
	 * Metabox HTML.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post.
	 */
	public static function render_metabox( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$carrier  = $order->get_meta( '_hub_carrier' );
		$tracking = $order->get_meta( '_hub_tracking' );
		echo '<div class="hub-metabox">';
		if ( $order->get_meta( '_hub_ty_package' ) ) {
			echo '<p><strong>' . esc_html__( 'Trendyol', 'hub-entegrasyon' ) . '</strong> ' . esc_html( $order->get_meta( '_hub_ty_order' ) ) . '</p>';
			if ( $order->get_meta( '_hub_ty_cargo' ) ) {
				echo '<p>' . esc_html( $order->get_meta( '_hub_ty_cargo' ) ) . '</p>';
			}
		}
		if ( $order->get_meta( '_hub_hb_order' ) ) {
			echo '<p><strong>' . esc_html__( 'Hepsiburada', 'hub-entegrasyon' ) . '</strong> ' . esc_html( $order->get_meta( '_hub_hb_order' ) ) . '</p>';
			if ( $order->get_meta( '_hub_hb_cargo' ) ) {
				echo '<p>' . esc_html( $order->get_meta( '_hub_hb_cargo' ) ) . '</p>';
			}
		}
		if ( $order->get_meta( '_hub_n11_order' ) ) {
			echo '<p><strong>n11</strong> ' . esc_html( $order->get_meta( '_hub_n11_order' ) ) . '</p>';
			if ( $order->get_meta( '_hub_n11_cargo' ) ) {
				echo '<p>' . esc_html( $order->get_meta( '_hub_n11_cargo' ) ) . '</p>';
			}
		}
		if ( $order->get_meta( '_hub_idf_order' ) ) {
			echo '<p><strong>idefix</strong> ' . esc_html( $order->get_meta( '_hub_idf_order' ) ) . '</p>';
			if ( $order->get_meta( '_hub_idf_cargo' ) ) {
				echo '<p>' . esc_html( $order->get_meta( '_hub_idf_cargo' ) ) . '</p>';
			}
		}
		if ( $tracking ) {
			echo '<p><strong>' . esc_html( $carrier ? strtoupper( $carrier ) : __( 'Takip', 'hub-entegrasyon' ) ) . ':</strong> ' . esc_html( $tracking ) . '</p>';
			require_once HUB_PATH . 'includes/shipping/class-hub-shipping-method.php';
			$url = Hub_Shipping_Base::tracking_url( $carrier, $tracking );
			if ( $url ) {
				echo '<p><a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Kargo Takip Et', 'hub-entegrasyon' ) . ' &rarr;</a></p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Henüz kargo oluşturulmadı.', 'hub-entegrasyon' ) . '</p>';
		}
		$dhl_status = $order->get_meta( '_hub_dhl_status' );
		if ( 'dhl' === $carrier && $dhl_status ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-dhl.php';
			echo '<p>' . esc_html( Hub_API_Dhl::status_label( (string) $dhl_status ) ) . '</p>';
		}
		if ( $order->get_meta( '_hub_dhl_zpl' ) ) {
			$label = wp_nonce_url(
				admin_url( 'admin-ajax.php?action=hub_dhl_label&order_id=' . $order->get_id() ),
				'hub_dhl_label'
			);
			echo '<p><a class="button" href="' . esc_url( $label ) . '">' . esc_html__( 'ZPL etiket indir', 'hub-entegrasyon' ) . '</a></p>';
		}
		if ( $order->get_meta( '_hub_label' ) ) {
			$label = wp_nonce_url(
				admin_url( 'admin-ajax.php?action=hub_cargo_label&order_id=' . $order->get_id() ),
				'hub_cargo_label'
			);
			echo '<p><a class="button" href="' . esc_url( $label ) . '">' . esc_html__( 'Etiket indir', 'hub-entegrasyon' ) . '</a></p>';
		}
		$track_status = $order->get_meta( '_hub_track_status' );
		if ( $track_status ) {
			echo '<p>' . esc_html( $track_status ) . '</p>';
		}
		echo '<p><button type="button" class="button button-primary" id="hub-create-shipment" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'Kargo oluştur', 'hub-entegrasyon' ) . '</button></p>';

		$inv_type = $order->get_meta( '_hub_invoice_type' );
		$inv_no   = $order->get_meta( '_hub_invoice_no' );
		$inv_oid  = $order->get_meta( '_hub_invoice_oid' );
		$inv_url  = $order->get_meta( '_hub_invoice_url' );
		echo '<hr /><p><strong>' . esc_html__( 'QNB E-Solution (Dijital Köprü)', 'hub-entegrasyon' ) . '</strong></p>';
		if ( $inv_type ) {
			echo '<p>' . esc_html( strtoupper( $inv_type ) ) . ': ' . esc_html( $inv_no ? $inv_no : $inv_oid ) . '</p>';
			if ( $inv_url ) {
				echo '<p><a href="' . esc_url( $inv_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Görüntüle', 'hub-entegrasyon' ) . '</a></p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Henüz fatura kesilmedi. Mükellef değilse Dijital Köprü e-Arşiv keser.', 'hub-entegrasyon' ) . '</p>';
		}
		echo '<p><button type="button" class="button" id="hub-create-invoice" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'QNB fatura kes', 'hub-entegrasyon' ) . '</button></p>';

		$gib_uuid   = $order->get_meta( '_hub_gib_uuid' );
		$gib_signed = $order->get_meta( '_hub_gib_signed' );
		echo '<hr /><p><strong>' . esc_html__( 'GİB e-Arşiv Portal', 'hub-entegrasyon' ) . '</strong></p>';
		if ( $gib_signed ) {
			echo '<p>' . esc_html__( 'Fatura SMS ile kesildi.', 'hub-entegrasyon' ) . '</p>';
			echo '<p>ETTN: ' . esc_html( $gib_uuid ) . '</p>';
		} elseif ( $gib_uuid ) {
			echo '<p>ETTN: ' . esc_html( $gib_uuid ) . '</p>';
			echo '<p><input type="text" id="hub-gib-code" placeholder="' . esc_attr__( 'SMS kodu', 'hub-entegrasyon' ) . '" style="width:100%" /></p>';
			echo '<p><button type="button" class="button button-primary" id="hub-gib-sign" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'SMS koduyla kes', 'hub-entegrasyon' ) . '</button></p>';
			echo '<p><button type="button" class="button" id="hub-gib-sms" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'SMS yeniden gönder', 'hub-entegrasyon' ) . '</button></p>';
		} else {
			echo '<p>' . esc_html__( 'Taslak yok. Canlı hesapta taslak açılınca portal telefonuna SMS gider.', 'hub-entegrasyon' ) . '</p>';
		}
		if ( ! $gib_uuid ) {
			echo '<p><button type="button" class="button" id="hub-create-gib" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'GİB taslak oluştur', 'hub-entegrasyon' ) . '</button></p>';
		}

		$bh_url  = $order->get_meta( '_hub_bh_url' );
		$bh_guid = $order->get_meta( '_hub_bh_guid' );
		echo '<hr /><p><strong>' . esc_html__( 'BizimHesap', 'hub-entegrasyon' ) . '</strong></p>';
		if ( $bh_guid ) {
			echo '<p>' . esc_html( $bh_guid ) . '</p>';
			if ( $bh_url ) {
				echo '<p><a href="' . esc_url( $bh_url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Faturayı aç', 'hub-entegrasyon' ) . '</a></p>';
			}
		} else {
			echo '<p>' . esc_html__( 'BizimHesap faturası yok. Oluşunca bağlantı müşteriye gider.', 'hub-entegrasyon' ) . '</p>';
		}
		echo '<p><button type="button" class="button" id="hub-create-bizimhesap" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'BizimHesap fatura oluştur', 'hub-entegrasyon' ) . '</button></p>';

		$ps_no  = $order->get_meta( '_hub_parasut_no' );
		$ps_id  = $order->get_meta( '_hub_parasut_invoice' );
		$ps_pdf = $order->get_meta( '_hub_parasut_pdf' );
		echo '<hr /><p><strong>' . esc_html__( 'Paraşüt', 'hub-entegrasyon' ) . '</strong></p>';
		if ( $ps_id ) {
			echo '<p>' . esc_html( $ps_no ? $ps_no : $ps_id ) . '</p>';
			if ( $ps_pdf ) {
				$pdf = wp_nonce_url( admin_url( 'admin-ajax.php?action=hub_parasut_pdf&order_id=' . $order->get_id() ), 'hub_parasut_pdf' );
				echo '<p><a class="button" href="' . esc_url( $pdf ) . '">' . esc_html__( 'PDF indir', 'hub-entegrasyon' ) . '</a></p>';
			} elseif ( $order->get_meta( '_hub_parasut_job' ) ) {
				echo '<p>' . esc_html__( 'Resmileştirme sürüyor.', 'hub-entegrasyon' ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Paraşüt faturası yok.', 'hub-entegrasyon' ) . '</p>';
		}
		echo '<p><button type="button" class="button" id="hub-create-parasut" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'Paraşüt fatura oluştur', 'hub-entegrasyon' ) . '</button></p>';

		$bf_uuid = $order->get_meta( '_hub_bf_uuid' );
		$bf_pdf  = $order->get_meta( '_hub_bf_pdf' );
		$bf_no   = $order->get_meta( '_hub_bf_no' );
		echo '<hr /><p><strong>' . esc_html__( 'BirFatura', 'hub-entegrasyon' ) . '</strong></p>';
		if ( $bf_uuid ) {
			echo '<p>' . esc_html( $bf_no ? $bf_no : $bf_uuid ) . '</p>';
			if ( $order->get_meta( '_hub_bf_status' ) ) {
				echo '<p>' . esc_html( $order->get_meta( '_hub_bf_status' ) ) . '</p>';
			}
			if ( $bf_pdf ) {
				echo '<p><a class="button" href="' . esc_url( $bf_pdf ) . '" target="_blank" rel="noopener">' . esc_html__( 'PDF aç', 'hub-entegrasyon' ) . '</a></p>';
			}
		} else {
			echo '<p>' . esc_html__( 'BirFatura belgesi yok.', 'hub-entegrasyon' ) . '</p>';
		}
		echo '<p><button type="button" class="button" id="hub-create-birfatura" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'BirFatura fatura oluştur', 'hub-entegrasyon' ) . '</button></p>';
		echo '<hr /><p><strong>' . esc_html__( 'Trendyol E-Faturam', 'hub-entegrasyon' ) . '</strong></p>';
		echo '<p>' . esc_html( $order->get_meta( '_hub_tyf_no' ) ? $order->get_meta( '_hub_tyf_no' ) : ( $order->get_meta( '_hub_tyf_uuid' ) ? $order->get_meta( '_hub_tyf_uuid' ) : __( 'Trendyol E-Faturam faturası yok.', 'hub-entegrasyon' ) ) ) . '</p>';
		echo '<p><button type="button" class="button" id="hub-create-tyf" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'Trendyol E-Faturam kes', 'hub-entegrasyon' ) . '</button></p>';
		echo '<hr /><p><strong>' . esc_html__( 'Hepsiburada e-Faturam', 'hub-entegrasyon' ) . '</strong></p>';
		echo '<p>' . esc_html( $order->get_meta( '_hub_hbf_uuid' ) ? $order->get_meta( '_hub_hbf_uuid' ) : __( 'Hepsiburada e-Faturam faturası yok.', 'hub-entegrasyon' ) ) . '</p>';
		echo '<p><button type="button" class="button" id="hub-create-hbf" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'Hepsiburada e-Faturam kes', 'hub-entegrasyon' ) . '</button></p>';
		echo '<hr /><p><strong>' . esc_html__( 'DİA', 'hub-entegrasyon' ) . '</strong></p>';
		echo '<p>' . esc_html( $order->get_meta( '_hub_dia_no' ) ? $order->get_meta( '_hub_dia_no' ) : ( $order->get_meta( '_hub_dia_key' ) ? $order->get_meta( '_hub_dia_key' ) : __( 'DİA faturası yok.', 'hub-entegrasyon' ) ) ) . '</p>';
		echo '<p><button type="button" class="button" id="hub-create-dia" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'DİA fatura kes', 'hub-entegrasyon' ) . '</button></p>';
		echo '<hr /><p><strong>' . esc_html__( 'KolayBi', 'hub-entegrasyon' ) . '</strong></p>';
		$kb_no = $order->get_meta( '_hub_kb_no' );
		$kb_uuid = $order->get_meta( '_hub_kb_uuid' );
		echo '<p>' . esc_html( $kb_no ? $kb_no : ( $kb_uuid ? $kb_uuid : __( 'KolayBi faturası yok.', 'hub-entegrasyon' ) ) ) . '</p>';
		if ( $order->get_meta( '_hub_kb_pdf' ) ) {
			$kb_pdf = wp_nonce_url( admin_url( 'admin-ajax.php?action=hub_kolaybi_pdf&order_id=' . $order->get_id() ), 'hub_kolaybi_pdf' );
			echo '<p><a class="button" href="' . esc_url( $kb_pdf ) . '">' . esc_html__( 'PDF indir', 'hub-entegrasyon' ) . '</a></p>';
		}
		echo '<p><button type="button" class="button" id="hub-create-kolaybi" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'KolayBi fatura kes', 'hub-entegrasyon' ) . '</button></p>';
		echo '<hr /><p><strong>' . esc_html__( 'Uyumsoft', 'hub-entegrasyon' ) . '</strong></p>';
		$uy_no = $order->get_meta( '_hub_uy_no' );
		$uy_uuid = $order->get_meta( '_hub_uy_uuid' );
		echo '<p>' . esc_html( $uy_no ? $uy_no : ( $uy_uuid ? $uy_uuid : __( 'Uyumsoft faturası yok.', 'hub-entegrasyon' ) ) ) . '</p>';
		if ( $order->get_meta( '_hub_uy_pdf' ) ) {
			$uy_pdf = wp_nonce_url( admin_url( 'admin-ajax.php?action=hub_uyumsoft_pdf&order_id=' . $order->get_id() ), 'hub_uyumsoft_pdf' );
			echo '<p><a class="button" href="' . esc_url( $uy_pdf ) . '">' . esc_html__( 'PDF indir', 'hub-entegrasyon' ) . '</a></p>';
		}
		echo '<p><button type="button" class="button" id="hub-create-uyumsoft" data-order="' . esc_attr( $order->get_id() ) . '">' . esc_html__( 'Uyumsoft fatura kes', 'hub-entegrasyon' ) . '</button></p>';
		echo '</div>';
		$nonce = wp_create_nonce( 'hub_create_shipment' );
		$nonce_inv = wp_create_nonce( 'hub_create_invoice' );
		$nonce_gib = wp_create_nonce( 'hub_create_gib' );
		$nonce_bh = wp_create_nonce( 'hub_create_bizimhesap' );
		$nonce_ps = wp_create_nonce( 'hub_create_parasut' );
		$nonce_bf = wp_create_nonce( 'hub_create_birfatura' );
		$nonce_tyf = wp_create_nonce( 'hub_create_tyf' );
		$nonce_hbf = wp_create_nonce( 'hub_create_hbf' );
		$nonce_dia = wp_create_nonce( 'hub_create_dia' );
		$nonce_kb = wp_create_nonce( 'hub_create_kolaybi' );
		$nonce_uy = wp_create_nonce( 'hub_create_uyumsoft' );
		echo '<script>window.hubMetabox=' . wp_json_encode( array( 'nonce' => $nonce, 'invoiceNonce' => $nonce_inv, 'gibNonce' => $nonce_gib, 'bhNonce' => $nonce_bh, 'psNonce' => $nonce_ps, 'bfNonce' => $nonce_bf, 'tyfNonce' => $nonce_tyf, 'hbfNonce' => $nonce_hbf, 'diaNonce' => $nonce_dia, 'kbNonce' => $nonce_kb, 'uyNonce' => $nonce_uy, 'ajax' => admin_url( 'admin-ajax.php' ) ) ) . ';</script>';
		echo '<script>
		document.getElementById("hub-create-shipment")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_shipment");
			body.append("nonce", window.hubMetabox.nonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-invoice")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_invoice");
			body.append("nonce", window.hubMetabox.invoiceNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-gib")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_gib");
			body.append("nonce", window.hubMetabox.gibNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-gib-sms")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_gib_sms");
			body.append("nonce", window.hubMetabox.gibNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			this.disabled = false;
		});
		document.getElementById("hub-gib-sign")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_gib_sign");
			body.append("nonce", window.hubMetabox.gibNonce);
			body.append("order_id", this.dataset.order);
			body.append("code", document.getElementById("hub-gib-code") ? document.getElementById("hub-gib-code").value : "");
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-bizimhesap")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_bizimhesap");
			body.append("nonce", window.hubMetabox.bhNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-parasut")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_parasut");
			body.append("nonce", window.hubMetabox.psNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-birfatura")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_birfatura");
			body.append("nonce", window.hubMetabox.bfNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-tyf")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_tyf");
			body.append("nonce", window.hubMetabox.tyfNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-hbf")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_hbf");
			body.append("nonce", window.hubMetabox.hbfNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-dia")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_dia");
			body.append("nonce", window.hubMetabox.diaNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-kolaybi")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_kolaybi");
			body.append("nonce", window.hubMetabox.kbNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		document.getElementById("hub-create-uyumsoft")?.addEventListener("click", async function(){
			this.disabled = true;
			const body = new FormData();
			body.append("action","hub_create_uyumsoft");
			body.append("nonce", window.hubMetabox.uyNonce);
			body.append("order_id", this.dataset.order);
			const res = await fetch(window.hubMetabox.ajax,{method:"POST",body,credentials:"same-origin"});
			const json = await res.json();
			alert(json.data && json.data.message ? json.data.message : (json.success ? "Tamam" : "Hata"));
			if(json.success) location.reload();
			this.disabled = false;
		});
		</script>';
	}

	/**
	 * AJAX create shipment.
	 */
	public static function ajax_create_shipment() {
		check_ajax_referer( 'hub_create_shipment', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$order_id = absint( $_POST['order_id'] ?? 0 );
		$result   = self::create_shipment_for_order( $order_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * AJAX create invoice.
	 */
	public static function ajax_create_invoice() {
		check_ajax_referer( 'hub_create_invoice', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		require_once HUB_PATH . 'includes/invoice/class-hub-invoice-service.php';
		$order_id = absint( $_POST['order_id'] ?? 0 );
		$result   = Hub_Invoice_Service::create_for_order( $order_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * AJAX BizimHesap invoice.
	 */
	public static function ajax_create_bizimhesap() {
		check_ajax_referer( 'hub_create_bizimhesap', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::create_bizimhesap_for_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * Create a BizimHesap sales invoice.
	 *
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_bizimhesap_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'bizimhesap' ) ) {
			return new WP_Error( 'hub_off', __( 'BizimHesap kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_bh_guid' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten BizimHesap faturası var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'bizimhesap' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'bizimhesap', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-bizimhesap.php';
		$result = Hub_API_Bizimhesap::create_for_order( $order );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'bizimhesap', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}
		$order->update_meta_data( '_hub_bh_guid', $result['guid'] );
		$order->update_meta_data( '_hub_bh_url', $result['url'] );
		$order->save();
		$order->add_order_note( $result['message'] . ( $result['url'] ? ' ' . $result['url'] : '' ) );
		Hub_Logger::add( 'bizimhesap', 'success', sprintf( __( 'Sipariş #%s BizimHesap %s', 'hub-entegrasyon' ), $order_id, $result['guid'] ) );
		return $result;
	}

	/**
	 * AJAX Paraşüt invoice.
	 */
	public static function ajax_create_parasut() {
		check_ajax_referer( 'hub_create_parasut', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::create_parasut_for_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * Create a Paraşüt invoice for an order.
	 *
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_parasut_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'parasut' ) ) {
			return new WP_Error( 'hub_off', __( 'Paraşüt kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_parasut_invoice' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten Paraşüt faturası var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'parasut' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'parasut', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-parasut.php';
		$result = Hub_API_Parasut::create_for_order( $order );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'parasut', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}
		self::store_parasut( $order, $result );
		Hub_Logger::add( 'parasut', 'success', sprintf( __( 'Sipariş #%s Paraşüt %s', 'hub-entegrasyon' ), $order_id, $result['invoice_id'] ) );
		return $result;
	}

	/**
	 * Persist Paraşüt ids on the order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $result Result.
	 */
	protected static function store_parasut( $order, $result ) {
		if ( ! empty( $result['invoice_id'] ) ) {
			$order->update_meta_data( '_hub_parasut_invoice', $result['invoice_id'] );
		}
		if ( ! empty( $result['job_id'] ) ) {
			$order->update_meta_data( '_hub_parasut_job', $result['job_id'] );
		} else {
			$order->delete_meta_data( '_hub_parasut_job' );
		}
		if ( ! empty( $result['doc_type'] ) ) {
			$order->update_meta_data( '_hub_parasut_doc_type', $result['doc_type'] );
		}
		if ( ! empty( $result['doc_id'] ) ) {
			$order->update_meta_data( '_hub_parasut_doc_id', $result['doc_id'] );
		}
		if ( ! empty( $result['number'] ) ) {
			$order->update_meta_data( '_hub_parasut_no', $result['number'] );
		}
		if ( ! empty( $result['pdf'] ) ) {
			$order->update_meta_data( '_hub_parasut_pdf', $result['pdf'] );
		}
		$order->save();
		if ( ! empty( $result['message'] ) ) {
			$order->add_order_note( $result['message'] );
		}
	}

	/**
	 * AJAX BirFatura invoice.
	 */
	public static function ajax_create_birfatura() {
		check_ajax_referer( 'hub_create_birfatura', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::create_birfatura_for_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * Create a BirFatura document for an order.
	 *
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_birfatura_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'birfatura' ) ) {
			return new WP_Error( 'hub_off', __( 'BirFatura kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_bf_uuid' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten BirFatura belgesi var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'birfatura' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'birfatura', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-birfatura.php';
		$settings = Hub_Settings::get( 'birfatura' );
		$result   = Hub_API_Birfatura::create_for_order( $order, $settings );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'birfatura', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}
		$order->update_meta_data( '_hub_bf_uuid', $result['uuid'] );
		$order->update_meta_data( '_hub_bf_type', $result['type'] );
		if ( ! empty( $result['number'] ) ) {
			$order->update_meta_data( '_hub_bf_no', $result['number'] );
		}
		if ( ! empty( $result['status'] ) ) {
			$order->update_meta_data( '_hub_bf_status', $result['status'] );
		}
		if ( ! empty( $result['pdf'] ) ) {
			$order->update_meta_data( '_hub_bf_pdf', $result['pdf'] );
		}
		$order->save();
		$label = 'EFATURA' === $result['type'] ? 'e-Fatura' : 'e-Arşiv';
		$note  = sprintf( __( 'BirFatura %1$s gönderildi. %2$s', 'hub-entegrasyon' ), $label, $result['uuid'] );
		$order->add_order_note( $note );
		Hub_Logger::add( 'birfatura', 'success', sprintf( __( 'Sipariş #%s BirFatura %s', 'hub-entegrasyon' ), $order_id, $result['uuid'] ) );
		return array( 'message' => $note );
	}

	/**
	 * AJAX Trendyol E-Faturam.
	 */
	public static function ajax_create_tyf() {
		check_ajax_referer( 'hub_create_tyf', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::create_tyf_for_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_tyf_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'trendyol_efaturam' ) ) {
			return new WP_Error( 'hub_off', __( 'Trendyol E-Faturam kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_tyf_uuid' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten Trendyol E-Faturam faturası var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'trendyol_efaturam' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'trendyol_efaturam', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-trendyol-efaturam.php';
		$result = Hub_API_Trendyol_Efaturam::create_for_order( Hub_Settings::get( 'trendyol_efaturam' ), $order );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'trendyol_efaturam', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}
		$order->update_meta_data( '_hub_tyf_uuid', $result['uuid'] );
		$order->update_meta_data( '_hub_tyf_type', $result['type'] );
		if ( ! empty( $result['number'] ) ) {
			$order->update_meta_data( '_hub_tyf_no', $result['number'] );
		}
		if ( ! empty( $result['url'] ) ) {
			$order->update_meta_data( '_hub_tyf_url', $result['url'] );
		}
		$order->save();
		$order->add_order_note( $result['message'] );
		Hub_Logger::add( 'trendyol_efaturam', 'success', sprintf( __( 'Sipariş #%s Trendyol E-Faturam', 'hub-entegrasyon' ), $order_id ) );
		return $result;
	}

	/**
	 * AJAX Hepsiburada e-Faturam.
	 */
	public static function ajax_create_hbf() {
		check_ajax_referer( 'hub_create_hbf', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::create_hbf_for_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_hbf_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'hb_efaturam' ) ) {
			return new WP_Error( 'hub_off', __( 'Hepsiburada e-Faturam kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_hbf_uuid' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten Hepsiburada e-Faturam faturası var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'hb_efaturam' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'hb_efaturam', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-hb-efaturam.php';
		$result = Hub_API_Hb_Efaturam::create_for_order( Hub_Settings::get( 'hb_efaturam' ), $order );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'hb_efaturam', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}
		$order->update_meta_data( '_hub_hbf_uuid', $result['uuid'] );
		$order->update_meta_data( '_hub_hbf_type', $result['type'] );
		if ( ! empty( $result['url'] ) ) {
			$order->update_meta_data( '_hub_hbf_url', $result['url'] );
		}
		$order->save();
		$order->add_order_note( $result['message'] );
		Hub_Logger::add( 'hb_efaturam', 'success', sprintf( __( 'Sipariş #%s Hepsiburada e-Faturam', 'hub-entegrasyon' ), $order_id ) );
		return $result;
	}

	/**
	 * AJAX DİA invoice.
	 */
	public static function ajax_create_dia() {
		check_ajax_referer( 'hub_create_dia', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::create_dia_for_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_dia_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'dia' ) ) {
			return new WP_Error( 'hub_off', __( 'DİA kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_dia_key' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten DİA faturası var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'dia' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'dia', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-dia.php';
		$result = Hub_API_Dia::create_for_order( Hub_Settings::get( 'dia' ), $order );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'dia', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}
		$order->update_meta_data( '_hub_dia_key', $result['key'] );
		$order->update_meta_data( '_hub_dia_no', $result['number'] );
		$order->update_meta_data( '_hub_dia_uuid', $result['uuid'] );
		$order->update_meta_data( '_hub_dia_type', $result['type'] );
		$order->save();
		$order->add_order_note( $result['message'] );
		Hub_Logger::add( 'dia', 'success', sprintf( __( 'Sipariş #%s DİA %s', 'hub-entegrasyon' ), $order_id, $result['number'] ) );
		return $result;
	}

	/**
	 * AJAX KolayBi invoice.
	 */
	public static function ajax_create_kolaybi() {
		check_ajax_referer( 'hub_create_kolaybi', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::create_kolaybi_for_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_kolaybi_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'kolaybi' ) ) {
			return new WP_Error( 'hub_off', __( 'KolayBi kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_kb_uuid' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten KolayBi faturası var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'kolaybi' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'kolaybi', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-kolaybi.php';
		$settings = Hub_Settings::get( 'kolaybi' );
		$result   = Hub_API_Kolaybi::create_for_order( $settings, $order );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'kolaybi', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}
		$order->update_meta_data( '_hub_kb_id', $result['id'] );
		$order->update_meta_data( '_hub_kb_uuid', $result['uuid'] );
		$order->update_meta_data( '_hub_kb_no', $result['number'] );
		$order->update_meta_data( '_hub_kb_type', $result['type'] );
		if ( ! empty( $result['pdf'] ) ) {
			$order->update_meta_data( '_hub_kb_pdf', $result['pdf'] );
		}
		$order->save();
		$order->add_order_note( $result['message'] );
		if ( ! empty( $result['pdf'] ) && 'yes' === ( $settings['email_customer'] ?? 'yes' ) ) {
			$email = $order->get_billing_email();
			$path  = trailingslashit( wp_upload_dir()['basedir'] ) . $result['pdf'];
			if ( $email && is_readable( $path ) ) {
				wp_mail(
					$email,
					sprintf( __( 'Faturanız %s', 'hub-entegrasyon' ), $result['number'] ? $result['number'] : '#' . $order->get_order_number() ),
					__( 'Faturanız ektedir.', 'hub-entegrasyon' ),
					array(),
					array( $path )
				);
			}
		}
		Hub_Logger::add( 'kolaybi', 'success', sprintf( __( 'Sipariş #%s KolayBi %s', 'hub-entegrasyon' ), $order_id, $result['number'] ) );
		return $result;
	}

	/**
	 * Stream the stored KolayBi PDF.
	 */
	public static function ajax_kolaybi_pdf() {
		check_ajax_referer( 'hub_kolaybi_pdf' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Yetki yok.', 'hub-entegrasyon' ) );
		}
		$order = wc_get_order( absint( $_GET['order_id'] ?? 0 ) );
		$rel   = $order ? (string) $order->get_meta( '_hub_kb_pdf' ) : '';
		$path  = Hub_Invoice_Row::pdf_path( $rel );
		if ( '' === $path ) {
			wp_die( esc_html__( 'PDF yok.', 'hub-entegrasyon' ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="kolaybi-' . $order->get_id() . '.pdf"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * AJAX Uyumsoft invoice.
	 */
	public static function ajax_create_uyumsoft() {
		check_ajax_referer( 'hub_create_uyumsoft', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::create_uyumsoft_for_order( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_uyumsoft_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'uyumsoft' ) ) {
			return new WP_Error( 'hub_off', __( 'Uyumsoft kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_uy_uuid' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten Uyumsoft faturası var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'uyumsoft' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'uyumsoft', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-uyumsoft.php';
		$result = Hub_API_Uyumsoft::create_for_order( Hub_Settings::get( 'uyumsoft' ), $order );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'uyumsoft', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}
		$order->update_meta_data( '_hub_uy_uuid', $result['uuid'] );
		$order->update_meta_data( '_hub_uy_no', $result['number'] );
		$order->update_meta_data( '_hub_uy_type', $result['type'] );
		if ( ! empty( $result['pdf'] ) ) {
			$order->update_meta_data( '_hub_uy_pdf', $result['pdf'] );
		}
		$order->save();
		$order->add_order_note( $result['message'] );
		Hub_Logger::add( 'uyumsoft', 'success', sprintf( __( 'Sipariş #%s Uyumsoft %s', 'hub-entegrasyon' ), $order_id, $result['number'] ) );
		return $result;
	}

	/**
	 * Stream the stored Uyumsoft PDF.
	 */
	public static function ajax_uyumsoft_pdf() {
		check_ajax_referer( 'hub_uyumsoft_pdf' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Yetki yok.', 'hub-entegrasyon' ) );
		}
		$order = wc_get_order( absint( $_GET['order_id'] ?? 0 ) );
		$rel   = $order ? (string) $order->get_meta( '_hub_uy_pdf' ) : '';
		$path  = Hub_Invoice_Row::pdf_path( $rel );
		if ( '' === $path ) {
			wp_die( esc_html__( 'PDF yok.', 'hub-entegrasyon' ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="uyumsoft-' . $order->get_id() . '.pdf"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Stream the stored Paraşüt PDF.
	 */
	public static function ajax_parasut_pdf() {
		check_ajax_referer( 'hub_parasut_pdf' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Yetki yok.', 'hub-entegrasyon' ) );
		}
		$order = wc_get_order( absint( $_GET['order_id'] ?? 0 ) );
		$rel   = $order ? (string) $order->get_meta( '_hub_parasut_pdf' ) : '';
		$path  = Hub_Invoice_Row::pdf_path( $rel );
		if ( '' === $path ) {
			wp_die( esc_html__( 'PDF yok.', 'hub-entegrasyon' ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="parasut-' . $order->get_id() . '.pdf"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * AJAX GİB e-Arşiv draft.
	 */
	public static function ajax_create_gib() {
		check_ajax_referer( 'hub_create_gib', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$order_id = absint( $_POST['order_id'] ?? 0 );
		$result   = self::create_gib_for_order( $order_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * Auto-create on status.
	 *
	 * @param int      $order_id Order id.
	 * @param string   $from From.
	 * @param string   $to To.
	 * @param WC_Order $order Order.
	 */
	public static function on_status_changed( $order_id, $from, $to, $order ) {
		$order  = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		$market = Hub_Market_Kit::ships_itself( $order );
		$chosen = $order ? self::chosen_carrier( $order ) : null;
		foreach ( $market || ! self::needs_carrier( $order ) ? array() : array( 'yurtici', 'ptt', 'aras', 'dhl', 'kolaygelsin', 'surat', 'hepsijet', 'geliver', 'navlungo' ) as $id ) {
			if ( ! Hub_Settings::is_enabled( $id ) || ( $chosen && $chosen !== $id ) ) {
				continue;
			}
			$settings = Hub_Settings::get( $id );
			$auto     = isset( $settings['auto_create'] ) ? $settings['auto_create'] : ( $settings['auto_send'] ?? 'no' );
			if ( 'yes' !== $auto ) {
				continue;
			}
			$trigger = $settings['trigger_status'] ?? 'processing';
			if ( $to === $trigger ) {
				self::create_shipment_for_order( $order_id, $id );
				break;
			}
		}

		if ( in_array( $to, array( 'cancelled', 'refunded' ), true ) && $order instanceof WC_Order ) {
			self::maybe_cancel_shipment( $order, $order_id );
		}

		if ( Hub_Settings::is_enabled( 'qnb_esolutions' ) ) {
			$inv = Hub_Settings::get( 'qnb_esolutions' );
			if ( 'yes' === ( $inv['auto_create'] ?? 'no' ) && $to === ( $inv['trigger_status'] ?? 'completed' ) ) {
				require_once HUB_PATH . 'includes/invoice/class-hub-invoice-service.php';
				Hub_Invoice_Service::create_for_order( $order_id );
			}
		}

		if ( Hub_Settings::is_enabled( 'gib_earsiv' ) ) {
			$gib = Hub_Settings::get( 'gib_earsiv' );
			if ( 'yes' === ( $gib['auto_create'] ?? 'no' ) && $to === ( $gib['trigger_status'] ?? 'completed' ) ) {
				self::create_gib_for_order( $order_id );
			}
		}

		if ( Hub_Settings::is_enabled( 'bizimhesap' ) ) {
			$bh = Hub_Settings::get( 'bizimhesap' );
			if ( 'yes' === ( $bh['auto_create'] ?? 'no' ) && $to === ( $bh['trigger_status'] ?? 'completed' ) ) {
				self::create_bizimhesap_for_order( $order_id );
			}
		}

		if ( Hub_Settings::is_enabled( 'parasut' ) ) {
			$ps = Hub_Settings::get( 'parasut' );
			if ( 'yes' === ( $ps['auto_create'] ?? 'no' ) && $to === ( $ps['trigger_status'] ?? 'completed' ) ) {
				self::create_parasut_for_order( $order_id );
			}
			if ( in_array( $to, array( 'cancelled', 'refunded' ), true ) && 'yes' === ( $ps['cancel_on_cancel'] ?? 'yes' ) && $order instanceof WC_Order && $order->get_meta( '_hub_parasut_invoice' ) && ! $order->get_meta( '_hub_parasut_cancelled' ) ) {
				require_once HUB_PATH . 'includes/api/class-hub-api-parasut.php';
				$cancel = Hub_API_Parasut::cancel( $ps, (string) $order->get_meta( '_hub_parasut_invoice' ) );
				if ( is_wp_error( $cancel ) ) {
					Hub_Logger::add( 'parasut', 'error', sprintf( __( 'Sipariş #%s iptal: %s', 'hub-entegrasyon' ), $order_id, $cancel->get_error_message() ) );
				} else {
					$order->update_meta_data( '_hub_parasut_cancelled', 'yes' );
					$order->save();
					$order->add_order_note( __( 'Paraşüt faturası iptal edildi.', 'hub-entegrasyon' ) );
				}
			}
		}

		if ( Hub_Settings::is_enabled( 'birfatura' ) ) {
			$bf = Hub_Settings::get( 'birfatura' );
			if ( 'yes' === ( $bf['auto_create'] ?? 'no' ) && $to === ( $bf['trigger_status'] ?? 'completed' ) ) {
				self::create_birfatura_for_order( $order_id );
			}
			if ( in_array( $to, array( 'cancelled', 'refunded' ), true ) && 'yes' === ( $bf['cancel_on_cancel'] ?? 'yes' ) && $order instanceof WC_Order && $order->get_meta( '_hub_bf_uuid' ) && ! $order->get_meta( '_hub_bf_cancelled' ) ) {
				require_once HUB_PATH . 'includes/api/class-hub-api-birfatura.php';
				$cancel = Hub_API_Birfatura::cancel( $bf, (string) $order->get_meta( '_hub_bf_uuid' ), (string) $order->get_meta( '_hub_bf_type' ) );
				if ( is_wp_error( $cancel ) ) {
					Hub_Logger::add( 'birfatura', 'error', sprintf( __( 'Sipariş #%s iptal: %s', 'hub-entegrasyon' ), $order_id, $cancel->get_error_message() ) );
				} else {
					$order->update_meta_data( '_hub_bf_cancelled', 'yes' );
					$order->save();
					$order->add_order_note( __( 'BirFatura belgesi iptal edildi.', 'hub-entegrasyon' ) );
				}
			}
		}

		if ( Hub_Settings::is_enabled( 'trendyol_efaturam' ) ) {
			$tyf = Hub_Settings::get( 'trendyol_efaturam' );
			if ( 'yes' === ( $tyf['auto_create'] ?? 'no' ) && $to === ( $tyf['trigger_status'] ?? 'completed' ) ) {
				self::create_tyf_for_order( $order_id );
			}
		}

		if ( Hub_Settings::is_enabled( 'hb_efaturam' ) ) {
			$hbf = Hub_Settings::get( 'hb_efaturam' );
			if ( 'yes' === ( $hbf['auto_create'] ?? 'no' ) && $to === ( $hbf['trigger_status'] ?? 'completed' ) ) {
				self::create_hbf_for_order( $order_id );
			}
		}

		if ( Hub_Settings::is_enabled( 'dia' ) ) {
			$dia = Hub_Settings::get( 'dia' );
			if ( 'yes' === ( $dia['auto_create'] ?? 'no' ) && $to === ( $dia['trigger_status'] ?? 'completed' ) ) {
				self::create_dia_for_order( $order_id );
			}
			if ( in_array( $to, array( 'cancelled', 'refunded' ), true ) && 'yes' === ( $dia['cancel_on_cancel'] ?? 'yes' ) && $order instanceof WC_Order && $order->get_meta( '_hub_dia_key' ) && ! $order->get_meta( '_hub_dia_cancelled' ) ) {
				require_once HUB_PATH . 'includes/api/class-hub-api-dia.php';
				$cancel = Hub_API_Dia::cancel( $dia, (string) $order->get_meta( '_hub_dia_key' ) );
				if ( is_wp_error( $cancel ) ) {
					Hub_Logger::add( 'dia', 'error', sprintf( __( 'Sipariş #%s iptal: %s', 'hub-entegrasyon' ), $order_id, $cancel->get_error_message() ) );
				} else {
					$order->update_meta_data( '_hub_dia_cancelled', 'yes' );
					$order->save();
					$order->add_order_note( __( 'DİA faturası iptal edildi.', 'hub-entegrasyon' ) );
				}
			}
		}

		if ( Hub_Settings::is_enabled( 'kolaybi' ) ) {
			$kb = Hub_Settings::get( 'kolaybi' );
			if ( 'yes' === ( $kb['auto_create'] ?? 'no' ) && $to === ( $kb['trigger_status'] ?? 'completed' ) ) {
				self::create_kolaybi_for_order( $order_id );
			}
			if ( in_array( $to, array( 'cancelled', 'refunded' ), true ) && 'yes' === ( $kb['cancel_on_cancel'] ?? 'yes' ) && $order instanceof WC_Order && $order->get_meta( '_hub_kb_id' ) && ! $order->get_meta( '_hub_kb_cancelled' ) ) {
				require_once HUB_PATH . 'includes/api/class-hub-api-kolaybi.php';
				$cancel = Hub_API_Kolaybi::cancel( $kb, (string) $order->get_meta( '_hub_kb_id' ), (string) $order->get_meta( '_hub_kb_type' ) );
				if ( is_wp_error( $cancel ) ) {
					Hub_Logger::add( 'kolaybi', 'error', sprintf( __( 'Sipariş #%s iptal: %s', 'hub-entegrasyon' ), $order_id, $cancel->get_error_message() ) );
				} else {
					$order->update_meta_data( '_hub_kb_cancelled', 'yes' );
					$order->save();
					$order->add_order_note( __( 'KolayBi e-Arşiv faturası iptal edildi.', 'hub-entegrasyon' ) );
				}
			}
		}

		if ( Hub_Settings::is_enabled( 'uyumsoft' ) ) {
			$uy = Hub_Settings::get( 'uyumsoft' );
			if ( 'yes' === ( $uy['auto_create'] ?? 'no' ) && $to === ( $uy['trigger_status'] ?? 'completed' ) ) {
				self::create_uyumsoft_for_order( $order_id );
			}
			if ( in_array( $to, array( 'cancelled', 'refunded' ), true ) && 'yes' === ( $uy['cancel_on_cancel'] ?? 'yes' ) && $order instanceof WC_Order && $order->get_meta( '_hub_uy_uuid' ) && ! $order->get_meta( '_hub_uy_cancelled' ) ) {
				require_once HUB_PATH . 'includes/api/class-hub-api-uyumsoft.php';
				$cancel = Hub_API_Uyumsoft::cancel( $uy, (string) $order->get_meta( '_hub_uy_uuid' ), (string) $order->get_meta( '_hub_uy_type' ) );
				if ( is_wp_error( $cancel ) ) {
					Hub_Logger::add( 'uyumsoft', 'error', sprintf( __( 'Sipariş #%s iptal: %s', 'hub-entegrasyon' ), $order_id, $cancel->get_error_message() ) );
				} else {
					$order->update_meta_data( '_hub_uy_cancelled', 'yes' );
					$order->save();
					$order->add_order_note( __( 'Uyumsoft e-Arşiv faturası iptal edildi.', 'hub-entegrasyon' ) );
				}
			}
		}

		if ( $order instanceof WC_Order ) {
			if ( ! $market ) {
				Hub_SMS::on_status( $order, $to );
			}
			require_once HUB_PATH . 'includes/api/class-hub-api-telegram.php';
			Hub_API_Telegram::on_status( $order, $to );
		}
	}

	/**
	 * Create GİB e-Arşiv portal draft for an order.
	 *
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function create_gib_for_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( ! Hub_Settings::is_enabled( 'gib_earsiv' ) ) {
			return new WP_Error( 'hub_off', __( 'GİB e-Arşiv Portal kapalı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_gib_uuid' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten GİB taslağı var.', 'hub-entegrasyon' ) );
		}
		$gate = Hub_Invoice_Row::gate( $order, 'gib_earsiv' );
		if ( is_wp_error( $gate ) ) {
			Hub_Logger::add( 'gib_earsiv', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $gate->get_error_message() ) );
			return $gate;
		}

		require_once HUB_PATH . 'includes/api/class-hub-api-gib-earsiv.php';
		$settings = Hub_Settings::get( 'gib_earsiv' );
		$result   = Hub_API_Gib_Earsiv::create_draft_for_order( $order, $settings );
		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( 'gib_earsiv', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}

		$order->update_meta_data( '_hub_gib_uuid', $result['uuid'] );
		$note = $result['message'];
		if ( 'live' === ( $settings['environment'] ?? 'test' ) ) {
			$sms = Hub_API_Gib_Earsiv::start_sms( $settings );
			if ( is_wp_error( $sms ) ) {
				$note .= ' ' . $sms->get_error_message();
			} else {
				$order->update_meta_data( '_hub_gib_oid', $sms['oid'] );
				$tail = substr( preg_replace( '/\D+/', '', $sms['phone'] ), -4 );
				$note = sprintf( __( 'Taslak açıldı. SMS …%s numarasına gitti. Kodu sipariş kutusuna veya GİB menüsüne yazın.', 'hub-entegrasyon' ), $tail );
			}
		} else {
			$note .= ' ' . __( 'Test hesabında SMS gitmez.', 'hub-entegrasyon' );
		}
		$order->save();
		$order->add_order_note( $note );
		Hub_Logger::add( 'gib_earsiv', 'success', sprintf( __( 'Sipariş #%s GİB taslak %s', 'hub-entegrasyon' ), $order_id, $result['uuid'] ) );
		$result['message'] = $note;

		return $result;
	}

	/**
	 * Resend the GİB signing SMS.
	 */
	public static function ajax_gib_sms() {
		check_ajax_referer( 'hub_create_gib', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$result = self::gib_send_sms( absint( $_POST['order_id'] ?? 0 ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Unsigned GİB drafts.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function gib_pending_rows() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'limit'      => 40,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'meta_query' => array(
					array(
						'key'     => '_hub_gib_uuid',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$rows = array();
		foreach ( $orders as $order ) {
			if ( 'yes' === (string) $order->get_meta( '_hub_gib_signed' ) ) {
				continue;
			}
			$rows[] = array(
				'id'     => $order->get_id(),
				'number' => $order->get_order_number(),
				'name'   => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'total'  => wp_strip_all_tags( $order->get_formatted_order_total() ),
				'uuid'   => (string) $order->get_meta( '_hub_gib_uuid' ),
				'sms'    => $order->get_meta( '_hub_gib_oid' ) ? 'yes' : 'no',
			);
		}
		return $rows;
	}

	/**
	 * @param int $order_id Order id.
	 * @return array|WP_Error
	 */
	public static function gib_send_sms( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( '_hub_gib_uuid' ) || $order->get_meta( '_hub_gib_signed' ) ) {
			return new WP_Error( 'hub_gib', __( 'İmzalanacak taslak yok.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-gib-earsiv.php';
		$sms = Hub_API_Gib_Earsiv::start_sms( Hub_Settings::get( 'gib_earsiv' ) );
		if ( is_wp_error( $sms ) ) {
			return $sms;
		}
		$order->update_meta_data( '_hub_gib_oid', $sms['oid'] );
		$order->save();
		$tail = substr( preg_replace( '/\D+/', '', $sms['phone'] ), -4 );
		return array( 'message' => sprintf( __( 'SMS …%s numarasına gitti.', 'hub-entegrasyon' ), $tail ) );
	}

	/**
	 * @param int    $order_id Order id.
	 * @param string $code     SMS code.
	 * @return array|WP_Error
	 */
	public static function gib_sign_code( $order_id, $code ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( '_hub_gib_uuid' ) || ! $order->get_meta( '_hub_gib_oid' ) ) {
			return new WP_Error( 'hub_gib', __( 'Önce SMS gönderin.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_gib_signed' ) ) {
			return new WP_Error( 'hub_gib', __( 'Bu fatura zaten kesildi.', 'hub-entegrasyon' ) );
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-gib-earsiv.php';
		$signed = Hub_API_Gib_Earsiv::sign_sms(
			Hub_Settings::get( 'gib_earsiv' ),
			$code,
			(string) $order->get_meta( '_hub_gib_oid' ),
			(string) $order->get_meta( '_hub_gib_uuid' )
		);
		if ( is_wp_error( $signed ) ) {
			return $signed;
		}
		$order->update_meta_data( '_hub_gib_signed', 'yes' );
		$order->save();
		$order->add_order_note( __( 'GİB e-Arşiv faturası SMS koduyla kesildi.', 'hub-entegrasyon' ) );
		Hub_Logger::add( 'gib_earsiv', 'success', sprintf( __( 'Sipariş #%s GİB imzalandı', 'hub-entegrasyon' ), $order->get_id() ) );
		return array( 'message' => __( 'Fatura kesildi.', 'hub-entegrasyon' ) );
	}

	/**
	 * Sign the draft with the SMS code.
	 */
	public static function ajax_gib_sign() {
		check_ajax_referer( 'hub_create_gib', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Yetki yok.', 'hub-entegrasyon' ) ) );
		}
		$code   = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		$result = self::gib_sign_code( absint( $_POST['order_id'] ?? 0 ), $code );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Create shipment using the matching enabled carrier.
	 *
	 * @param int         $order_id Order id.
	 * @param string|null $force Carrier id.
	 * @return array|WP_Error
	 */
	public static function create_shipment_for_order( $order_id, $force = null ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'hub_no_order', __( 'Sipariş bulunamadı.', 'hub-entegrasyon' ) );
		}
		if ( $order->get_meta( '_hub_tracking' ) ) {
			return new WP_Error( 'hub_exists', __( 'Bu siparişte zaten takip numarası var.', 'hub-entegrasyon' ) );
		}

		$carrier = $force ? $force : self::detect_carrier( $order );
		if ( ! $carrier ) {
			return new WP_Error( 'hub_no_carrier', __( 'Aktif bir kargo entegrasyonu yok.', 'hub-entegrasyon' ) );
		}

		// Only Navlungo sends the amount to collect. Others would hand the parcel over for free.
		if ( 'cod' === $order->get_payment_method() && 'navlungo' !== $carrier && ! apply_filters( 'hub_allow_cod_without_collection', false, $order, $carrier ) ) {
			$error = new WP_Error( 'hub_cod', __( 'Kapıda ödemeli gönderi bu kargoda tahsilat bilgisiyle açılamıyor. Gönderiyi kargonun kendi panelinden oluşturun.', 'hub-entegrasyon' ) );
			Hub_Logger::add( $carrier, 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $error->get_error_message() ) );
			return $error;
		}

		if ( 'yurtici' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-yurtici.php';
			$result = Hub_API_Yurtici::create_for_order( $order );
		} elseif ( 'ptt' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-ptt.php';
			$result = Hub_API_Ptt::create_for_order( $order );
		} elseif ( 'aras' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-aras.php';
			$result = Hub_API_Aras::create_for_order( $order );
		} elseif ( 'dhl' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-dhl.php';
			$result = Hub_API_Dhl::create_for_order( $order );
		} elseif ( 'kolaygelsin' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-kolaygelsin.php';
			$result = Hub_API_Kolaygelsin::create_for_order( $order );
		} elseif ( 'surat' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-surat.php';
			$result = Hub_API_Surat::create_for_order( $order );
		} elseif ( 'hepsijet' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-hepsijet.php';
			$result = Hub_API_Hepsijet::create_for_order( $order );
		} elseif ( 'geliver' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-geliver.php';
			$result = Hub_API_Geliver::create_for_order( $order );
		} elseif ( 'navlungo' === $carrier ) {
			require_once HUB_PATH . 'includes/api/class-hub-api-navlungo.php';
			$result = Hub_API_Navlungo::create_for_order( $order );
		} else {
			return new WP_Error( 'hub_no_carrier', __( 'Aktif bir kargo entegrasyonu yok.', 'hub-entegrasyon' ) );
		}

		if ( is_wp_error( $result ) ) {
			Hub_Logger::add( $carrier, 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order_id, $result->get_error_message() ) );
			return $result;
		}

		$order->update_meta_data( '_hub_carrier', $carrier );
		$order->update_meta_data( '_hub_tracking', $result['tracking'] );
		if ( ! empty( $result['reference'] ) ) {
			$order->update_meta_data( '_hub_dhl_ref', $result['reference'] );
		}
		if ( ! empty( $result['barcode'] ) ) {
			$order->update_meta_data( '_hub_dhl_barcode', $result['barcode'] );
		}
		if ( ! empty( $result['zpl'] ) ) {
			$order->update_meta_data( '_hub_dhl_zpl', $result['zpl'] );
		}
		if ( ! empty( $result['label'] ) ) {
			$order->update_meta_data( '_hub_label', $result['label'] );
			$order->update_meta_data( '_hub_label_type', $result['label_type'] ?? 'html' );
		}
		$order->save();
		$order->add_order_note( sprintf( __( 'Kargo oluşturuldu (%1$s): %2$s', 'hub-entegrasyon' ), strtoupper( $carrier ), $result['tracking'] ) );
		Hub_SMS::on_shipped( $order );
		require_once HUB_PATH . 'includes/api/class-hub-api-telegram.php';
		Hub_API_Telegram::on_shipped( $order );
		Hub_Logger::add( $carrier, 'success', sprintf( __( 'Sipariş #%s kargoya verildi: %s', 'hub-entegrasyon' ), $order_id, $result['tracking'] ) );

		return array(
			'message'  => sprintf( __( 'Kargo oluşturuldu: %s', 'hub-entegrasyon' ), $result['tracking'] ),
			'tracking' => $result['tracking'],
		);
	}

	/**
	 * Whether the order has something to hand to a carrier.
	 *
	 * @param WC_Order|false $order Order.
	 * @return bool
	 */
	protected static function needs_carrier( $order ) {
		if ( ! $order ) {
			return false;
		}
		foreach ( $order->get_shipping_methods() as $method ) {
			if ( in_array( $method->get_method_id(), array( 'local_pickup', 'pickup_location' ), true ) ) {
				return false;
			}
		}
		foreach ( $order->get_items() as $item ) {
			$product = $item instanceof WC_Order_Item_Product ? $item->get_product() : null;
			if ( ! $product || $product->needs_shipping() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Carrier the customer picked at checkout.
	 *
	 * @param WC_Order $order Order.
	 * @return string|null
	 */
	protected static function chosen_carrier( $order ) {
		foreach ( $order->get_shipping_methods() as $method ) {
			$id = $method->get_method_id();
			if ( 'hub_yurtici' === $id && Hub_Settings::is_enabled( 'yurtici' ) ) {
				return 'yurtici';
			}
			if ( 'hub_ptt' === $id && Hub_Settings::is_enabled( 'ptt' ) ) {
				return 'ptt';
			}
			if ( 'hub_aras' === $id && Hub_Settings::is_enabled( 'aras' ) ) {
				return 'aras';
			}
			if ( 'hub_dhl' === $id && Hub_Settings::is_enabled( 'dhl' ) ) {
				return 'dhl';
			}
			if ( 'hub_kolaygelsin' === $id && Hub_Settings::is_enabled( 'kolaygelsin' ) ) {
				return 'kolaygelsin';
			}
			if ( 'hub_surat' === $id && Hub_Settings::is_enabled( 'surat' ) ) {
				return 'surat';
			}
			if ( 'hub_hepsijet' === $id && Hub_Settings::is_enabled( 'hepsijet' ) ) {
				return 'hepsijet';
			}
			if ( 'hub_geliver' === $id && Hub_Settings::is_enabled( 'geliver' ) ) {
				return 'geliver';
			}
			if ( 'hub_navlungo' === $id && Hub_Settings::is_enabled( 'navlungo' ) ) {
				return 'navlungo';
			}
		}
		return null;
	}

	/**
	 * Detect carrier from shipping method or first enabled.
	 *
	 * @param WC_Order $order Order.
	 * @return string|null
	 */
	protected static function detect_carrier( $order ) {
		$chosen = self::chosen_carrier( $order );
		if ( $chosen ) {
			return $chosen;
		}
		foreach ( array( 'yurtici', 'ptt', 'aras', 'dhl', 'kolaygelsin', 'surat', 'hepsijet', 'geliver', 'navlungo' ) as $id ) {
			if ( Hub_Settings::is_enabled( $id ) ) {
				return $id;
			}
		}
		return null;
	}

	/**
	 * Tracking cron placeholder — queries carriers that support it.
	 */
	public static function cron_tracking() {
		require_once HUB_PATH . 'includes/invoice/class-hub-invoice-service.php';
		require_once HUB_PATH . 'includes/catalog/class-hub-product-push.php';
		$steps = array(
			'invoice'     => array( 'Hub_Invoice_Service', 'cron_poll' ),
			'dhl'         => array( __CLASS__, 'cron_dhl' ),
			'carriers'    => array( __CLASS__, 'cron_carriers' ),
			'parasut'     => array( __CLASS__, 'cron_parasut' ),
			'birfatura'   => array( __CLASS__, 'cron_birfatura' ),
			'trendyol'    => array( 'Hub_Trendyol_Sync', 'cron' ),
			'hepsiburada' => array( 'Hub_Hepsiburada_Sync', 'cron' ),
			'ciceksepeti' => array( 'Hub_Ciceksepeti_Sync', 'cron' ),
			'amazon'      => array( 'Hub_Amazon_Sync', 'cron' ),
			'n11'         => array( 'Hub_N11_Sync', 'cron' ),
			'idefix'      => array( 'Hub_Idefix_Sync', 'cron' ),
			'shopier'     => array( 'Hub_Shopier_Sync', 'cron' ),
			'catalog'     => array( 'Hub_Product_Push', 'cron' ),
		);
		// One broken integration must not stop the others.
		foreach ( $steps as $channel => $step ) {
			try {
				call_user_func( $step );
			} catch ( \Throwable $e ) {
				Hub_Logger::add( $channel, 'error', $e->getMessage() );
			}
		}
	}

	/**
	 * Finish Paraşüt e-documents that were still running.
	 */
	protected static function cron_parasut() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'parasut' ) ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-parasut.php';
		$settings = Hub_Settings::get( 'parasut' );
		$orders   = wc_get_orders(
			array(
				'limit'      => 10,
				'meta_key'   => '_hub_parasut_job',
				'meta_compare' => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			if ( ! $order->get_meta( '_hub_parasut_job' ) || $order->get_meta( '_hub_parasut_doc_id' ) ) {
				continue;
			}
			$done = Hub_API_Parasut::finish( $settings, $order );
			if ( is_wp_error( $done ) ) {
				Hub_Logger::add( 'parasut', 'error', sprintf( __( 'Sipariş #%s: %s', 'hub-entegrasyon' ), $order->get_id(), $done->get_error_message() ) );
				continue;
			}
			if ( ! empty( $done['pending'] ) ) {
				continue;
			}
			self::store_parasut( $order, $done );
		}
	}

	/**
	 * Fetch BirFatura status and PDF link while the link is still missing.
	 */
	protected static function cron_birfatura() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'birfatura' ) ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-birfatura.php';
		$settings = Hub_Settings::get( 'birfatura' );
		$orders   = wc_get_orders(
			array(
				'limit'        => 10,
				'meta_key'     => '_hub_bf_uuid',
				'meta_compare' => 'EXISTS',
			)
		);
		foreach ( $orders as $order ) {
			$uuid = (string) $order->get_meta( '_hub_bf_uuid' );
			if ( '' === $uuid || $order->get_meta( '_hub_bf_pdf' ) || $order->get_meta( '_hub_bf_cancelled' ) ) {
				continue;
			}
			if ( (int) $order->get_meta( '_hub_bf_tries' ) >= 8 ) {
				continue;
			}
			$extra = Hub_API_Birfatura::refresh( $settings, $uuid, (string) $order->get_meta( '_hub_bf_type' ) );
			$order->update_meta_data( '_hub_bf_tries', (int) $order->get_meta( '_hub_bf_tries' ) + 1 );
			if ( ! empty( $extra['status'] ) ) {
				$order->update_meta_data( '_hub_bf_status', $extra['status'] );
			}
			if ( ! empty( $extra['pdf'] ) ) {
				$order->update_meta_data( '_hub_bf_pdf', $extra['pdf'] );
			}
			$order->save();
		}
	}

	/**
	 * Poll DHL eCommerce headline status.
	 */
	protected static function cron_dhl() {
		if ( ! function_exists( 'wc_get_orders' ) || ! Hub_Settings::is_enabled( 'dhl' ) ) {
			return;
		}
		$settings = Hub_Settings::get( 'dhl' );
		if ( 'yes' !== ( $settings['auto_tracking'] ?? 'yes' ) ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-dhl.php';
		$orders = wc_get_orders(
			array(
				'limit'      => 15,
				'status'     => array( 'processing', 'completed', 'on-hold' ),
				'meta_key'   => '_hub_carrier',
				'meta_value' => 'dhl',
			)
		);
		foreach ( $orders as $order ) {
			if ( '5' === (string) $order->get_meta( '_hub_dhl_status' ) ) {
				continue;
			}
			$ref = $order->get_meta( '_hub_dhl_ref' );
			if ( ! $ref ) {
				$ref = $order->get_meta( '_hub_tracking' );
			}
			if ( ! $ref ) {
				continue;
			}
			$track = Hub_API_Dhl::track( $settings, (string) $ref );
			if ( is_wp_error( $track ) || $track['code'] === (string) $order->get_meta( '_hub_dhl_status' ) ) {
				continue;
			}
			$order->update_meta_data( '_hub_dhl_status', $track['code'] );
			if ( '5' === $track['code'] && 'yes' === ( $settings['auto_complete_on_delivered'] ?? 'no' ) && $order->has_status( 'processing' ) ) {
				$order->update_status( 'completed', __( 'Kargo teslim edildi — otomatik tamamlandı.', 'hub-entegrasyon' ) );
			} else {
				$order->save();
			}
			$order->add_order_note( sprintf( __( 'DHL eCommerce: %s', 'hub-entegrasyon' ), $track['label'] ) );
		}
	}

	/**
	 * Poll Kolay Gelsin, Sürat and HepsiJET.
	 */
	protected static function cron_carriers() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$map = array(
			'yurtici'     => 'Hub_API_Yurtici',
			'aras'        => 'Hub_API_Aras',
			'ptt'         => 'Hub_API_Ptt',
			'kolaygelsin' => 'Hub_API_Kolaygelsin',
			'surat'       => 'Hub_API_Surat',
			'hepsijet'    => 'Hub_API_Hepsijet',
			'geliver'     => 'Hub_API_Geliver',
			'navlungo'    => 'Hub_API_Navlungo',
		);
		foreach ( $map as $id => $class ) {
			if ( ! Hub_Settings::is_enabled( $id ) ) {
				continue;
			}
			$settings = Hub_Settings::get( $id );
			if ( 'yes' !== ( $settings['auto_tracking'] ?? ( $settings['cron_sync'] ?? 'yes' ) ) ) {
				continue;
			}
			require_once HUB_PATH . 'includes/api/class-hub-api-' . $id . '.php';
			$orders = wc_get_orders(
				array(
					'limit'      => 200,
					'date_created' => '>' . ( time() - 45 * DAY_IN_SECONDS ),
					'status'     => array( 'processing', 'completed', 'on-hold' ),
					'meta_key'   => '_hub_carrier',
					'meta_value' => $id,
				)
			);
			// Random order, so old open shipments are asked too.
			shuffle( $orders );
			$asked = 0;
			foreach ( $orders as $order ) {
				if ( $order->get_meta( '_hub_track_done' ) || ! $order->get_meta( '_hub_tracking' ) ) {
					continue;
				}
				if ( ++$asked > 25 ) {
					break;
				}
				$lookup = (string) $order->get_meta( '_hub_tracking' );
				if ( ( 'geliver' === $id || 'navlungo' === $id ) && $order->get_meta( '_hub_dhl_ref' ) ) {
					$lookup = (string) $order->get_meta( '_hub_dhl_ref' );
				}
				$track = $class::track( $settings, $lookup );
				if ( is_wp_error( $track ) ) {
					continue;
				}
				$fresh = ! empty( $track['tracking'] ) && $track['tracking'] !== (string) $order->get_meta( '_hub_tracking' );
				if ( ! $fresh && $track['label'] === (string) $order->get_meta( '_hub_track_status' ) ) {
					continue;
				}
				if ( $fresh ) {
					$order->update_meta_data( '_hub_tracking', $track['tracking'] );
				}
				$order->update_meta_data( '_hub_track_status', $track['label'] );
				if ( ! empty( $track['done'] ) ) {
					$order->update_meta_data( '_hub_track_done', 'yes' );
					if ( empty( $track['lost'] ) && 'yes' === ( $settings['auto_complete_on_delivered'] ?? 'no' ) && $order->has_status( 'processing' ) ) {
						$order->update_status( 'completed', __( 'Kargo teslim edildi — otomatik tamamlandı.', 'hub-entegrasyon' ) );
					}
				}
				$order->save();
				$order->add_order_note( $track['label'] );
			}
		}
	}

	/**
	 * Cancel the carrier shipment when the order is cancelled.
	 *
	 * @param WC_Order $order Order.
	 * @param int      $order_id Order id.
	 */
	protected static function maybe_cancel_shipment( $order, $order_id ) {
		$carrier = (string) $order->get_meta( '_hub_carrier' );
		$classes = array(
			'yurtici'     => 'Hub_API_Yurtici',
			'aras'        => 'Hub_API_Aras',
			'dhl'         => 'Hub_API_Dhl',
			'kolaygelsin' => 'Hub_API_Kolaygelsin',
			'surat'       => 'Hub_API_Surat',
			'hepsijet'    => 'Hub_API_Hepsijet',
			'geliver'     => 'Hub_API_Geliver',
			'navlungo'    => 'Hub_API_Navlungo',
		);
		if ( ! isset( $classes[ $carrier ] ) || ! Hub_Settings::is_enabled( $carrier ) ) {
			return;
		}
		$settings = Hub_Settings::get( $carrier );
		if ( 'yes' !== ( $settings['cancel_on_cancel'] ?? 'yes' ) ) {
			return;
		}
		if ( $order->get_meta( '_hub_cargo_cancelled' ) || $order->get_meta( '_hub_dhl_cancelled' ) ) {
			return;
		}
		require_once HUB_PATH . 'includes/api/class-hub-api-' . $carrier . '.php';
		if ( 'dhl' === $carrier ) {
			$ref    = $order->get_meta( '_hub_dhl_ref' ) ? $order->get_meta( '_hub_dhl_ref' ) : Hub_API_Dhl::reference( $order );
			$cancel = Hub_API_Dhl::cancel( $settings, (string) $ref, (string) $order->get_meta( '_hub_tracking' ) );
		} elseif ( 'geliver' === $carrier ) {
			$sid    = $order->get_meta( '_hub_dhl_ref' ) ? $order->get_meta( '_hub_dhl_ref' ) : $order->get_meta( '_hub_tracking' );
			$cancel = Hub_API_Geliver::cancel( $settings, (string) $sid );
		} elseif ( 'navlungo' === $carrier ) {
			$sid    = $order->get_meta( '_hub_dhl_ref' ) ? $order->get_meta( '_hub_dhl_ref' ) : $order->get_meta( '_hub_tracking' );
			$cancel = Hub_API_Navlungo::cancel( $settings, (string) $sid );
		} else {
			$cancel = $classes[ $carrier ]::cancel( $settings, (string) $order->get_meta( '_hub_tracking' ) );
		}
		if ( is_wp_error( $cancel ) ) {
			Hub_Logger::add( $carrier, 'error', sprintf( __( 'Sipariş #%s iptal: %s', 'hub-entegrasyon' ), $order_id, $cancel->get_error_message() ) );
			return;
		}
		$order->update_meta_data( '_hub_cargo_cancelled', 'yes' );
		if ( 'dhl' === $carrier ) {
			$order->update_meta_data( '_hub_dhl_cancelled', 'yes' );
		}
		$order->save();
		$order->add_order_note( __( 'Kargo gönderisi iptal edildi.', 'hub-entegrasyon' ) );
	}

	/**
	 * Download stored ZPL label.
	 */
	public static function ajax_dhl_label() {
		check_ajax_referer( 'hub_dhl_label' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Yetki yok.', 'hub-entegrasyon' ) );
		}
		$order = wc_get_order( absint( $_GET['order_id'] ?? 0 ) );
		if ( ! $order || ! $order->get_meta( '_hub_dhl_zpl' ) ) {
			wp_die( esc_html__( 'Etiket yok.', 'hub-entegrasyon' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="dhl-' . $order->get_id() . '.zpl"' );
		echo $order->get_meta( '_hub_dhl_zpl' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Download Kolay Gelsin HTML or HepsiJET PDF label.
	 */
	public static function ajax_cargo_label() {
		check_ajax_referer( 'hub_cargo_label' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Yetki yok.', 'hub-entegrasyon' ) );
		}
		$order = wc_get_order( absint( $_GET['order_id'] ?? 0 ) );
		$raw   = $order ? (string) $order->get_meta( '_hub_label' ) : '';
		if ( ! $order || '' === $raw ) {
			wp_die( esc_html__( 'Etiket yok.', 'hub-entegrasyon' ) );
		}
		nocache_headers();
		if ( 'pdf' === $order->get_meta( '_hub_label_type' ) ) {
			header( 'Content-Type: application/pdf' );
			header( 'Content-Disposition: attachment; filename="kargo-' . $order->get_id() . '.pdf"' );
			echo base64_decode( $raw ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="kargo-' . $order->get_id() . '.html"' );
		echo $raw; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Test connection dispatcher.
	 *
	 * @param string               $id        Integration id.
	 * @param array<string,mixed> $overrides Optional settings overrides for this run.
	 * @return array|WP_Error
	 */
	public static function test_connection( $id, $overrides = array() ) {
		$settings = Hub_Settings::get( $id );
		if ( is_array( $overrides ) && $overrides ) {
			$settings = array_merge( $settings, $overrides );
		}
		if ( in_array( $id, array( 'yurtici', 'ptt', 'aras', 'surat' ), true ) && ! class_exists( 'SoapClient' ) ) {
			return new WP_Error( 'hub_no_soap', __( 'PHP SoapClient yüklü değil.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}

		require_once HUB_PATH . 'includes/api/class-hub-api-yurtici.php';
		require_once HUB_PATH . 'includes/api/class-hub-api-ptt.php';
		require_once HUB_PATH . 'includes/api/class-hub-api-aras.php';
		require_once HUB_PATH . 'includes/api/class-hub-api-qnb-esolutions.php';
		require_once HUB_PATH . 'includes/api/class-hub-api-gib-earsiv.php';

		switch ( $id ) {
			case 'yurtici':
				return Hub_API_Yurtici::test( $settings );
			case 'ptt':
				return Hub_API_Ptt::test( $settings );
			case 'aras':
				return Hub_API_Aras::test( $settings );
			case 'dhl':
				require_once HUB_PATH . 'includes/api/class-hub-api-dhl.php';
				return Hub_API_Dhl::test( $settings );
			case 'kolaygelsin':
				require_once HUB_PATH . 'includes/api/class-hub-api-kolaygelsin.php';
				return Hub_API_Kolaygelsin::test( $settings );
			case 'surat':
				require_once HUB_PATH . 'includes/api/class-hub-api-surat.php';
				return Hub_API_Surat::test( $settings );
			case 'hepsijet':
				require_once HUB_PATH . 'includes/api/class-hub-api-hepsijet.php';
				return Hub_API_Hepsijet::test( $settings );
			case 'geliver':
				require_once HUB_PATH . 'includes/api/class-hub-api-geliver.php';
				return Hub_API_Geliver::test( $settings );
			case 'navlungo':
				require_once HUB_PATH . 'includes/api/class-hub-api-navlungo.php';
				return Hub_API_Navlungo::test( $settings );
			case 'qnb_esolutions':
				return Hub_API_Qnb_Esolutions::test( $settings );
			case 'gib_earsiv':
				return Hub_API_Gib_Earsiv::test( $settings );
			case 'bizimhesap':
				require_once HUB_PATH . 'includes/api/class-hub-api-bizimhesap.php';
				return Hub_API_Bizimhesap::test( $settings );
			case 'parasut':
				require_once HUB_PATH . 'includes/api/class-hub-api-parasut.php';
				return Hub_API_Parasut::test( $settings );
			case 'birfatura':
				require_once HUB_PATH . 'includes/api/class-hub-api-birfatura.php';
				return Hub_API_Birfatura::test( $settings );
			case 'trendyol':
				require_once HUB_PATH . 'includes/api/class-hub-api-trendyol.php';
				return Hub_API_Trendyol::test( $settings );
			case 'hepsiburada':
				require_once HUB_PATH . 'includes/api/class-hub-api-hepsiburada.php';
				return Hub_API_Hepsiburada::test( $settings );
			case 'ciceksepeti':
				require_once HUB_PATH . 'includes/api/class-hub-api-ciceksepeti.php';
				return Hub_API_Ciceksepeti::test( $settings );
			case 'amazon':
				require_once HUB_PATH . 'includes/api/class-hub-api-amazon.php';
				return Hub_API_Amazon::test( $settings );
			case 'n11':
				require_once HUB_PATH . 'includes/api/class-hub-api-n11.php';
				return Hub_API_N11::test( $settings );
			case 'idefix':
				require_once HUB_PATH . 'includes/api/class-hub-api-idefix.php';
				return Hub_API_Idefix::test( $settings );
			case 'shopier':
				require_once HUB_PATH . 'includes/api/class-hub-api-shopier.php';
				return Hub_API_Shopier::test( $settings );
			case 'trendyol_efaturam':
				require_once HUB_PATH . 'includes/api/class-hub-api-trendyol-efaturam.php';
				return Hub_API_Trendyol_Efaturam::test( $settings );
			case 'hb_efaturam':
				require_once HUB_PATH . 'includes/api/class-hub-api-hb-efaturam.php';
				return Hub_API_Hb_Efaturam::test( $settings );
			case 'dia':
				require_once HUB_PATH . 'includes/api/class-hub-api-dia.php';
				return Hub_API_Dia::test( $settings );
			case 'kolaybi':
				require_once HUB_PATH . 'includes/api/class-hub-api-kolaybi.php';
				return Hub_API_Kolaybi::test( $settings );
			case 'uyumsoft':
				require_once HUB_PATH . 'includes/api/class-hub-api-uyumsoft.php';
				return Hub_API_Uyumsoft::test( $settings );
			case 'qnb':
				if ( empty( $settings['merchant_id'] ) || empty( $settings['merchant_pass'] ) ) {
					return new WP_Error( 'hub_cfg', __( 'MerchantID ve şifre gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
				}
				return array( 'message' => __( 'QNB kimlik bilgileri kayıtlı. Canlı işlem checkout’ta doğrulanır.', 'hub-entegrasyon' ) );
			case 'vakifbank':
				if ( empty( $settings['merchant_id'] ) || empty( $settings['terminal_no'] ) ) {
					return new WP_Error( 'hub_cfg', __( 'MerchantId ve TerminalNo gerekli.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
				}
				return array( 'message' => __( 'VakıfBank kimlik bilgileri kayıtlı. 3D işlem checkout’ta doğrulanır.', 'hub-entegrasyon' ) );
			case 'kuveytturk':
				require_once HUB_PATH . 'includes/api/class-hub-api-kuveytturk.php';
				return Hub_API_Kuveytturk::test( $settings );
			case 'ziraatpay':
				require_once HUB_PATH . 'includes/api/class-hub-api-ziraatpay.php';
				return Hub_API_Ziraatpay::test( $settings );
			case 'akbank':
				require_once HUB_PATH . 'includes/api/class-hub-api-akbank.php';
				return Hub_API_Akbank::test( $settings );
			case 'iyzico':
				require_once HUB_PATH . 'includes/api/class-hub-api-iyzico.php';
				return Hub_API_Iyzico::test( $settings );
			case 'paytr':
				require_once HUB_PATH . 'includes/api/class-hub-api-paytr.php';
				return Hub_API_Paytr::test( $settings );
			case 'telegram':
				require_once HUB_PATH . 'includes/api/class-hub-api-telegram.php';
				return Hub_API_Telegram::test( $settings );
			case 'mailjet':
				require_once HUB_PATH . 'includes/api/class-hub-api-mailjet.php';
				return Hub_API_Mailjet::test( $settings );
			case 'sendgrid':
				require_once HUB_PATH . 'includes/api/class-hub-api-sendgrid.php';
				return Hub_API_Sendgrid::test( $settings );
			case 'mailgun':
				require_once HUB_PATH . 'includes/api/class-hub-api-mailgun.php';
				return Hub_API_Mailgun::test( $settings );
			case 'brevo':
				require_once HUB_PATH . 'includes/api/class-hub-api-brevo.php';
				return Hub_API_Brevo::test( $settings );
			case 'amazonses':
				require_once HUB_PATH . 'includes/api/class-hub-api-ses.php';
				return Hub_API_Ses::test( $settings );
			case 'smtp':
				require_once HUB_PATH . 'includes/api/class-hub-api-smtp.php';
				return Hub_API_Smtp::test( $settings );
			case 'cicekci':
				require_once HUB_PATH . 'includes/class-hub-cicekci.php';
				return Hub_Cicekci::test();
			case 'havale':
				require_once HUB_PATH . 'includes/class-hub-havale.php';
				return Hub_Havale::test();
			case 'ozel_indirim':
				require_once HUB_PATH . 'includes/class-hub-discount.php';
				return Hub_Discount::test();
			case 'ek_urun':
				require_once HUB_PATH . 'includes/class-hub-addon.php';
				return Hub_Addon::test();
			case 'fiyat_ayar':
				require_once HUB_PATH . 'includes/class-hub-price-adjust.php';
				return Hub_Price_Adjust::test();
			case 'analytics':
				require_once HUB_PATH . 'includes/class-hub-analytics.php';
				return Hub_Analytics::test();
			case 'otp':
				require_once HUB_PATH . 'includes/class-hub-otp.php';
				return Hub_Otp::test();
			case 'passkey':
				require_once HUB_PATH . 'includes/class-hub-passkey.php';
				return Hub_Passkey::test();
			case 'captcha':
				require_once HUB_PATH . 'includes/class-hub-captcha.php';
				return Hub_Captcha::test();
			case 'ssl':
				require_once HUB_PATH . 'includes/class-hub-ssl.php';
				return Hub_Ssl::test();
			case 'forms':
				require_once HUB_PATH . 'includes/class-hub-forms.php';
				return Hub_Forms::test();
			case 'netgsm':
				require_once HUB_PATH . 'includes/api/class-hub-api-netgsm.php';
				return Hub_API_Netgsm::test( $settings );
			case 'vatansms':
				require_once HUB_PATH . 'includes/api/class-hub-api-vatansms.php';
				return Hub_API_Vatansms::test( $settings );
			case 'verimor':
				require_once HUB_PATH . 'includes/api/class-hub-api-verimor.php';
				return Hub_API_Verimor::test( $settings );
			case 'bulksms':
				require_once HUB_PATH . 'includes/api/class-hub-api-bulksms.php';
				return Hub_API_Bulksms::test( $settings );
			case 'mutlucell':
				require_once HUB_PATH . 'includes/api/class-hub-api-mutlucell.php';
				return Hub_API_Mutlucell::test( $settings );
			case 'shopier_pos':
				require_once HUB_PATH . 'includes/gateways/class-hub-gateway-shopier-pos.php';
				return Hub_Gateway_Shopier_Pos::test( $settings );
			case 'tosla':
				require_once HUB_PATH . 'includes/api/class-hub-api-tosla.php';
				return Hub_API_Tosla::test( $settings );
			case 'garanti':
				require_once HUB_PATH . 'includes/api/class-hub-api-garanti.php';
				return Hub_API_Garanti::test( $settings );
			case 'vakifkatilim':
				require_once HUB_PATH . 'includes/api/class-hub-api-vakifkatilim.php';
				return Hub_API_Vakifkatilim::test( $settings );
			case 'posnet':
				require_once HUB_PATH . 'includes/api/class-hub-api-posnet.php';
				return Hub_API_Posnet::test( $settings );
			case 'isbank':
			case 'teb':
			case 'turkiyefinans':
			case 'ziraatbank':
				require_once HUB_PATH . 'includes/api/class-hub-api-nestpay.php';
				return Hub_API_Nestpay::test( $settings, $id );
			case 'moka':
				require_once HUB_PATH . 'includes/api/class-hub-api-moka.php';
				return Hub_API_Moka::test( $settings );
			case 'wise':
				require_once HUB_PATH . 'includes/api/class-hub-api-wise.php';
				return Hub_API_Wise::test( $settings );
			case 'craftgate':
				require_once HUB_PATH . 'includes/api/class-hub-api-craftgate.php';
				return Hub_API_Craftgate::test( $settings );
			default:
				return new WP_Error( 'hub_no_test', __( 'Bu entegrasyon için test yok.', 'hub-entegrasyon' ), array( 'status' => 400 ) );
		}
	}

	/**
	 * Show tracking button on the customer order detail page.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function customer_tracking_button( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$carrier  = (string) $order->get_meta( '_hub_carrier' );
		$tracking = (string) $order->get_meta( '_hub_tracking' );
		if ( '' === $tracking || '' === $carrier ) {
			return;
		}
		require_once HUB_PATH . 'includes/shipping/class-hub-shipping-method.php';
		$url = Hub_Shipping_Base::tracking_url( $carrier, $tracking );
		if ( '' === $url ) {
			return;
		}
		echo '<p style="margin:16px 0"><a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Kargonuzu Takip Edin', 'hub-entegrasyon' ) . ' &rarr;</a></p>';
	}

	/**
	 * Add tracking link to order emails.
	 *
	 * @param WC_Order $order Order.
	 * @param bool     $sent_to_admin Sent to admin.
	 * @param bool     $plain_text Plain text.
	 */
	public static function email_tracking_link( $order, $sent_to_admin = false, $plain_text = false ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$carrier  = (string) $order->get_meta( '_hub_carrier' );
		$tracking = (string) $order->get_meta( '_hub_tracking' );
		if ( '' === $tracking || '' === $carrier ) {
			return;
		}
		require_once HUB_PATH . 'includes/shipping/class-hub-shipping-method.php';
		$url = Hub_Shipping_Base::tracking_url( $carrier, $tracking );
		if ( '' === $url ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Kargo takip:', 'hub-entegrasyon' ) . ' ' . esc_url( $url ) . "\n";
		} else {
			echo '<p><strong>' . esc_html__( 'Kargo Takip:', 'hub-entegrasyon' ) . '</strong> <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $tracking ) . '</a></p>';
		}
	}
}
