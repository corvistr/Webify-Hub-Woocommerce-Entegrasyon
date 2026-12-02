<?php
/**
 * Integration catalog.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Registry
 */
class Hub_Registry {

	/**
	 * All integrations.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all() {
		$items = array_merge(
			self::payments(),
			self::shipping(),
			self::invoices(),
			self::marketplaces(),
			self::sms(),
			self::special()
		);

		/**
		 * Allow extra modules.
		 *
		 * @param array $items Catalog.
		 */
		return apply_filters( 'hub_entegrasyon_registry', $items );
	}

	/**
	 * Get one integration.
	 *
	 * @param string $id Integration id.
	 * @return array<string,mixed>|null
	 */
	public static function get( $id ) {
		foreach ( self::all() as $item ) {
			if ( $item['id'] === $id ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Default settings for an integration.
	 *
	 * @param string $id Integration id.
	 * @return array<string,mixed>
	 */
	public static function defaults( $id ) {
		$meta = self::get( $id );
		$out  = array( 'enabled' => 'no' );
		if ( ! $meta ) {
			return $out;
		}
		foreach ( $meta['fields'] as $field ) {
			$out[ $field['key'] ] = isset( $field['default'] ) ? $field['default'] : ( 'toggle' === $field['type'] ? 'no' : '' );
		}
		return $out;
	}

	/**
	 * Payment modules.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected static function payments() {
		$env = array(
			array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
			array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
		);

		return array(
			array(
				'id'          => 'qnb',
				'type'        => 'payment',
				'name'        => 'QNB PayFor',
				'brand'       => '#8A1538',
				'description' => __( 'QNB sanal POS — 3D Host ile kart bilgisi banka sayfasında alınır.', 'hub-entegrasyon' ),
				'logo'        => 'qnb.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (QNB)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz QNB güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'mbr_id', 'text', __( 'Kurum kodu (MbrId)', 'hub-entegrasyon' ), 'api', '5', true ),
					self::field( 'merchant_id', 'text', __( 'Üye işyeri no (MerchantID)', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'merchant_pass', __( 'Üye işyeri şifresi (MerchantPass)', 'hub-entegrasyon' ), 'api' ),
					self::field( 'user_code', 'text', __( 'Kullanıcı kodu (UserCode)', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'store_key', 'password', __( 'Store key (opsiyonel)', 'hub-entegrasyon' ), 'api', '', false, true ),
					self::select(
						'txn_type',
						__( 'İşlem tipi', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'Auth', 'label' => __( 'Satış (Auth)', 'hub-entegrasyon' ) ),
							array( 'value' => 'PreAuth', 'label' => __( 'Ön otorizasyon', 'hub-entegrasyon' ) ),
						),
						'Auth'
					),
					self::field( 'installment', 'number', __( 'Varsayılan taksit', 'hub-entegrasyon' ), 'checkout', '0' ),
				),
			),
			array(
				'id'          => 'vakifbank',
				'type'        => 'payment',
				'name'        => 'VakıfBank Sanal POS',
				'brand'       => '#F5C518',
				'description' => __( 'VakıfBank 3D GET724 MPI + VPOS 724 satış entegrasyonu.', 'hub-entegrasyon' ),
				'logo'        => 'vakifbank.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (VakıfBank)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( '3D Secure ile güvenli ödeme.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'merchant_id', 'text', __( 'Üye işyeri no (MerchantId)', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'merchant_password', __( 'Üye işyeri şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'terminal_no', 'text', __( 'Terminal no', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'mpi_url', 'url', __( 'MPI Enrollment URL (opsiyonel)', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'vpos_url', 'url', __( 'VPOS URL (opsiyonel)', 'hub-entegrasyon' ), 'api', '' ),
					self::select(
						'installment_mode',
						__( 'Taksit', 'hub-entegrasyon' ),
						'checkout',
						array(
							array( 'value' => '0', 'label' => __( 'Tek çekim', 'hub-entegrasyon' ) ),
							array( 'value' => 'customer', 'label' => __( 'Müşteri seçsin', 'hub-entegrasyon' ) ),
						),
						'0'
					),
				),
			),
			array(
				'id'          => 'kuveytturk',
				'type'        => 'payment',
				'name'        => 'Kuveyt Türk KTPay',
				'brand'       => '#006B3F',
				'description' => __( 'Kuveyt Türk sanal POS — 3D / non-3D ve onus kart taksiti.', 'hub-entegrasyon' ),
				'logo'        => 'kuveytturk.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Kuveyt Türk)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz Kuveyt Türk altyapısıyla işlenir.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'merchant_id', 'text', __( 'Üye işyeri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'customer_id', 'text', __( 'Müşteri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'api_username', 'text', __( 'API kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'api_password', __( 'API şifre', 'hub-entegrasyon' ), 'api' ),
					self::toggle( 'td_mode', __( 'Her zaman 3D Secure', 'hub-entegrasyon' ), 'checkout', 'yes' ),
					self::field( 'td_overamount', 'number', __( '3D eşiği (3D kapalıysa bu tutarın üstü)', 'hub-entegrasyon' ), 'checkout', '0' ),
					self::toggle( 'installment_mode', __( 'Onus kartlarda taksit', 'hub-entegrasyon' ), 'checkout', 'no' ),
				),
			),
			array(
				'id'          => 'ziraatpay',
				'type'        => 'payment',
				'name'        => 'ZiraatPay',
				'brand'       => '#E30613',
				'description' => __( 'ZiraatPay sanal POS — Direct POST 3D, ortak ödeme sayfası ve iade.', 'hub-entegrasyon' ),
				'logo'        => 'ziraatpay.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (ZiraatPay)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz ZiraatPay güvenli altyapısıyla işlenir.', 'hub-entegrasyon' ) ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
							array( 'value' => 'entegrasyon', 'label' => __( 'Entegrasyon', 'hub-entegrasyon' ) ),
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
						),
						'test'
					),
					self::field( 'merchant', 'text', __( 'Üye işyeri kodu (MERCHANT)', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'merchant_user', 'text', __( 'API kullanıcı (MERCHANTUSER)', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'merchant_password', __( 'API şifre (MERCHANTPASSWORD)', 'hub-entegrasyon' ), 'api' ),
					self::field( 'secret_key', 'password', __( 'Secret key (hash doğrulama)', 'hub-entegrasyon' ), 'api', '', true, true ),
					self::select(
						'pay_mode',
						__( 'Entegrasyon modeli', 'hub-entegrasyon' ),
						'checkout',
						array(
							array( 'value' => 'direct3d', 'label' => __( 'Direct POST 3D (kendi form)', 'hub-entegrasyon' ) ),
							array( 'value' => 'hpp', 'label' => __( 'Ortak ödeme sayfası (HPP)', 'hub-entegrasyon' ) ),
						),
						'direct3d'
					),
					self::toggle( 'installment_mode', __( 'BIN ile taksit sorgula', 'hub-entegrasyon' ), 'checkout', 'no' ),
				),
			),
			array(
				'id'          => 'akbank',
				'type'        => 'payment',
				'name'        => 'Akbank Sanal POS',
				'brand'       => '#C4161C',
				'description' => __( 'Akbank 3D Pay Hosting — kart banka sayfasında, iade ve işlem sorgulama.', 'hub-entegrasyon' ),
				'logo'        => 'akbank.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Akbank)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz Akbank ortak ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'merchant_no', 'text', __( 'Üye işyeri numarası', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'merchant_safe_id', 'text', __( 'Güvenli işyeri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'terminal_safe_id', 'text', __( 'Güvenli terminal numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'secret_key', 'password', __( 'Güvenlik anahtarı', 'hub-entegrasyon' ), 'api', '', true, true ),
					self::field( 'portal_user', 'text', __( 'Portal kullanıcı adı', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'portal_password', 'password', __( 'Portal şifre', 'hub-entegrasyon' ), 'api', '', false, true ),
					self::field( 'portal_otp', 'text', __( 'Portal OTP', 'hub-entegrasyon' ), 'api', '' ),
					self::select(
						'txn_code',
						__( 'İşlem tipi', 'hub-entegrasyon' ),
						'checkout',
						array(
							array( 'value' => '3000', 'label' => __( 'Güvenli satış (3000)', 'hub-entegrasyon' ) ),
							array( 'value' => '3004', 'label' => __( 'Güvenli ön provizyon (3004)', 'hub-entegrasyon' ) ),
						),
						'3000'
					),
					self::field( 'install_count', 'number', __( 'Varsayılan taksit', 'hub-entegrasyon' ), 'checkout', '1' ),
				),
			),
			array(
				'id'          => 'iyzico',
				'type'        => 'payment',
				'name'        => 'iyzico',
				'brand'       => '#2F6BFF',
				'description' => __( 'iyzico Checkout Form — kart iyzico sayfasında, iptal ve iade.', 'hub-entegrasyon' ),
				'logo'        => 'iyzico.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (iyzico)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz iyzico güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'api_key', 'text', __( 'API anahtarı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'secret_key', __( 'Güvenlik anahtarı', 'hub-entegrasyon' ), 'api' ),
				),
			),
			array(
				'id'          => 'paytr',
				'type'        => 'payment',
				'name'        => 'PayTR',
				'brand'       => '#1A9AD6',
				'description' => __( 'PayTR iFrame (3D Host) veya Direkt API (3D Pay / NonSecure). Bildirim adresi: WooCommerce API hub_paytr.', 'hub-entegrasyon' ),
				'logo'        => 'paytr.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (PayTR)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz PayTR altyapısıyla alınır.', 'hub-entegrasyon' ) ),
					self::select(
						'pay_mode',
						__( 'Ödeme modeli', 'hub-entegrasyon' ),
						'checkout',
						array(
							array( 'value' => 'iframe', 'label' => __( 'iFrame (3D Host)', 'hub-entegrasyon' ) ),
							array( 'value' => 'direct', 'label' => __( 'Direkt API (3D Pay)', 'hub-entegrasyon' ) ),
							array( 'value' => 'nonsecure', 'label' => __( 'Direkt API (NonSecure)', 'hub-entegrasyon' ) ),
						),
						'iframe'
					),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'merchant_id', 'text', __( 'Üye işyeri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'merchant_key', __( 'Mağaza parolası', 'hub-entegrasyon' ), 'api' ),
					self::secret( 'merchant_salt', __( 'Mağaza gizli anahtarı', 'hub-entegrasyon' ), 'api' ),
				),
			),
			array(
				'id'          => 'shopier_pos',
				'type'        => 'payment',
				'name'        => 'Shopier POS',
				'brand'       => '#6C3CE1',
				'description' => __( 'Shopier ödeme modülü. Kart Shopier sayfasında alınır. Mağaza API kartından ayrıdır.', 'hub-entegrasyon' ),
				'logo'        => 'shopier-pos.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Shopier)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Ödeme Shopier sayfasında tamamlanır.', 'hub-entegrasyon' ) ),
					self::field( 'api_key', 'text', __( 'API anahtarı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'api_secret', __( 'Gizli anahtar', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'website_index',
						__( 'Site sırası', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => '1', 'label' => '1' ),
							array( 'value' => '2', 'label' => '2' ),
							array( 'value' => '3', 'label' => '3' ),
							array( 'value' => '4', 'label' => '4' ),
							array( 'value' => '5', 'label' => '5' ),
						),
						'1'
					),
				),
			),
			array(
				'id'          => 'tosla',
				'type'        => 'payment',
				'name'        => 'Tosla',
				'brand'       => '#E30613',
				'description' => __( 'Tosla 3D Host — kart Tosla sayfasında, iptal ve iade.', 'hub-entegrasyon' ),
				'logo'        => 'tosla.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Tosla)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz Tosla güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'merchant_id', 'text', __( 'Üye işyeri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'api_user', 'text', __( 'API kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'api_password', __( 'API şifresi', 'hub-entegrasyon' ), 'api' ),
				),
			),
			array(
				'id'          => 'garanti',
				'type'        => 'payment',
				'name'        => 'Garanti BBVA Sanal POS',
				'brand'       => '#0C7A45',
				'description' => __( 'Garanti ortak ödeme sayfası — kart bankada, iptal ve iade.', 'hub-entegrasyon' ),
				'logo'        => 'garanti.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Garanti BBVA)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz Garanti BBVA güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'merchant_id', 'text', __( 'Üye işyeri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'prov_user', 'text', __( 'Provizyon kullanıcısı', 'hub-entegrasyon' ), 'api', 'PROVAUT', true ),
					self::secret( 'prov_password', __( 'Provizyon şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'terminal_id', 'text', __( 'Terminal numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'store_key', __( 'Mağaza anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'refund_user', 'text', __( 'İade kullanıcısı', 'hub-entegrasyon' ), 'api', 'PROVRFN' ),
					self::field( 'refund_password', 'password', __( 'İade şifresi', 'hub-entegrasyon' ), 'api', '', false, true ),
				),
			),
			array(
				'id'          => 'vakifkatilim',
				'type'        => 'payment',
				'name'        => 'Vakıf Katılım POS',
				'brand'       => '#1E4F9E',
				'description' => __( 'Vakıf Katılım ortak ödeme sayfası — kart bankada, iptal ve iade.', 'hub-entegrasyon' ),
				'logo'        => 'vakifkatilim.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Vakıf Katılım)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz Vakıf Katılım güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'merchant_id', 'text', __( 'Üye işyeri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'customer_id', 'text', __( 'Müşteri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'api_username', 'text', __( 'API kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'api_password', __( 'API şifresi', 'hub-entegrasyon' ), 'api' ),
				),
			),
			array(
				'id'          => 'posnet',
				'type'        => 'payment',
				'name'        => 'Yapı Kredi Posnet',
				'brand'       => '#004990',
				'description' => __( 'Yapı Kredi 3D Secure ortak ödeme sayfası. Kart bankada alınır, tutar imzası doğrulanır.', 'hub-entegrasyon' ),
				'logo'        => 'yapikredi.png',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Yapı Kredi)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz Yapı Kredi güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'merchant_id', 'text', __( 'Üye işyeri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'terminal_id', 'text', __( 'Terminal numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'posnet_id', 'text', __( 'POSNET numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'enc_key', __( 'Şifreleme anahtarı', 'hub-entegrasyon' ), 'api' ),
				),
			),
			self::nestpay( 'isbank', 'İş Bankası', '#1B3A6B', 'isbank.png', __( 'Kredi kartı ile öde (İş Bankası)', 'hub-entegrasyon' ) ),
			self::nestpay( 'teb', 'TEB', '#6E2585', 'teb.png', __( 'Kredi kartı ile öde (TEB)', 'hub-entegrasyon' ) ),
			self::nestpay( 'turkiyefinans', 'Türkiye Finans', '#0B6B3A', 'turkiyefinans.png', __( 'Kredi kartı ile öde (Türkiye Finans)', 'hub-entegrasyon' ) ),
			self::nestpay( 'ziraatbank', 'Ziraat Bankası', '#E30613', 'ziraatbank.png', __( 'Kredi kartı ile öde (Ziraat Bankası)', 'hub-entegrasyon' ) ),
			array(
				'id'          => 'moka',
				'type'        => 'payment',
				'name'        => 'Moka United',
				'brand'       => '#F26522',
				'description' => __( 'Moka United ortak ödeme sayfası. Kart Moka sayfasında alınır, dönüş imzası doğrulanır.', 'hub-entegrasyon' ),
				'logo'        => 'moka.png',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Moka)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz Moka United güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'dealer_code', 'text', __( 'Bayi kodu', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'username', 'text', __( 'API kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'API şifresi', 'hub-entegrasyon' ), 'api' ),
				),
			),
			array(
				'id'          => 'wise',
				'type'        => 'payment',
				'name'        => 'Wise',
				'brand'       => '#9FE870',
				'description' => __( 'Wise hesap bilgisine referanslı ödeme. Gelen transfer imzası doğrulanınca sipariş tamamlanır.', 'hub-entegrasyon' ),
				'logo'        => 'wise.png',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Wise ile öde', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Ödeme, sipariş koduyla Wise hesap bilgilerine yapılır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::secret( 'api_token', __( 'API token', 'hub-entegrasyon' ), 'api' ),
					self::field( 'profile_id', 'text', __( 'Profil numarası (boşsa işletme profili seçilir)', 'hub-entegrasyon' ), 'api', '' ),
				),
			),
			array(
				'id'          => 'craftgate',
				'type'        => 'payment',
				'name'        => 'Craftgate',
				'brand'       => '#0F766E',
				'description' => __( 'Craftgate ortak ödeme sayfası. Kart Craftgate sayfasında alınır, sonuç Craftgate’ten okunur.', 'hub-entegrasyon' ),
				'logo'        => 'craftgate.png',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', __( 'Kredi kartı ile öde (Craftgate)', 'hub-entegrasyon' ) ),
					self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz Craftgate güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'api_key', 'text', __( 'API anahtarı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'secret_key', __( 'Gizli anahtar', 'hub-entegrasyon' ), 'api' ),
				),
			),
		);
	}

	/**
	 * Shared NestPay card. Each bank keeps its own id and credentials.
	 *
	 * @param string $id    Integration id.
	 * @param string $name  Card name.
	 * @param string $brand Stripe color.
	 * @param string $logo  Logo file.
	 * @param string $title Checkout title.
	 * @return array
	 */
	private static function nestpay( $id, $name, $brand, $logo, $title ) {
		$env = array(
			array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
			array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
		);
		return array(
			'id'          => $id,
			'type'        => 'payment',
			'name'        => $name,
			'brand'       => $brand,
			'description' => __( 'Bankanın ortak ödeme sayfası. Kart bankada alınır, dönüş imzası doğrulanır.', 'hub-entegrasyon' ),
			'logo'        => $logo,
			'status'      => 'ready',
			'fields'      => array(
				self::field( 'title', 'text', __( 'Ödeme başlığı', 'hub-entegrasyon' ), 'checkout', $title ),
				self::field( 'description', 'textarea', __( 'Açıklama', 'hub-entegrasyon' ), 'checkout', __( 'Kart bilgileriniz bankanın güvenli ödeme sayfasında alınır.', 'hub-entegrasyon' ) ),
				self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
				self::field( 'client_id', 'text', __( 'Mağaza numarası', 'hub-entegrasyon' ), 'api', '', true ),
				self::secret( 'store_key', __( 'Mağaza anahtarı', 'hub-entegrasyon' ), 'api' ),
				self::field( 'api_user', 'text', __( 'API kullanıcısı', 'hub-entegrasyon' ), 'api', '', true ),
				self::secret( 'api_password', __( 'API şifresi', 'hub-entegrasyon' ), 'api' ),
			),
		);
	}

	/**
	 * Shipping modules.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected static function shipping() {
		$env = array(
			array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
			array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
		);

		$statuses = self::order_status_options();

		return array(
			array(
				'id'          => 'yurtici',
				'type'        => 'shipping',
				'name'        => 'Yurtiçi Kargo',
				'brand'       => '#E30613',
				'description' => __( 'Giden Kargo V3 SOAP: otomatik gönderi, takip ve etiket.', 'hub-entegrasyon' ),
				'logo'        => 'yurtici.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'wsdl_url', 'url', __( 'WSDL URL (opsiyonel)', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'ws_username', 'text', __( 'WS kullanıcı adı (GÖ)', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'ws_password', __( 'WS şifre (GÖ)', 'hub-entegrasyon' ), 'api' ),
					self::toggle( 'receiver_pay_enabled', __( 'Alıcı ödemeli (AÖ)', 'hub-entegrasyon' ), 'cod', 'no' ),
					self::field( 'receiver_ws_username', 'text', __( 'AÖ WS kullanıcı', 'hub-entegrasyon' ), 'cod', '' ),
					self::secret( 'receiver_ws_password', __( 'AÖ WS şifre', 'hub-entegrasyon' ), 'cod' ),
					self::toggle( 'cod_enabled', __( 'Kapıda tahsilat (COD)', 'hub-entegrasyon' ), 'cod', 'no' ),
					self::field( 'cod_ws_username', 'text', __( 'COD WS kullanıcı', 'hub-entegrasyon' ), 'cod', '' ),
					self::secret( 'cod_ws_password', __( 'COD WS şifre', 'hub-entegrasyon' ), 'cod' ),
					self::toggle( 'auto_create', __( 'Otomatik kargo oluştur', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde kargoyu iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip (30 dk)', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_complete_on_delivered', __( 'Teslimde siparişi tamamla', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'Yurtiçi Kargo', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
					self::select( 'pricing_mode', __( 'Fiyatlandırma', 'hub-entegrasyon' ), 'checkout', self::pricing_modes(), 'flat' ),
					self::field( 'pricing_table', 'textarea', __( 'Fiyat tablosu (JSON)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'free_above', 'text', __( 'Ücretsiz kargo limiti (₺)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'sender_name', 'text', __( 'Gönderici unvan', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_address', 'textarea', __( 'Gönderici adres', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_city', 'text', __( 'Gönderici il', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_town', 'text', __( 'Gönderici ilçe', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_phone', 'text', __( 'Gönderici telefon', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'waybill_no', 'text', __( 'Varsayılan irsaliye no', 'hub-entegrasyon' ), 'sender', '' ),
				),
			),
			array(
				'id'          => 'ptt',
				'type'        => 'shipping',
				'name'        => 'PTT Kargo',
				'brand'       => '#C8102E',
				'description' => __( 'PTT SOAP: kabulEkle2, barkod ve gönderi sorgulama.', 'hub-entegrasyon' ),
				'logo'        => 'ptt.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'customer_id', 'text', __( 'Müşteri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'API şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'barcode_start', 'text', __( 'Barkod başlangıç (12 hane)', 'hub-entegrasyon' ), 'barcode', '' ),
					self::field( 'barcode_current', 'text', __( 'Güncel barkod', 'hub-entegrasyon' ), 'barcode', '' ),
					self::toggle( 'auto_send', __( 'Otomatik gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_complete_on_delivered', __( 'Teslimde siparişi tamamla', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'PTT Kargo', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
					self::select( 'pricing_mode', __( 'Fiyatlandırma', 'hub-entegrasyon' ), 'checkout', self::pricing_modes(), 'flat' ),
					self::field( 'pricing_table', 'textarea', __( 'Fiyat tablosu (JSON)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'free_above', 'text', __( 'Ücretsiz kargo limiti (₺)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'sender_name', 'text', __( 'Gönderici unvan', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_address', 'textarea', __( 'Gönderici adres', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_city', 'text', __( 'Gönderici il', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_district', 'text', __( 'Gönderici ilçe', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_phone', 'text', __( 'Gönderici telefon', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'sender_email', 'text', __( 'Gönderici e-posta', 'hub-entegrasyon' ), 'sender', '' ),
				),
			),
			array(
				'id'          => 'aras',
				'type'        => 'shipping',
				'name'        => 'Aras Kargo',
				'brand'       => '#F15A22',
				'description' => __( 'SetOrder / GetBarcode SOAP sevkiyat entegrasyonu.', 'hub-entegrasyon' ),
				'logo'        => 'aras.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'username', 'text', __( 'WS kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'WS şifre', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'payor_type',
						__( 'Ödeyen', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => '1', 'label' => __( 'Gönderici öder', 'hub-entegrasyon' ) ),
							array( 'value' => '2', 'label' => __( 'Alıcı öder', 'hub-entegrasyon' ) ),
						),
						'1'
					),
					self::toggle( 'auto_create', __( 'Otomatik kargo oluştur', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip (30 dk)', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde kargoyu iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'Aras Kargo', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
					self::select( 'pricing_mode', __( 'Fiyatlandırma', 'hub-entegrasyon' ), 'checkout', self::pricing_modes(), 'flat' ),
					self::field( 'pricing_table', 'textarea', __( 'Fiyat tablosu (JSON)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'free_above', 'text', __( 'Ücretsiz kargo limiti (₺)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'default_waybill', 'text', __( 'Varsayılan irsaliye no', 'hub-entegrasyon' ), 'sender', '' ),
				),
			),
			array(
				'id'          => 'dhl',
				'type'        => 'shipping',
				'name'        => 'DHL eCommerce',
				'brand'       => '#D40511',
				'description' => __( 'Türkiye içi DHL eCommerce (MNG): gönderi, ZPL etiket ve takip.', 'hub-entegrasyon' ),
				'logo'        => 'dhl.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'client_id', 'text', __( 'IBM Client ID', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'client_secret', __( 'IBM Client Secret', 'hub-entegrasyon' ), 'api' ),
					self::field( 'customer_number', 'text', __( 'Müşteri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'Panel şifresi', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'payment_type',
						__( 'Ödeyen', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => '1', 'label' => __( 'Gönderici öder', 'hub-entegrasyon' ) ),
							array( 'value' => '2', 'label' => __( 'Alıcı öder', 'hub-entegrasyon' ) ),
						),
						'1'
					),
					self::toggle( 'auto_create', __( 'Otomatik kargo oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_complete_on_delivered', __( 'Teslimde siparişi tamamla', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde kargoyu iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'DHL eCommerce', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
					self::select( 'pricing_mode', __( 'Fiyatlandırma', 'hub-entegrasyon' ), 'checkout', self::pricing_modes(), 'flat' ),
					self::field( 'pricing_table', 'textarea', __( 'Fiyat tablosu (JSON)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'free_above', 'text', __( 'Ücretsiz kargo limiti (₺)', 'hub-entegrasyon' ), 'checkout', '' ),
				),
			),
			array(
				'id'          => 'kolaygelsin',
				'type'        => 'shipping',
				'name'        => 'Kolay Gelsin',
				'brand'       => '#39B54A',
				'description' => __( 'Kolay Gelsin REST: gönderi, HTML etiket, takip ve iptal.', 'hub-entegrasyon' ),
				'logo'        => 'kolaygelsin.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::secret( 'api_token', __( 'API token', 'hub-entegrasyon' ), 'api' ),
					self::field( 'customer_id', 'text', __( 'Müşteri numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'address_id', 'text', __( 'Gönderici adres numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::select(
						'payment_type',
						__( 'Ödeyen', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => '1', 'label' => __( 'Gönderici öder', 'hub-entegrasyon' ) ),
							array( 'value' => '2', 'label' => __( 'Alıcı öder', 'hub-entegrasyon' ) ),
						),
						'1'
					),
					self::toggle( 'auto_create', __( 'Otomatik kargo oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_complete_on_delivered', __( 'Teslimde siparişi tamamla', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde kargoyu iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'Kolay Gelsin', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
					self::select( 'pricing_mode', __( 'Fiyatlandırma', 'hub-entegrasyon' ), 'checkout', self::pricing_modes(), 'flat' ),
					self::field( 'pricing_table', 'textarea', __( 'Fiyat tablosu (JSON)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'free_above', 'text', __( 'Ücretsiz kargo limiti (₺)', 'hub-entegrasyon' ), 'checkout', '' ),
				),
			),
			array(
				'id'          => 'surat',
				'type'        => 'shipping',
				'name'        => 'Sürat Kargo',
				'brand'       => '#E30613',
				'description' => __( 'Sürat Kargo SOAP: barkodlu gönderi, takip ve iptal.', 'hub-entegrasyon' ),
				'logo'        => 'surat.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'cari_kodu', 'text', __( 'Cari kodu', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'Cari şifre', 'hub-entegrasyon' ), 'api' ),
					self::secret( 'web_password', __( 'Web servis şifresi', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'payment_type',
						__( 'Ödeyen', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => '1', 'label' => __( 'Gönderici öder', 'hub-entegrasyon' ) ),
							array( 'value' => '2', 'label' => __( 'Alıcı öder', 'hub-entegrasyon' ) ),
						),
						'1'
					),
					self::toggle( 'auto_create', __( 'Otomatik kargo oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_complete_on_delivered', __( 'Teslimde siparişi tamamla', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde kargoyu iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'Sürat Kargo', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
					self::select( 'pricing_mode', __( 'Fiyatlandırma', 'hub-entegrasyon' ), 'checkout', self::pricing_modes(), 'flat' ),
					self::field( 'pricing_table', 'textarea', __( 'Fiyat tablosu (JSON)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'free_above', 'text', __( 'Ücretsiz kargo limiti (₺)', 'hub-entegrasyon' ), 'checkout', '' ),
				),
			),
			array(
				'id'          => 'hepsijet',
				'type'        => 'shipping',
				'name'        => 'HepsiJET',
				'brand'       => '#FF6000',
				'description' => __( 'HepsiJET REST: gönderi, PDF etiket, takip ve iptal.', 'hub-entegrasyon' ),
				'logo'        => 'hepsijet.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'username', 'text', __( 'Kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'Şifre', 'hub-entegrasyon' ), 'api' ),
					self::field( 'company_name', 'text', __( 'Firma adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'abbreviation_code', 'text', __( 'Kısaltma kodu', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'company_address_id', 'text', __( 'Gönderici adres numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'xdock_code', 'text', __( 'Aktarma kodu', 'hub-entegrasyon' ), 'api', '', true ),
					self::select(
						'delivery_type',
						__( 'Teslimat tipi', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'RETAIL', 'label' => __( 'Perakende', 'hub-entegrasyon' ) ),
							array( 'value' => 'MARKET_PLACE', 'label' => __( 'Pazaryeri', 'hub-entegrasyon' ) ),
							array( 'value' => 'EXPRESS', 'label' => __( 'Ekspres', 'hub-entegrasyon' ) ),
						),
						'RETAIL'
					),
					self::select(
						'product_code',
						__( 'Ürün kodu', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'HX_STD', 'label' => __( 'Standart', 'hub-entegrasyon' ) ),
							array( 'value' => 'HX_SD', 'label' => __( 'Aynı gün', 'hub-entegrasyon' ) ),
							array( 'value' => 'HX_ND', 'label' => __( 'Ertesi gün', 'hub-entegrasyon' ) ),
							array( 'value' => 'HX_EX', 'label' => __( 'Ekspres', 'hub-entegrasyon' ) ),
						),
						'HX_STD'
					),
					self::toggle( 'auto_create', __( 'Otomatik kargo oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_complete_on_delivered', __( 'Teslimde siparişi tamamla', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde kargoyu iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'HepsiJET', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
					self::select( 'pricing_mode', __( 'Fiyatlandırma', 'hub-entegrasyon' ), 'checkout', self::pricing_modes(), 'flat' ),
					self::field( 'pricing_table', 'textarea', __( 'Fiyat tablosu (JSON)', 'hub-entegrasyon' ), 'checkout', '' ),
					self::field( 'free_above', 'text', __( 'Ücretsiz kargo limiti (₺)', 'hub-entegrasyon' ), 'checkout', '' ),
				),
			),
			array(
				'id'          => 'geliver',
				'type'        => 'shipping',
				'name'        => 'Geliver',
				'brand'       => '#5B4BFF',
				'description' => __( 'Geliver: gönderi, teklif, PDF etiket, takip ve iptal.', 'hub-entegrasyon' ),
				'logo'        => 'geliver.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::secret( 'token', __( 'API token', 'hub-entegrasyon' ), 'api' ),
					self::field( 'sender_address_id', 'text', __( 'Gönderici adres kimliği', 'hub-entegrasyon' ), 'api', '', true ),
					self::select(
						'offer',
						__( 'Teklif', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'cheapest', 'label' => __( 'En ucuz', 'hub-entegrasyon' ) ),
							array( 'value' => 'fastest', 'label' => __( 'En hızlı', 'hub-entegrasyon' ) ),
						),
						'cheapest'
					),
					self::field( 'provider_service_code', 'text', __( 'Taşıyıcı hizmet kodu', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'length', 'text', __( 'En (cm)', 'hub-entegrasyon' ), 'sender', '10' ),
					self::field( 'width', 'text', __( 'Boy (cm)', 'hub-entegrasyon' ), 'sender', '10' ),
					self::field( 'height', 'text', __( 'Yükseklik (cm)', 'hub-entegrasyon' ), 'sender', '10' ),
					self::field( 'weight', 'text', __( 'Varsayılan ağırlık (kg)', 'hub-entegrasyon' ), 'sender', '1' ),
					self::toggle( 'auto_create', __( 'Otomatik kargo oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_complete_on_delivered', __( 'Teslimde siparişi tamamla', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde kargoyu iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'Geliver', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
				),
			),
			array(
				'id'          => 'navlungo',
				'type'        => 'shipping',
				'name'        => 'Navlungo',
				'brand'       => '#0B1F3A',
				'description' => __( 'Navlungo: birden fazla taşıyıcı, gönderi, PDF barkod, takip ve iptal.', 'hub-entegrasyon' ),
				'logo'        => 'navlungo.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'username', 'text', __( 'API kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'API şifre', 'hub-entegrasyon' ), 'api' ),
					self::field( 'sender_address_id', 'text', __( 'Gönderici adres kimliği', 'hub-entegrasyon' ), 'api', '', true ),
					self::select(
						'carrier_id',
						__( 'Taşıyıcı', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => '1', 'label' => __( 'Otomatik', 'hub-entegrasyon' ) ),
							array( 'value' => '18', 'label' => __( 'Yurtiçi Kargo', 'hub-entegrasyon' ) ),
							array( 'value' => '14', 'label' => __( 'PTT Kargo', 'hub-entegrasyon' ) ),
							array( 'value' => '13', 'label' => __( 'Aras Kargo', 'hub-entegrasyon' ) ),
							array( 'value' => '9', 'label' => __( 'Sürat Kargo', 'hub-entegrasyon' ) ),
							array( 'value' => '10', 'label' => __( 'HepsiJET', 'hub-entegrasyon' ) ),
							array( 'value' => '16', 'label' => __( 'HepsiJET XL', 'hub-entegrasyon' ) ),
							array( 'value' => '11', 'label' => __( 'Kolay Gelsin', 'hub-entegrasyon' ) ),
						),
						'1'
					),
					self::select(
						'post_type',
						__( 'Teslimat', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => '2', 'label' => __( 'Standart', 'hub-entegrasyon' ) ),
							array( 'value' => '1', 'label' => __( 'Aynı gün', 'hub-entegrasyon' ) ),
						),
						'2'
					),
					self::field( 'weight', 'text', __( 'Varsayılan desi', 'hub-entegrasyon' ), 'sender', '1' ),
					self::toggle( 'auto_create', __( 'Otomatik kargo oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'auto_tracking', __( 'Otomatik takip', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_complete_on_delivered', __( 'Teslimde siparişi tamamla', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde kargoyu iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'processing' ),
					self::field( 'method_title', 'text', __( 'Kargo yöntemi adı', 'hub-entegrasyon' ), 'checkout', __( 'Navlungo', 'hub-entegrasyon' ) ),
					self::field( 'method_cost', 'text', __( 'Varsayılan ücret', 'hub-entegrasyon' ), 'checkout', '0' ),
				),
			),
		);
	}

	/**
	 * Invoice placeholders.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected static function invoices() {
		$env = array(
			array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
			array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
		);
		$statuses = self::order_status_options();

		return array(
			array(
				'id'          => 'qnb_esolutions',
				'type'        => 'invoice',
				'name'        => 'QNB E-Solution (Dijital Köprü)',
				'brand'       => '#8A1538',
				'description' => __( 'QNB eSolutions Dijital Köprü: e-Fatura, e-Arşiv ve e-İrsaliye connector servisleri.', 'hub-entegrasyon' ),
				'logo'        => 'qnb-dijital-kopru.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'ws_username', 'text', __( 'SOAP kullanıcı (wsse:Username)', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'ws_password', __( 'SOAP şifre (wsse:Password)', 'hub-entegrasyon' ), 'api' ),
					self::field( 'vkn', 'text', __( 'Gönderici VKN / TCKN', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'erp_kodu', 'text', __( 'ERP kodu', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'connector_url', 'url', __( 'Connector URL (opsiyonel)', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'earsiv_url', 'url', __( 'e-Arşiv URL (opsiyonel)', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'gb_etiket', 'text', __( 'Gönderen GB etiketi', 'hub-entegrasyon' ), 'api', '' ),
					self::field( 'pk_etiket', 'text', __( 'Alıcı PK etiketi (varsayılan)', 'hub-entegrasyon' ), 'api', '' ),
					self::select(
						'profile',
						__( 'e-Fatura profili', 'hub-entegrasyon' ),
						'invoice',
						array(
							array( 'value' => 'TEMELFATURA', 'label' => __( 'Temel fatura', 'hub-entegrasyon' ) ),
							array( 'value' => 'TICARIFATURA', 'label' => __( 'Ticari fatura', 'hub-entegrasyon' ) ),
						),
						'TEMELFATURA'
					),
					self::field( 'fatura_seri', 'text', __( 'Fatura seri (3 harf)', 'hub-entegrasyon' ), 'invoice', 'WEB' ),
					self::field( 'sube', 'text', __( 'e-Arşiv şube', 'hub-entegrasyon' ), 'invoice', 'DFLT' ),
					self::field( 'kasa', 'text', __( 'e-Arşiv kasa', 'hub-entegrasyon' ), 'invoice', 'DFLT' ),
					self::select(
						'donen_format',
						__( 'e-Arşiv dönen görsel', 'hub-entegrasyon' ),
						'invoice',
						array(
							array( 'value' => '9', 'label' => __( 'Yok', 'hub-entegrasyon' ) ),
							array( 'value' => '3', 'label' => 'PDF' ),
							array( 'value' => '2', 'label' => 'HTML' ),
							array( 'value' => '0', 'label' => 'UBL' ),
						),
						'9'
					),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura kes', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
					self::toggle( 'cron_sync', __( 'Giden belge durumunu otomatik sorgula', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::field( 'unvan', 'text', __( 'Gönderici unvan', 'hub-entegrasyon' ), 'sender', '', true ),
					self::field( 'vergi_dairesi', 'text', __( 'Vergi dairesi', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'adres', 'textarea', __( 'Adres', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'il', 'text', __( 'İl', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'ilce', 'text', __( 'İlçe', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'email', 'text', __( 'E-posta', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'telefon', 'text', __( 'Telefon', 'hub-entegrasyon' ), 'sender', '' ),
				),
			),
			array(
				'id'          => 'gib_earsiv',
				'type'        => 'invoice',
				'name'        => 'GİB e-Arşiv Portal',
				'brand'       => '#0F766E',
				'description' => __( 'GİB e-Arşiv Portal: taslak açılır, portal telefonuna SMS gider, kod siparişten girilince fatura kesilir.', 'hub-entegrasyon' ),
				'logo'        => 'gib-earsiv.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'username', 'text', __( 'Kullanıcı kodu', 'hub-entegrasyon' ), 'api', '', false ),
					self::field( 'password', 'password', __( 'Parola', 'hub-entegrasyon' ), 'api', '', false, true ),
					self::toggle( 'auto_test_user', __( 'Testte GİB rastgele kullanıcı öner', 'hub-entegrasyon' ), 'api', 'no' ),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik taslak oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'bizimhesap',
				'type'        => 'invoice',
				'name'        => 'BizimHesap',
				'brand'       => '#0F6E56',
				'description' => __( 'Satış faturası BizimHesap’a yazılır. Dönen belge bağlantısı müşteri e-postasına gider. e-Fatura/GİB gönderimi bu API’de yok.', 'hub-entegrasyon' ),
				'logo'        => 'bizimhesap.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'firm_id', 'text', __( 'Firma ID', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'api_key', 'text', __( 'API anahtarı (Key)', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'token', __( 'Token', 'hub-entegrasyon' ), 'api' ),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'email_customer', __( 'Fatura bağlantısını müşteriye e-posta ile gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'parasut',
				'type'        => 'invoice',
				'name'        => 'Paraşüt',
				'brand'       => '#FF5C45',
				'description' => __( 'Satış faturası, tahsilat, e-Fatura veya e-Arşiv ve PDF. PDF müşteriye e-posta eki olarak gider.', 'hub-entegrasyon' ),
				'logo'        => 'parasut.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'client_id', 'text', __( 'İstemci numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'client_secret', __( 'İstemci sırrı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'username', 'text', __( 'Paraşüt e-posta', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'Paraşüt şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'company_id', 'text', __( 'Firma numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'account_id', 'text', __( 'Kasa / banka numarası (boşsa ilk hesap)', 'hub-entegrasyon' ), 'api', '' ),
					self::select(
						'scenario',
						__( 'e-Fatura senaryosu', 'hub-entegrasyon' ),
						'invoice',
						array(
							array( 'value' => 'basic', 'label' => __( 'Temel', 'hub-entegrasyon' ) ),
							array( 'value' => 'commercial', 'label' => __( 'Ticari', 'hub-entegrasyon' ) ),
						),
						'basic'
					),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'formalize', __( 'e-Fatura / e-Arşiv olarak resmileştir', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'record_payment', __( 'Ödenmiş siparişte tahsilat yaz', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'email_customer', __( 'PDF’i müşteriye e-posta ile gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde faturayı iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'birfatura',
				'type'        => 'invoice',
				'name'        => 'BirFatura',
				'brand'       => '#7AC143',
				'description' => __( 'Satış siparişi e-Fatura veya e-Arşiv olarak GİB’e gider. e-Arşiv e-postası BirFatura’dan çıkar.', 'hub-entegrasyon' ),
				'logo'        => 'birfatura.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'api_key', 'text', __( 'API anahtarı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'secret_key', __( 'Gizli anahtar', 'hub-entegrasyon' ), 'api' ),
					self::secret( 'integration_key', __( 'Entegrasyon anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'sender_vkn', 'text', __( 'Gönderici VKN (kontör sorgusu)', 'hub-entegrasyon' ), 'api', '' ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
							array( 'value' => 'test', 'label' => __( 'Test (alıcı VKN 1234567801)', 'hub-entegrasyon' ) ),
						),
						'live'
					),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde belgeyi iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'trendyol_efaturam',
				'type'        => 'invoice',
				'name'        => 'Trendyol E-Faturam',
				'brand'       => '#F27A1A',
				'description' => __( 'Trendyol’un kendi e-Fatura ve e-Arşiv hesabı. Pazaryeri API anahtarından ayrıdır.', 'hub-entegrasyon' ),
				'logo'        => 'trendyol.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'partner_username', 'text', __( 'Partner kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'partner_password', __( 'Partner şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'customer_email', 'text', __( 'Satıcı e-postası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'customer_password', __( 'Satıcı şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'tax_id', 'text', __( 'Satıcı VKN / TCKN', 'hub-entegrasyon' ), 'api', '', true ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
							array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
						),
						'live'
					),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'hb_efaturam',
				'type'        => 'invoice',
				'name'        => 'Hepsiburada e-Faturam',
				'brand'       => '#FF6000',
				'description' => __( 'Hepsiburada’nın kendi e-Fatura hesabı. Listeleme kullanıcı adından ayrıdır.', 'hub-entegrasyon' ),
				'logo'        => 'hepsiburada.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'username', 'text', __( 'e-Faturam kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'e-Faturam şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'vkn', 'text', __( 'Gönderici VKN', 'hub-entegrasyon' ), 'sender', '', true ),
					self::field( 'unvan', 'text', __( 'Ünvan', 'hub-entegrasyon' ), 'sender', '', true ),
					self::field( 'vergi_dairesi', 'text', __( 'Vergi dairesi', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'adres', 'text', __( 'Adres', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'ilce', 'text', __( 'İlçe', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'il', 'text', __( 'İl', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'telefon', 'text', __( 'Telefon', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'email', 'text', __( 'E-posta', 'hub-entegrasyon' ), 'sender', '' ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
							array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
						),
						'live'
					),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'dia',
				'type'        => 'invoice',
				'name'        => 'DİA',
				'brand'       => '#1B4F9C',
				'description' => __( 'Satış faturası DİA’da e-Arşiv veya e-Fatura olarak kesilir. Cari kart açılır, stok kodu eşleşirse stok satırı yazılır.', 'hub-entegrasyon' ),
				'logo'        => 'dia.png',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'server', 'text', __( 'Sunucu kodu', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'username', 'text', __( 'Kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'Şifre', 'hub-entegrasyon' ), 'api' ),
					self::secret( 'api_key', __( 'API anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'firma_kodu', 'number', __( 'Firma kodu', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'donem_kodu', 'number', __( 'Dönem kodu (0 öntanımlı)', 'hub-entegrasyon' ), 'api', '0' ),
					self::field( 'sube_kodu', 'text', __( 'Şube kodu', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'depo_kodu', 'text', __( 'Depo kodu', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'odeme_plani', 'text', __( 'Ödeme planı kodu', 'hub-entegrasyon' ), 'invoice', '' ),
					self::field( 'hizmet_kodu', 'text', __( 'Hizmet kartı kodu (stok yoksa)', 'hub-entegrasyon' ), 'invoice', '' ),
					self::field( 'efatura_alias', 'text', __( 'Varsayılan e-Fatura posta kutusu', 'hub-entegrasyon' ), 'invoice', '' ),
					self::select(
						'efatura_senaryo',
						__( 'e-Fatura senaryosu', 'hub-entegrasyon' ),
						'invoice',
						array(
							array( 'value' => 'temel', 'label' => __( 'Temel', 'hub-entegrasyon' ) ),
							array( 'value' => 'ticari', 'label' => __( 'Ticari', 'hub-entegrasyon' ) ),
						),
						'temel'
					),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde faturayı iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'kolaybi',
				'type'        => 'invoice',
				'name'        => 'KolayBi',
				'brand'       => '#12B981',
				'description' => __( 'Satış faturası KolayBi’de kesilir, GİB’e gider. Fatura numarası ve PDF siparişte görünür.', 'hub-entegrasyon' ),
				'logo'        => 'kolaybi.png',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::secret( 'api_key', __( 'API anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::secret( 'channel', __( 'Channel', 'hub-entegrasyon' ), 'api' ),
					self::field( 'fallback_code', 'text', __( 'Eşleşmeyen satır için KolayBi ürün kodu', 'hub-entegrasyon' ), 'invoice', '' ),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'email_customer', __( 'PDF’yi müşteriye e-posta eki olarak gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde e-Arşiv faturasını iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'uyumsoft',
				'type'        => 'invoice',
				'name'        => 'Uyumsoft',
				'brand'       => '#0B3A82',
				'description' => __( 'Sipariş Uyumsoft’ta e-Fatura veya e-Arşiv olarak kesilir. Alıcı mükellefiyeti sorgulanır, numara ve PDF siparişte görünür.', 'hub-entegrasyon' ),
				'logo'        => 'uyumsoft.png',
				'status'      => 'ready',
				'fields'      => array(
					self::select( 'environment', __( 'Ortam', 'hub-entegrasyon' ), 'api', $env, 'test' ),
					self::field( 'username', 'text', __( 'Kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'Şifre', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'efatura_senaryo',
						__( 'e-Fatura senaryosu', 'hub-entegrasyon' ),
						'invoice',
						array(
							array( 'value' => 'temel', 'label' => __( 'Temel', 'hub-entegrasyon' ) ),
							array( 'value' => 'ticari', 'label' => __( 'Ticari', 'hub-entegrasyon' ) ),
						),
						'temel'
					),
					self::field( 'efatura_alias', 'text', __( 'Alıcı posta kutusu (boşsa sorgulanır)', 'hub-entegrasyon' ), 'invoice', '' ),
					self::field( 'vkn_meta', 'text', __( 'Siparişte alıcı VKN meta anahtarı', 'hub-entegrasyon' ), 'invoice', 'vat_number' ),
					self::toggle( 'email_customer', __( 'e-Arşiv faturasını Uyumsoft üzerinden e-posta ile gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'auto_create', __( 'Siparişte otomatik fatura oluştur', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::toggle( 'cancel_on_cancel', __( 'İptalde e-Arşiv faturasını iptal et', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::select( 'trigger_status', __( 'Tetikleyici durum', 'hub-entegrasyon' ), 'automation', $statuses, 'completed' ),
				),
			),
			array(
				'id'          => 'logo',
				'type'        => 'invoice',
				'name'        => 'Logo',
				'brand'       => '#1E3A8A',
				'description' => __( 'Logo Tiger / İşbaşı fatura aktarımı yakında eklenecek.', 'hub-entegrasyon' ),
				'logo'        => 'logo-muhasebe.svg',
				'status'      => 'coming_soon',
				'fields'      => array(),
			),
		);
	}

	/**
	 * Pricing mode options for shipping carriers.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	protected static function pricing_modes() {
		return array(
			array( 'value' => 'flat', 'label' => __( 'Sabit ücret', 'hub-entegrasyon' ) ),
			array( 'value' => 'city', 'label' => __( 'İl bazlı', 'hub-entegrasyon' ) ),
			array( 'value' => 'desi', 'label' => __( 'Desi/ağırlık bazlı', 'hub-entegrasyon' ) ),
			array( 'value' => 'city_desi', 'label' => __( 'İl + Desi bazlı', 'hub-entegrasyon' ) ),
		);
	}

	/**
	 * WooCommerce order statuses as select options.
	 *
	 * @return array<int,array{value:string,label:string}>
	 */
	protected static function order_status_options() {
		$options = array(
			array( 'value' => 'processing', 'label' => __( 'İşleniyor', 'hub-entegrasyon' ) ),
			array( 'value' => 'completed', 'label' => __( 'Tamamlandı', 'hub-entegrasyon' ) ),
		);
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			$options = array();
			foreach ( wc_get_order_statuses() as $slug => $label ) {
				$options[] = array(
					'value' => str_replace( 'wc-', '', $slug ),
					'label' => $label,
				);
			}
		}
		return $options;
	}

	/**
	 * Field helper.
	 *
	 * @param string $key Key.
	 * @param string $type Type.
	 * @param string $label Label.
	 * @param string $group Group.
	 * @param string $default Default.
	 * @param bool   $required Required.
	 * @param bool   $secret Secret.
	 * @return array<string,mixed>
	 */
	protected static function field( $key, $type, $label, $group, $default = '', $required = false, $secret = false ) {
		return array(
			'key'      => $key,
			'type'     => $type,
			'label'    => $label,
			'group'    => $group,
			'default'  => $default,
			'required' => $required,
			'secret'   => $secret,
		);
	}

	/**
	 * Secret field.
	 *
	 * @param string $key Key.
	 * @param string $label Label.
	 * @param string $group Group.
	 * @return array<string,mixed>
	 */
	protected static function secret( $key, $label, $group ) {
		return self::field( $key, 'password', $label, $group, '', true, true );
	}

	/**
	 * Select field.
	 *
	 * @param string                               $key Key.
	 * @param string                               $label Label.
	 * @param string                               $group Group.
	 * @param array<int,array{value:string,label:string}> $options Options.
	 * @param string                               $default Default.
	 * @return array<string,mixed>
	 */
	protected static function select( $key, $label, $group, $options, $default ) {
		$field            = self::field( $key, 'select', $label, $group, $default );
		$field['options'] = $options;
		return $field;
	}

	/**
	 * Toggle field.
	 *
	 * @param string $key Key.
	 * @param string $label Label.
	 * @param string $group Group.
	 * @param string $default Default.
	 * @return array<string,mixed>
	 */
	protected static function toggle( $key, $label, $group, $default = 'no' ) {
		return self::field( $key, 'toggle', $label, $group, $default );
	}

	/**
	 * Marketplace modules.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected static function marketplaces() {
		return array(
			array(
				'id'          => 'trendyol',
				'type'        => 'marketplace',
				'name'        => 'Trendyol',
				'brand'       => '#F27A1A',
				'description' => __( 'Türkiye pazaryeri. WooCommerce barkodu Trendyol barkodudur. Stok ve fiyat gider, sipariş içeri alınır, fatura bağlantısı pakete yazılır.', 'hub-entegrasyon' ),
				'logo'        => 'trendyol.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'seller_id', 'text', __( 'Satıcı numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'api_key', 'text', __( 'API anahtarı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'api_secret', __( 'API sırrı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'integrator', 'text', __( 'User-Agent entegratör adı', 'hub-entegrasyon' ), 'api', 'SelfIntegration' ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
							array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
						),
						'live'
					),
					self::toggle( 'sync_stock', __( 'Barkod stok ve fiyatını gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_orders', __( 'Türkiye siparişlerini içeri al', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_invoice', __( 'Fatura bağlantısını pakete yaz', 'hub-entegrasyon' ), 'automation', 'yes' ),
				),
			),
			array(
				'id'          => 'hepsiburada',
				'type'        => 'marketplace',
				'name'        => 'Hepsiburada',
				'brand'       => '#FF6000',
				'description' => __( 'Pazaryeri. WooCommerce stok kodu Hepsiburada stok kodudur. Stok ve fiyat gider, sipariş içeri alınır, fatura bağlantısı pakete yazılır.', 'hub-entegrasyon' ),
				'logo'        => 'hepsiburada.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'merchant_id', 'text', __( 'Satıcı numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'username', 'text', __( 'Entegratör kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'Entegratör şifresi', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
							array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
						),
						'live'
					),
					self::field( 'dispatch_time', 'number', __( 'Kargoya veriliş süresi (gün)', 'hub-entegrasyon' ), 'automation', '2' ),
					self::toggle( 'sync_stock', __( 'Stok ve fiyatı gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_orders', __( 'Siparişleri içeri al', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_invoice', __( 'Fatura bağlantısını pakete yaz', 'hub-entegrasyon' ), 'automation', 'yes' ),
				),
			),
			array(
				'id'          => 'ciceksepeti',
				'type'        => 'marketplace',
				'name'        => 'Çiçeksepeti',
				'brand'       => '#6FBF4A',
				'description' => __( 'WooCommerce stok kodu Çiçeksepeti stok kodudur. Stok ve fiyat ayrı gider, sipariş içeri alınır, fatura bağlantısı kaleme yazılır.', 'hub-entegrasyon' ),
				'logo'        => 'ciceksepeti.png',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'seller_id', 'text', __( 'Satıcı numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'api_key', __( 'API anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'integrator', 'text', __( 'User-Agent entegratör adı', 'hub-entegrasyon' ), 'api', '' ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
							array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
						),
						'live'
					),
					self::toggle( 'sync_stock', __( 'Stok ve fiyatı gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_orders', __( 'Siparişleri içeri al', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_invoice', __( 'Fatura bağlantısını siparişe yaz', 'hub-entegrasyon' ), 'automation', 'yes' ),
				),
			),
			array(
				'id'          => 'amazon',
				'type'        => 'marketplace',
				'name'        => 'Amazon',
				'brand'       => '#FF9900',
				'description' => __( 'Amazon Türkiye. WooCommerce stok kodu satıcı SKU’sudur. Stok ve fiyat gider, sipariş içeri alınır, kesilen fatura PDF olarak yüklenir.', 'hub-entegrasyon' ),
				'logo'        => 'amazon.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'seller_id', 'text', __( 'Satıcı kimliği', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'client_id', 'text', __( 'LWA istemci kimliği', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'client_secret', __( 'LWA istemci sırrı', 'hub-entegrasyon' ), 'api' ),
					self::secret( 'refresh_token', __( 'Yenileme anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
							array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
						),
						'live'
					),
					self::toggle( 'sync_stock', __( 'Stok ve fiyatı gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_orders', __( 'Türkiye siparişlerini içeri al', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_invoice', __( 'Fatura PDF’ini Amazon’a yükle', 'hub-entegrasyon' ), 'automation', 'yes' ),
				),
			),
			array(
				'id'          => 'n11',
				'type'        => 'marketplace',
				'name'        => 'n11',
				'brand'       => '#5D3EBC',
				'description' => __( 'WooCommerce stok kodu n11 stok kodudur. Stok ve fiyat gider, satıcı paketi içeri alınır, fatura bağlantısı sipariş numarasına yazılır.', 'hub-entegrasyon' ),
				'logo'        => 'n11.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::secret( 'app_key', __( 'appKey', 'hub-entegrasyon' ), 'api' ),
					self::secret( 'app_secret', __( 'appSecret', 'hub-entegrasyon' ), 'api' ),
					self::field( 'integrator', 'text', __( 'Entegratör adı', 'hub-entegrasyon' ), 'api', 'HubEntegrasyon' ),
					self::toggle( 'sync_stock', __( 'Stok ve fiyatı gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_orders', __( 'Siparişleri içeri al', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_invoice', __( 'Fatura bağlantısını siparişe yaz', 'hub-entegrasyon' ), 'automation', 'yes' ),
				),
			),
			array(
				'id'          => 'idefix',
				'type'        => 'marketplace',
				'name'        => 'idefix',
				'brand'       => '#5B21B6',
				'description' => __( 'WooCommerce stok kodu idefix barkodudur. Stok ve fiyat gider, sevkiyat içeri alınır, fatura bağlantısı sevkiyata yazılır.', 'hub-entegrasyon' ),
				'logo'        => 'idefix.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'vendor_id', 'text', __( 'Satıcı numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'api_key', __( 'API anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::secret( 'api_secret', __( 'API sırrı', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'environment',
						__( 'Ortam', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'live', 'label' => __( 'Canlı', 'hub-entegrasyon' ) ),
							array( 'value' => 'test', 'label' => __( 'Test', 'hub-entegrasyon' ) ),
						),
						'live'
					),
					self::field( 'dispatch_time', 'number', __( 'Kargoya veriliş süresi (gün)', 'hub-entegrasyon' ), 'automation', '2' ),
					self::toggle( 'sync_stock', __( 'Stok ve fiyatı gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_orders', __( 'Siparişleri içeri al', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_invoice', __( 'Fatura bağlantısını sevkiyata yaz', 'hub-entegrasyon' ), 'automation', 'yes' ),
				),
			),
			array(
				'id'          => 'shopier',
				'type'        => 'marketplace',
				'name'        => 'Shopier',
				'brand'       => '#6C3CE1',
				'description' => __( 'Shopier mağazası. Ürün, stok ve fiyat gider. Ödenmiş sipariş içeri alınır, kargo takip numarasıyla gönderi kapanır.', 'hub-entegrasyon' ),
				'logo'        => 'shopier.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::secret( 'token', __( 'Kişisel erişim anahtarı (PAT)', 'hub-entegrasyon' ), 'api' ),
					self::toggle( 'sync_stock', __( 'Stok ve fiyatı gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_orders', __( 'Siparişleri içeri al', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'sync_fulfill', __( 'Takip numarasıyla Shopier gönderisini kapat', 'hub-entegrasyon' ), 'automation', 'yes' ),
				),
			),
		);
	}

	/**
	 * SMS providers.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected static function sms() {
		return array(
			array(
				'id'          => 'netgsm',
				'type'        => 'sms',
				'name'        => 'Netgsm',
				'brand'       => '#0B6E4F',
				'description' => __( 'Sipariş alındı, kargoya verildi ve tamamlandı SMS’i. İstenirse OTP SMS veya WhatsApp kodu.', 'hub-entegrasyon' ),
				'logo'        => 'netgsm.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'username', 'text', __( 'Abone numarası', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'API alt kullanıcı şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'msgheader', 'text', __( 'Gönderici adı', 'hub-entegrasyon' ), 'sender', '', true ),
					self::select(
						'encoding',
						__( 'SMS kodlaması', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'TR', 'label' => __( 'Türkçe (TR)', 'hub-entegrasyon' ) ),
							array( 'value' => 'UTF-8', 'label' => __( 'Türkçe karaktersiz (UTF-8)', 'hub-entegrasyon' ) ),
							array( 'value' => 'UNICODE', 'label' => __( 'Emoji (UNICODE)', 'hub-entegrasyon' ) ),
						),
						'TR'
					),
					self::select(
						'iysfilter',
						__( 'İYS filtresi', 'hub-entegrasyon' ),
						'automation',
						array(
							array( 'value' => '0', 'label' => __( 'Bilgilendirme (0)', 'hub-entegrasyon' ) ),
							array( 'value' => '11', 'label' => __( 'Ticari, bireysel (11)', 'hub-entegrasyon' ) ),
							array( 'value' => '12', 'label' => __( 'Ticari, tacir (12)', 'hub-entegrasyon' ) ),
						),
						'0'
					),
					self::toggle( 'notify_processing', __( 'Sipariş alındığında SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_processing', 'textarea', __( 'Sipariş alındı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} alındı. Tutar: {total}' ),
					self::toggle( 'notify_shipped', __( 'Kargoya verilince SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_shipped', 'textarea', __( 'Kargo metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} kargoya verildi. Takip: {tracking}' ),
					self::toggle( 'notify_completed', __( 'Sipariş tamamlanınca SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_completed', 'textarea', __( 'Tamamlandı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} tamamlandı. Teşekkürler {name}.' ),
					self::select(
						'verify_channel',
						__( 'Hazırlanan siparişte doğrulama kodu', 'hub-entegrasyon' ),
						'automation',
						array(
							array( 'value' => 'off', 'label' => __( 'Kapalı', 'hub-entegrasyon' ) ),
							array( 'value' => 'sms', 'label' => __( 'OTP SMS', 'hub-entegrasyon' ) ),
							array( 'value' => 'whatsapp', 'label' => __( 'WhatsApp', 'hub-entegrasyon' ) ),
							array( 'value' => 'both', 'label' => __( 'OTP SMS ve WhatsApp', 'hub-entegrasyon' ) ),
						),
						'off'
					),
				),
			),
			array(
				'id'          => 'vatansms',
				'type'        => 'sms',
				'name'        => 'VatanSMS',
				'brand'       => '#C2410C',
				'description' => __( 'Sipariş alındı, kargoya verildi ve tamamlandı SMS’i. API ID ve API anahtarı paneldeki Hesabım ekranındadır.', 'hub-entegrasyon' ),
				'logo'        => 'vatansms.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'api_id', 'text', __( 'API ID', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'api_key', __( 'API anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'sender', 'text', __( 'Gönderici adı', 'hub-entegrasyon' ), 'sender', '', true ),
					self::select(
						'message_type',
						__( 'Mesaj tipi', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'turkce', 'label' => __( 'Türkçe', 'hub-entegrasyon' ) ),
							array( 'value' => 'normal', 'label' => __( 'Normal', 'hub-entegrasyon' ) ),
						),
						'turkce'
					),
					self::select(
						'message_content_type',
						__( 'İçerik tipi', 'hub-entegrasyon' ),
						'automation',
						array(
							array( 'value' => 'bilgi', 'label' => __( 'Bilgilendirme', 'hub-entegrasyon' ) ),
							array( 'value' => 'ticari', 'label' => __( 'Ticari', 'hub-entegrasyon' ) ),
						),
						'bilgi'
					),
					self::toggle( 'notify_processing', __( 'Sipariş alındığında SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_processing', 'textarea', __( 'Sipariş alındı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} alındı. Tutar: {total}' ),
					self::toggle( 'notify_shipped', __( 'Kargoya verilince SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_shipped', 'textarea', __( 'Kargo metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} kargoya verildi. Takip: {tracking}' ),
					self::toggle( 'notify_completed', __( 'Sipariş tamamlanınca SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_completed', 'textarea', __( 'Tamamlandı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} tamamlandı. Teşekkürler {name}.' ),
				),
			),
			array(
				'id'          => 'verimor',
				'type'        => 'sms',
				'name'        => 'Verimor',
				'brand'       => '#1D4ED8',
				'description' => __( 'Aynı sipariş SMS’leri. WhatsApp, onaylı utility şablonuyla ve ayrı API anahtarıyla gider.', 'hub-entegrasyon' ),
				'logo'        => 'verimor.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'username', 'text', __( 'Kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'API şifresi', 'hub-entegrasyon' ), 'api' ),
					self::field( 'source_addr', 'text', __( 'Gönderici adı', 'hub-entegrasyon' ), 'sender', '', true ),
					self::select(
						'commercial',
						__( 'SMS içeriği', 'hub-entegrasyon' ),
						'automation',
						array(
							array( 'value' => 'bilgi', 'label' => __( 'Bilgilendirme', 'hub-entegrasyon' ) ),
							array( 'value' => 'ticari', 'label' => __( 'Ticari, bireysel İYS', 'hub-entegrasyon' ) ),
						),
						'bilgi'
					),
					self::toggle( 'notify_processing', __( 'Sipariş alındığında SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_processing', 'textarea', __( 'Sipariş alındı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} alındı. Tutar: {total}' ),
					self::toggle( 'notify_shipped', __( 'Kargoya verilince SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_shipped', 'textarea', __( 'Kargo metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} kargoya verildi. Takip: {tracking}' ),
					self::toggle( 'notify_completed', __( 'Sipariş tamamlanınca SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_completed', 'textarea', __( 'Tamamlandı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} tamamlandı. Teşekkürler {name}.' ),
					self::field( 'wa_key', 'password', __( 'WhatsApp API anahtarı', 'hub-entegrasyon' ), 'api', '', false, true ),
					self::field( 'wa_tpl_processing', 'text', __( 'WhatsApp şablonu: sipariş alındı', 'hub-entegrasyon' ), 'automation', '' ),
					self::field( 'wa_tpl_shipped', 'text', __( 'WhatsApp şablonu: kargo', 'hub-entegrasyon' ), 'automation', '' ),
					self::field( 'wa_tpl_completed', 'text', __( 'WhatsApp şablonu: tamamlandı', 'hub-entegrasyon' ), 'automation', '' ),
				),
			),
			array(
				'id'          => 'bulksms',
				'type'        => 'sms',
				'name'        => 'BulkSMS',
				'brand'       => '#F18B21',
				'description' => __( 'Uluslararası SMS. Sipariş alındı, kargo ve tamamlanma metinleri aynı olaylarda gider.', 'hub-entegrasyon' ),
				'logo'        => 'bulksms.svg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'token_id', 'text', __( 'Token kimliği', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'token_secret', __( 'Token gizli anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'from', 'text', __( 'Gönderici adı veya numara', 'hub-entegrasyon' ), 'sender', '' ),
					self::toggle( 'notify_processing', __( 'Sipariş alındığında SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_processing', 'textarea', __( 'Sipariş alındı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} alındı. Tutar: {total}' ),
					self::toggle( 'notify_shipped', __( 'Kargoya verilince SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_shipped', 'textarea', __( 'Kargo metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} kargoya verildi. Takip: {tracking}' ),
					self::toggle( 'notify_completed', __( 'Sipariş tamamlanınca SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_completed', 'textarea', __( 'Tamamlandı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} tamamlandı. Teşekkürler {name}.' ),
				),
			),
			array(
				'id'          => 'mutlucell',
				'type'        => 'sms',
				'name'        => 'Mutlucell',
				'brand'       => '#16A34A',
				'description' => __( 'Türkiye SMS. Sipariş alındı, kargo ve tamamlanma metinleri aynı olaylarda gider.', 'hub-entegrasyon' ),
				'logo'        => 'mutlucell.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'username', 'text', __( 'Kullanıcı adı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'password', __( 'Parola', 'hub-entegrasyon' ), 'api' ),
					self::field( 'originator', 'text', __( 'Başlık', 'hub-entegrasyon' ), 'sender', '', true ),
					self::toggle( 'notify_processing', __( 'Sipariş alındığında SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_processing', 'textarea', __( 'Sipariş alındı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} alındı. Tutar: {total}' ),
					self::toggle( 'notify_shipped', __( 'Kargoya verilince SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_shipped', 'textarea', __( 'Kargo metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} kargoya verildi. Takip: {tracking}' ),
					self::toggle( 'notify_completed', __( 'Sipariş tamamlanınca SMS gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
					self::field( 'tpl_completed', 'textarea', __( 'Tamamlandı metni', 'hub-entegrasyon' ), 'automation', 'Sipariş #{order} tamamlandı. Teşekkürler {name}.' ),
				),
			),
			array(
				'id'          => 'telegram',
				'type'        => 'sms',
				'name'        => 'Telegram',
				'brand'       => '#229ED9',
				'description' => __( 'Sipariş bildirimi, Telegram’ı bağlı müşteriye, yöneticilere ve yönetici grubuna gider.', 'hub-entegrasyon' ),
				'logo'        => 'telegram.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::secret( 'token', __( 'Bot token', 'hub-entegrasyon' ), 'api' ),
					self::field( 'group_id', 'text', __( 'Yönetici grup sohbet kimliği', 'hub-entegrasyon' ), 'api', '' ),
					self::toggle( 'notify_customer', __( 'Bağlı müşteriye gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'notify_admins', __( 'Bağlı yöneticilere gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'notify_group', __( 'Yönetici grubuna gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'notify_processing', __( 'Sipariş alındığında bildir', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'notify_shipped', __( 'Kargoya verilince bildir', 'hub-entegrasyon' ), 'automation', 'yes' ),
					self::toggle( 'notify_completed', __( 'Sipariş tamamlanınca bildir', 'hub-entegrasyon' ), 'automation', 'no' ),
				),
			),
			array(
				'id'          => 'mailjet',
				'type'        => 'sms',
				'name'        => 'Mailjet',
				'brand'       => '#F15A24',
				'description' => __( 'Site postaları ve pazarlama mailleri Mailjet üzerinden gider.', 'hub-entegrasyon' ),
				'logo'        => 'mailjet.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'api_key', 'text', __( 'API anahtarı (public)', 'hub-entegrasyon' ), 'api', '' ),
					self::secret( 'api_secret', __( 'API gizli anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'from_email', 'text', __( 'Onaylı gönderen e-posta', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'from_name', 'text', __( 'Gönderen adı', 'hub-entegrasyon' ), 'sender', '' ),
					self::toggle( 'route_mail', __( 'Site postalarını Mailjet ile gönder', 'hub-entegrasyon' ), 'automation', 'yes' ),
				),
			),
			array(
				'id'          => 'sendgrid',
				'type'        => 'sms',
				'name'        => 'SendGrid',
				'brand'       => '#1A82E2',
				'description' => __( 'Site postaları ve pazarlama mailleri Twilio SendGrid üzerinden gider.', 'hub-entegrasyon' ),
				'logo'        => 'sendgrid.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::secret( 'api_key', __( 'API anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'region',
						__( 'Bölge', 'hub-entegrasyon' ),
						'api',
						array(
							array(
								'value' => 'global',
								'label' => __( 'Global', 'hub-entegrasyon' ),
							),
							array(
								'value' => 'eu',
								'label' => __( 'Avrupa', 'hub-entegrasyon' ),
							),
						),
						'global'
					),
					self::field( 'from_email', 'text', __( 'Doğrulanmış gönderen e-posta', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'from_name', 'text', __( 'Gönderen adı', 'hub-entegrasyon' ), 'sender', '' ),
					self::toggle( 'route_mail', __( 'Site postalarını SendGrid ile gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
				),
			),
			array(
				'id'          => 'mailgun',
				'type'        => 'sms',
				'name'        => 'Mailgun',
				'brand'       => '#F06A56',
				'description' => __( 'Site postaları ve pazarlama mailleri Mailgun üzerinden gider.', 'hub-entegrasyon' ),
				'logo'        => 'mailgun.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::secret( 'api_key', __( 'API anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'domain', 'text', __( 'Gönderim alanı', 'hub-entegrasyon' ), 'api', '' ),
					self::select(
						'region',
						__( 'Bölge', 'hub-entegrasyon' ),
						'api',
						array(
							array(
								'value' => 'global',
								'label' => __( 'ABD', 'hub-entegrasyon' ),
							),
							array(
								'value' => 'eu',
								'label' => __( 'Avrupa', 'hub-entegrasyon' ),
							),
						),
						'global'
					),
					self::field( 'from_email', 'text', __( 'Gönderen e-posta', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'from_name', 'text', __( 'Gönderen adı', 'hub-entegrasyon' ), 'sender', '' ),
					self::toggle( 'route_mail', __( 'Site postalarını Mailgun ile gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
				),
			),
			array(
				'id'          => 'brevo',
				'type'        => 'sms',
				'name'        => 'Brevo',
				'brand'       => '#0B996E',
				'description' => __( 'Site postaları ve pazarlama mailleri Brevo üzerinden gider.', 'hub-entegrasyon' ),
				'logo'        => 'brevo.svg',
				'status'      => 'ready',
				'fields'      => array(
					self::secret( 'api_key', __( 'API anahtarı', 'hub-entegrasyon' ), 'api' ),
					self::field( 'from_email', 'text', __( 'Kayıtlı gönderen e-posta', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'from_name', 'text', __( 'Gönderen adı', 'hub-entegrasyon' ), 'sender', '' ),
					self::toggle( 'route_mail', __( 'Site postalarını Brevo ile gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
				),
			),
			array(
				'id'          => 'amazonses',
				'type'        => 'sms',
				'name'        => 'Amazon SES',
				'brand'       => '#FF9900',
				'description' => __( 'Site postaları ve pazarlama mailleri Amazon SES üzerinden gider.', 'hub-entegrasyon' ),
				'logo'        => 'amazonses.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'access_key', 'text', __( 'Erişim anahtarı', 'hub-entegrasyon' ), 'api', '', true ),
					self::secret( 'secret_key', __( 'Gizli anahtar', 'hub-entegrasyon' ), 'api' ),
					self::select(
						'region',
						__( 'Bölge', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'eu-central-1', 'label' => __( 'Frankfurt', 'hub-entegrasyon' ) ),
							array( 'value' => 'eu-west-1', 'label' => __( 'İrlanda', 'hub-entegrasyon' ) ),
							array( 'value' => 'eu-west-2', 'label' => __( 'Londra', 'hub-entegrasyon' ) ),
							array( 'value' => 'eu-west-3', 'label' => __( 'Paris', 'hub-entegrasyon' ) ),
							array( 'value' => 'eu-north-1', 'label' => __( 'Stokholm', 'hub-entegrasyon' ) ),
							array( 'value' => 'us-east-1', 'label' => __( 'Kuzey Virginia', 'hub-entegrasyon' ) ),
							array( 'value' => 'us-east-2', 'label' => __( 'Ohio', 'hub-entegrasyon' ) ),
							array( 'value' => 'us-west-2', 'label' => __( 'Oregon', 'hub-entegrasyon' ) ),
							array( 'value' => 'ca-central-1', 'label' => __( 'Kanada', 'hub-entegrasyon' ) ),
							array( 'value' => 'me-south-1', 'label' => __( 'Bahreyn', 'hub-entegrasyon' ) ),
							array( 'value' => 'ap-south-1', 'label' => __( 'Mumbai', 'hub-entegrasyon' ) ),
							array( 'value' => 'ap-southeast-1', 'label' => __( 'Singapur', 'hub-entegrasyon' ) ),
							array( 'value' => 'ap-southeast-2', 'label' => __( 'Sidney', 'hub-entegrasyon' ) ),
							array( 'value' => 'ap-northeast-1', 'label' => __( 'Tokyo', 'hub-entegrasyon' ) ),
						),
						'eu-central-1'
					),
					self::field( 'from_email', 'text', __( 'Doğrulanmış gönderen e-posta', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'from_name', 'text', __( 'Gönderen adı', 'hub-entegrasyon' ), 'sender', '' ),
					self::toggle( 'route_mail', __( 'Site postalarını Amazon SES ile gönder', 'hub-entegrasyon' ), 'automation', 'no' ),
				),
			),
		);
	}

	/**
	 * Shop-specific modules.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	protected static function special() {
		return array(
			array(
				'id'          => 'smtp',
				'type'        => 'special',
				'name'        => 'WebifySMTP',
				'brand'       => '#1D4ED8',
				'description' => __( 'Kart açıkken sipariş, hesap ve form postaları yazdığınız SMTP sunucusundan gider.', 'hub-entegrasyon' ),
				'logo'        => 'smtp.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'host', 'text', __( 'SMTP sunucusu', 'hub-entegrasyon' ), 'api', '', true ),
					self::field( 'port', 'text', __( 'Port', 'hub-entegrasyon' ), 'api', '587' ),
					self::select(
						'encryption',
						__( 'Şifreleme', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'tls', 'label' => __( 'TLS, genelde 587', 'hub-entegrasyon' ) ),
							array( 'value' => 'ssl', 'label' => __( 'SSL, genelde 465', 'hub-entegrasyon' ) ),
							array( 'value' => 'none', 'label' => __( 'Yok', 'hub-entegrasyon' ) ),
						),
						'tls'
					),
					self::toggle( 'auth', __( 'Kimlik doğrulama', 'hub-entegrasyon' ), 'api', 'yes' ),
					self::field( 'username', 'text', __( 'Kullanıcı adı', 'hub-entegrasyon' ), 'api', '' ),
					self::secret( 'password', __( 'Parola', 'hub-entegrasyon' ), 'api' ),
					self::field( 'from_email', 'text', __( 'Gönderen e-posta', 'hub-entegrasyon' ), 'sender', '' ),
					self::field( 'from_name', 'text', __( 'Gönderen adı', 'hub-entegrasyon' ), 'sender', '' ),
					self::toggle( 'force_from', __( 'Gönderen adresini zorla', 'hub-entegrasyon' ), 'sender', 'yes' ),
					array_merge( self::field( 'test_email', 'text', __( 'Test e-posta adresi', 'hub-entegrasyon' ), 'test', '' ), array(
						'desc' => __( 'Adres yazıp «SMTP test gönder»e basın. Önce sunucu girişi denenir, sonra bu adrese kısa bir test maili gider. Kartı açmadan da deneyebilirsiniz; ayarları önce kaydedin.', 'hub-entegrasyon' ),
					) ),
				),
			),
			array(
				'id'          => 'cicekci',
				'type'        => 'special',
				'name'        => 'Çiçekçi Özel Entegrasyon',
				'brand'       => '#BE185D',
				'description' => __( 'Ürün ekranında il, ilçe, teslimat günü ve saat aralığı seçilir.', 'hub-entegrasyon' ),
				'logo'        => 'cicekci.jpg',
				'status'      => 'ready',
				'fields'      => array(
					array_merge( self::field( 'note_max', 'text', __( 'Not karakter sınırı', 'hub-entegrasyon' ), 'automation', '200' ), array(
						'desc' => __( 'Müşterinin teslimat notu alanına yazabileceği maksimum karakter sayısı.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'horizon', 'text', __( 'Tarih aralığı (gün)', 'hub-entegrasyon' ), 'automation', '14' ), array(
						'desc' => __( 'Takvimde bugünden itibaren kaç gün ilerisi gösterilsin. Ör: 14 yazarsanız 2 haftalık takvim açılır.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'cutoff', 'text', __( 'Aynı gün cutoff saati', 'hub-entegrasyon' ), 'automation', '' ), array(
						'desc' => __( 'Bu saatten sonra bugün teslimat seçilemez. Ör: 14:00 yazarsanız saat 14\'ten sonra bugünün tüm slotları kapanır. Boş bırakırsanız slot bitiş saatine göre otomatik kapanır.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'min_lead', 'text', __( 'Minimum sipariş süresi (gün)', 'hub-entegrasyon' ), 'automation', '0' ), array(
						'desc' => __( 'Siparişin en az kaç gün önceden verilmesi gerektiği. Ör: 2 yazarsanız bugün ve yarın seçilemez, en erken 2 gün sonrası açılır.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'slot_capacity', 'text', __( 'Slot başına kapasite', 'hub-entegrasyon' ), 'automation', '0' ), array(
						'desc' => __( 'Her saat aralığına alınabilecek maksimum sipariş sayısı. Dolan slotlar "Dolu" olarak görünür. 0 = sınırsız.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'closed_dates', 'textarea', __( 'Kapalı günler', 'hub-entegrasyon' ), 'automation', '' ), array(
						'desc' => __( 'Teslimat yapılmayacak tarihler. Her satıra bir tarih yazın: 2026-01-01 formatında. Resmi tatiller, özel günler vb. için kullanın.', 'hub-entegrasyon' ),
					) ),
				),
			),
			array(
				'id'          => 'havale',
				'type'        => 'special',
				'name'        => 'Havale/EFT İndirim',
				'brand'       => '#1D4ED8',
				'description' => __( 'WooCommerce Havale/EFT seçilince paneldeki tutar veya yüzde indirim uygulanır.', 'hub-entegrasyon' ),
				'logo'        => 'havale.jpg',
				'status'      => 'ready',
				'fields'      => array(
					self::field( 'discount_value', 'text', __( 'İndirim değeri', 'hub-entegrasyon' ), 'automation', '', true ),
					self::select(
						'discount_type',
						__( 'İndirim tipi', 'hub-entegrasyon' ),
						'automation',
						array(
							array( 'value' => 'fixed', 'label' => __( 'TL', 'hub-entegrasyon' ) ),
							array( 'value' => 'percent', 'label' => __( '%', 'hub-entegrasyon' ) ),
						),
						'fixed'
					),
				),
			),
			array(
				'id'          => 'ozel_indirim',
				'type'        => 'special',
				'name'        => 'Webify Özel İndirim',
				'brand'       => '#7C3AED',
				'description' => __( 'Kategori veya ürün bazlı yüzde/sabit indirim kuralları. Birden fazla kural eklenebilir, en yüksek tasarruf otomatik uygulanır.', 'hub-entegrasyon' ),
				'logo'        => 'ozel-indirim.jpg',
				'status'      => 'ready',
				'fields'      => array(
					array(
						'key'     => 'rules_link',
						'type'    => 'link',
						'label'   => __( 'Kural yönetimi', 'hub-entegrasyon' ),
						'group'   => 'automation',
						'default' => '',
						'href'    => admin_url( 'admin.php?page=hub-discount-rules' ),
					),
					self::toggle( 'apply_on_sale', __( 'İndirimli ürünlerde uygula', 'hub-entegrasyon' ), 'automation', 'no' ),
				),
			),
			array(
				'id'          => 'ek_urun',
				'type'        => 'special',
				'name'        => 'Webify Ek Ürün Satışı',
				'brand'       => '#0891B2',
				'description' => __( 'Ürün sayfasında ek ürün kartları gösterir. Müşteri seçtiklerini sepete birlikte ekler. Çikolata, balon, mesaj kartı gibi ek satış ürünleri tanımlayın.', 'hub-entegrasyon' ),
				'logo'        => 'ek-urun.jpg',
				'status'      => 'ready',
				'fields'      => array(
					array(
						'key'     => 'products_link',
						'type'    => 'link',
						'label'   => __( 'Ek ürünleri tanımla', 'hub-entegrasyon' ),
						'group'   => 'automation',
						'default' => '',
						'href'    => admin_url( 'edit.php?post_type=product' ),
					),
				),
			),
			array(
				'id'          => 'fiyat_ayar',
				'type'        => 'special',
				'name'        => 'Webify Fiyat Ayarlama',
				'brand'       => '#DC2626',
				'description' => __( 'Kategori bazlı toplu fiyat artırma veya düşürme. Yüzde veya sabit tutar ile zam/indirim uygulayın. Geri alma destekli.', 'hub-entegrasyon' ),
				'logo'        => 'fiyat-ayar.jpg',
				'status'      => 'ready',
				'fields'      => array(
					array(
						'key'     => 'adjust_link',
						'type'    => 'link',
						'label'   => __( 'Fiyat ayarlama paneli', 'hub-entegrasyon' ),
						'group'   => 'automation',
						'default' => '',
						'href'    => admin_url( 'admin.php?page=hub-price-adjust' ),
					),
				),
			),
			array(
				'id'          => 'analytics',
				'type'        => 'special',
				'name'        => 'Webify Analitik & Doğrulama',
				'brand'       => '#EA580C',
				'description' => __( 'Google Analytics, Tag Manager, Search Console, Clarity, Yandex, Meta Pixel ve özel kodları tek panelden yönetin.', 'hub-entegrasyon' ),
				'logo'        => 'analytics.jpg',
				'status'      => 'ready',
				'fields'      => array(
					array_merge( self::field( 'ga_id', 'text', __( 'Google Analytics 4 (GA4)', 'hub-entegrasyon' ), 'api', '' ), array(
						'desc' => __( 'Ölçüm kimliği. Ör: G-XXXXXXXXXX. GA4 mülk ayarlarından alınır.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'gtm_id', 'text', __( 'Google Tag Manager', 'hub-entegrasyon' ), 'api', '' ), array(
						'desc' => __( 'Kapsayıcı kimliği. Ör: GTM-XXXXXXX. Head + body noscript otomatik eklenir.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'gsc_code', 'text', __( 'Google Search Console', 'hub-entegrasyon' ), 'api', '' ), array(
						'desc' => __( 'Doğrulama kodu veya meta etiketinin tamamı. Ör: abc123 veya <meta name="google-site-verification" content="abc123" />', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'clarity_id', 'text', __( 'Microsoft Clarity', 'hub-entegrasyon' ), 'api', '' ), array(
						'desc' => __( 'Proje kimliği. Clarity panelinden Settings > Setup > Install manually altında bulunur.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'yandex_code', 'text', __( 'Yandex Webmaster', 'hub-entegrasyon' ), 'api', '' ), array(
						'desc' => __( 'Doğrulama kodu veya meta etiketinin tamamı. Yandex Webmaster > Site ekle > Meta tag yöntemi.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'fbpixel_id', 'text', __( 'Meta Pixel (Facebook)', 'hub-entegrasyon' ), 'api', '' ), array(
						'desc' => __( 'Pixel kimliği. Ör: 123456789012345. Meta Events Manager > Data Sources bölümünden alınır.', 'hub-entegrasyon' ),
					) ),
					self::toggle( 'hide_admin', __( 'Admin kullanıcılarda gizle', 'hub-entegrasyon' ), 'automation', 'no' ),
					array_merge( self::field( 'custom_head', 'textarea', __( 'Özel <head> kodu', 'hub-entegrasyon' ), 'automation', '' ), array(
						'desc' => __( 'Buraya yapıştırdığınız HTML/JS kodu her sayfanın <head> bölümüne eklenir. Üçüncü parti araçlar için kullanın.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'custom_footer', 'textarea', __( 'Özel footer kodu', 'hub-entegrasyon' ), 'automation', '' ), array(
						'desc' => __( '</body> kapanmadan hemen önce eklenir. Chat widget, analitik gibi kodlar için.', 'hub-entegrasyon' ),
					) ),
				),
			),
			array(
				'id'          => 'otp',
				'type'        => 'special',
				'name'        => 'Webify OTP Giriş',
				'brand'       => '#0F766E',
				'description' => __( 'Girişte şifreden sonra SMS ve/veya e-posta ile 6 haneli doğrulama kodu ister. SMS aktif sağlayıcıdan, e-posta SMTP / mail kanalından gider.', 'hub-entegrasyon' ),
				'logo'        => 'otp.jpg',
				'status'      => 'ready',
				'fields'      => array(
					array_merge( self::toggle( 'via_sms', __( 'SMS ile gönder', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Açıksa aktif SMS kartı üzerinden kod gider. Netgsm açıksa OTP SMS API kullanılır; değilse VatanSMS / Verimor / BulkSMS / Mutlucell.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'via_email', __( 'E-posta ile gönder', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Açıksa kullanıcının e-postasına kod gider. WebifySMTP veya Mailjet / SendGrid / Mailgun / Brevo / SES açıksa o kanal kullanılır.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'ttl', 'text', __( 'Kod geçerlilik süresi (dakika)', 'hub-entegrasyon' ), 'automation', '5' ), array(
						'desc' => __( '1–30 dakika arası. Süre dolunca kullanıcı adı ve şifre ile yeniden giriş gerekir.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'skip_admin', __( 'Yöneticilerde OTP atla', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Açıksa manage_options yetkili kullanıcılar OTP olmadan girer. Panel kilidi riskine karşı varsayılan açıktır.', 'hub-entegrasyon' ),
					) ),
				),
			),
			array(
				'id'          => 'passkey',
				'type'        => 'special',
				'name'        => 'Webify Passkey',
				'brand'       => '#4F46E5',
				'description' => __( 'Parmak izi, yüz tanıma, cihaz PIN’i veya güvenlik anahtarı ile giriş / ek doğrulama (WebAuthn).', 'hub-entegrasyon' ),
				'logo'        => 'passkey.svg',
				'status'      => 'ready',
				'fields'      => array(
					array_merge( self::toggle( 'allow_passwordless', __( 'Passkey ile şifresiz giriş', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Giriş ekranında «Passkey ile giriş» butonu çıkar. Discoverable passkey veya kullanıcı adı + passkey.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'require_after_password', __( 'Şifreden sonra Passkey iste', 'hub-entegrasyon' ), 'automation', 'no' ), array(
						'desc' => __( 'Açıksa ve kullanıcıda kayıtlı passkey varsa şifre sonrası ek doğrulama zorunlu olur (OTP’den önce).', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'require_uv', __( 'Biyometri / PIN zorunlu (UV)', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'User Verification: parmak izi, yüz veya cihaz PIN’i ister. Kapalıysa yalnızca dokunuş yeterli olabilir.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'skip_admin', __( 'Yöneticilerde Passkey 2FA atla', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Şifreden sonra Passkey açıksa bile yöneticiler atlanır (panel kilidi riski).', 'hub-entegrasyon' ),
					) ),
				),
			),
			array(
				'id'          => 'captcha',
				'type'        => 'special',
				'name'        => 'Webify Captcha',
				'brand'       => '#0EA5E9',
				'description' => __( 'Cloudflare Turnstile, Google reCAPTCHA veya hCaptcha. Giriş, kayıt, şifre sıfırlama, yorum ve WooCommerce formlarında aç/kapa.', 'hub-entegrasyon' ),
				'logo'        => 'captcha.svg',
				'status'      => 'ready',
				'fields'      => array(
					self::select(
						'provider',
						__( 'Sağlayıcı', 'hub-entegrasyon' ),
						'api',
						array(
							array( 'value' => 'turnstile', 'label' => 'Cloudflare Turnstile' ),
							array( 'value' => 'recaptcha_v2', 'label' => 'Google reCAPTCHA v2' ),
							array( 'value' => 'recaptcha_v3', 'label' => 'Google reCAPTCHA v3' ),
							array( 'value' => 'hcaptcha', 'label' => 'hCaptcha' ),
						),
						'turnstile'
					),
					array_merge( self::field( 'site_key', 'text', __( 'Site key (genel)', 'hub-entegrasyon' ), 'api', '', true ), array(
						'desc' => __( 'Sağlayıcı panelindeki site / public key.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::secret( 'secret_key', __( 'Secret key', 'hub-entegrasyon' ), 'api' ), array(
						'desc' => __( 'Sunucu doğrulama anahtarı. Asla paylaşmayın.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'v3_score', 'text', __( 'reCAPTCHA v3 min. skor', 'hub-entegrasyon' ), 'api', '0.5' ), array(
						'desc' => __( 'Yalnızca v3 için. 0.0–1.0 (önerilen 0.5). Düşük skor reddedilir.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'loc_login', __( 'WP giriş', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'wp-login.php giriş formu.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'loc_register', __( 'WP kayıt', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'WordPress kullanıcı kaydı açıksa.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'loc_lostpassword', __( 'Şifremi unuttum', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Şifre sıfırlama e-postası isteme formu.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'loc_resetpass', __( 'Şifre sıfırlama (yeni şifre)', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'E-postadaki linkten açılan yeni şifre belirleme formu.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'loc_comment', __( 'Yorum formu', 'hub-entegrasyon' ), 'automation', 'no' ), array(
						'desc' => __( 'Yazı / sayfa yorumları.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'loc_wc_login', __( 'WooCommerce giriş', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Hesabım giriş formu.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'loc_wc_register', __( 'WooCommerce kayıt', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Hesabım kayıt formu.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'loc_wc_checkout', __( 'WooCommerce ödeme', 'hub-entegrasyon' ), 'automation', 'no' ), array(
						'desc' => __( 'Ödeme (siparişi onayla) ekranı.', 'hub-entegrasyon' ),
					) ),
				),
			),
			array(
				'id'          => 'ssl',
				'type'        => 'special',
				'name'        => 'Webify SSL Yönlendirme',
				'brand'       => '#059669',
				'description' => __( 'Really Simple SSL benzeri: tüm HTTP isteklerini HTTPS’e yönlendirir, mixed content düzeltir, isteğe bağlı HSTS ekler.', 'hub-entegrasyon' ),
				'logo'        => 'ssl.svg',
				'status'      => 'ready',
				'fields'      => array(
					array_merge( self::toggle( 'force_redirect', __( 'HTTP → HTTPS yönlendir', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Ziyaretçi http ile gelirse otomatik https’e alınır (301/302).', 'hub-entegrasyon' ),
					) ),
					self::select(
						'redirect_code',
						__( 'Yönlendirme kodu', 'hub-entegrasyon' ),
						'automation',
						array(
							array( 'value' => '301', 'label' => '301 (kalıcı — SEO önerilen)' ),
							array( 'value' => '302', 'label' => '302 (geçici)' ),
						),
						'301'
					),
					array_merge( self::toggle( 'fix_mixed', __( 'Mixed content düzelt', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Sayfa içindeki http://site linklerini https:// yapar (görseller, CSS, script, içerik).', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'force_wp_urls', __( 'WordPress URL’lerini HTTPS yap', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'home_url, site_url, medya ve eklenti URL filtreleri https döner.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'include_admin', __( 'wp-admin’ı da yönlendir', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Yönetim paneli HTTP ise HTTPS’e alınır.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'include_login', __( 'Giriş sayfasını da yönlendir', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'wp-login.php HTTP ise HTTPS’e alınır.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'hsts', __( 'HSTS başlığı gönder', 'hub-entegrasyon' ), 'automation', 'no' ), array(
						'desc' => __( 'Strict-Transport-Security. Yalnızca HTTPS çalışıyorken açın.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'hsts_max_age', 'text', __( 'HSTS max-age (sn)', 'hub-entegrasyon' ), 'automation', '31536000' ), array(
						'desc' => __( 'Varsayılan 31536000 (1 yıl).', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'hsts_subdomains', __( 'HSTS: alt alanları dahil', 'hub-entegrasyon' ), 'automation', 'no' ), array(
						'desc' => __( 'includeSubDomains.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'hsts_preload', __( 'HSTS: preload', 'hub-entegrasyon' ), 'automation', 'no' ), array(
						'desc' => __( 'Yalnızca tüm alt alanlar HTTPS ise ve preload listesine girecekseniz.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::field( 'exclude_paths', 'textarea', __( 'Hariç tutulan yollar', 'hub-entegrasyon' ), 'automation', '' ), array(
						'desc' => __( 'Satır başına bir yol (örn. /health, /api/webhook). Bu path’ler yönlendirilmez.', 'hub-entegrasyon' ),
					) ),
				),
			),
			array(
				'id'          => 'forms',
				'type'        => 'special',
				'name'        => 'Webify Formlar',
				'brand'       => '#6366F1',
				'description' => __( 'WPForms benzeri form oluşturucu. İstediğiniz kadar form ekleyin; shortcode ile istediğiniz sayfada gösterin. E-posta bildirimi + gönderim kaydı.', 'hub-entegrasyon' ),
				'logo'        => 'forms.svg',
				'status'      => 'ready',
				'fields'      => array(
					array(
						'key'     => 'builder_link',
						'type'    => 'link',
						'label'   => __( 'Form yöneticisi', 'hub-entegrasyon' ),
						'group'   => 'automation',
						'default' => '',
						'href'    => admin_url( 'admin.php?page=hub-forms' ),
					),
					array_merge( self::field( 'default_email', 'text', __( 'Varsayılan bildirim e-postası', 'hub-entegrasyon' ), 'automation', '' ), array(
						'desc' => __( 'Formda e-posta boş bırakılırsa buraya / admin e-postasına gider.', 'hub-entegrasyon' ),
					) ),
					array_merge( self::toggle( 'store_entries_default', __( 'Yeni formlarda gönderim kaydı', 'hub-entegrasyon' ), 'automation', 'yes' ), array(
						'desc' => __( 'Yalnızca bilgilendirme; her form kendi ayarını kullanır.', 'hub-entegrasyon' ),
					) ),
				),
			),
		);
	}

	/**
	 * Group labels.
	 *
	 * @return array<string,string>
	 */
	public static function group_labels() {
		return array(
			'checkout'   => __( 'Ödeme / checkout', 'hub-entegrasyon' ),
			'api'        => __( 'API bağlantısı', 'hub-entegrasyon' ),
			'cod'        => __( 'Ödeme tipi hesapları', 'hub-entegrasyon' ),
			'automation' => __( 'Otomasyon', 'hub-entegrasyon' ),
			'sender'     => __( 'Gönderici', 'hub-entegrasyon' ),
			'test'       => __( 'SMTP test', 'hub-entegrasyon' ),
			'barcode'    => __( 'Barkod', 'hub-entegrasyon' ),
			'invoice'    => __( 'Fatura', 'hub-entegrasyon' ),
		);
	}
}
