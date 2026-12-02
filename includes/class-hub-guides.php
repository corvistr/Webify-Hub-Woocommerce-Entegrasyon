<?php
/**
 * Per-integration usage guides shown in the admin panel.
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Guides
 */
class Hub_Guides {

	/**
	 * Guide for one integration.
	 *
	 * @param string $id Integration id.
	 * @return array{can:array<int,string>,steps:array<int,string>}
	 */
	public static function for( $id ) {
		$all = self::all();
		if ( isset( $all[ $id ] ) ) {
			$guide = $all[ $id ];
			if ( 'telegram' === $id && is_user_logged_in() ) {
				require_once HUB_PATH . 'includes/api/class-hub-api-telegram.php';
				$guide['steps'][] = sprintf(
					/* translators: %s: personal bot command */
					__( 'Sizin bağlama komutunuz: %s', 'hub-entegrasyon' ),
					Hub_API_Telegram::command( get_current_user_id() )
				);
				if ( current_user_can( 'manage_woocommerce' ) ) {
					$guide['steps'][] = sprintf(
						/* translators: %s: group command */
						__( 'Yönetici grubu komutu: %s — kimseyle paylaşmayın.', 'hub-entegrasyon' ),
						Hub_API_Telegram::group_command( get_current_user_id() )
					);
				}
			}
			return $guide;
		}
		return array(
			'can'   => array(),
			'steps' => array(),
		);
	}

	/**
	 * @return array<string,array{can:array<int,string>,steps:array<int,string>}>
	 */
	protected static function all() {
		$open = array(
			__( 'Kartı açın ve satıcı panelinden aldığınız bilgileri girin.', 'hub-entegrasyon' ),
			__( 'Bağlantıyı dene ile bilgilerin kabul edildiğini kontrol edin.', 'hub-entegrasyon' ),
			__( 'Kartı etkinleştirin. Ödeme yöntemi ödeme sayfasında görünür.', 'hub-entegrasyon' ),
		);

		return array(
			'qnb'          => array(
				'can'   => array(
					__( 'Müşteri kartını QNB sayfasında girer.', 'hub-entegrasyon' ),
					__( 'Başarılı ödemede sipariş tamamlanır.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'Mağaza numarası ve şifreyi QNB sanal POS panelinden alın.', 'hub-entegrasyon' ) )
				),
			),
			'vakifbank'    => array(
				'can'   => array(
					__( '3D doğrulamalı satış alınır.', 'hub-entegrasyon' ),
					__( 'Ödeme VakıfBank sayfasında tamamlanır.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'Üye işyeri ve terminal bilgilerini banka panelinden girin.', 'hub-entegrasyon' ) )
				),
			),
			'kuveytturk'   => array(
				'can'   => array(
					__( '3D veya 3D’siz satış alınır.', 'hub-entegrasyon' ),
					__( 'Bankanın kendi kartında taksit uygulanır.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'Müşteri numarası, mağaza ve API şifresini KTPay’den girin.', 'hub-entegrasyon' ) )
				),
			),
			'ziraatpay'    => array(
				'can'   => array(
					__( 'Ortak ödeme sayfasında kart alınır.', 'hub-entegrasyon' ),
					__( 'İade sipariş üzerinden yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'Mağaza kodu ve kullanıcı bilgilerini ZiraatPay’den girin.', 'hub-entegrasyon' ) )
				),
			),
			'akbank'       => array(
				'can'   => array(
					__( 'Kart Akbank sayfasında alınır.', 'hub-entegrasyon' ),
					__( 'İade ve işlem sorgulama yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'Üye işyeri, güvenli işyeri, güvenli terminal ve güvenlik anahtarını portalda gördüğünüz gibi girin.', 'hub-entegrasyon' ) )
				),
			),
			'iyzico'       => array(
				'can'   => array(
					__( 'Ödeme iyzico sayfasında tamamlanır.', 'hub-entegrasyon' ),
					__( 'İptal ve iade siparişten yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'API anahtarı ve gizli anahtarı iyzico panelinden girin.', 'hub-entegrasyon' ) )
				),
			),
			'paytr'        => array(
				'can'   => array(
					__( 'iFrame, 3D direkt veya NonSecure tahsilat alınır.', 'hub-entegrasyon' ),
					__( 'Ödeme bildirimi siparişi tamamlar.', 'hub-entegrasyon' ),
					__( 'İade yapılabilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Mağaza no, anahtar ve gizli anahtarı girin.', 'hub-entegrasyon' ),
					__( 'Ödeme biçimini seçin: iFrame, direkt 3D veya NonSecure.', 'hub-entegrasyon' ),
					__( 'PayTR panelinde bildirim adresini WooCommerce API hub_paytr olarak tanımlayın.', 'hub-entegrasyon' ),
					__( 'Kartı etkinleştirin ve bir deneme ödemesi alın.', 'hub-entegrasyon' ),
				),
			),
			'shopier_pos'  => array(
				'can'   => array(
					__( 'Kart Shopier ödeme sayfasında alınır.', 'hub-entegrasyon' ),
					__( 'İmza doğrulanınca sipariş ödenmiş olur.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Shopier panelinde Ödeme modülü API anahtarı ve gizli anahtarı girin. Bu, mağaza API kişisel erişim anahtarı değildir.', 'hub-entegrasyon' ),
					__( 'Site sırasını Shopier’de tanımlı siteyle aynı seçin.', 'hub-entegrasyon' ),
					__( 'Yöntemi ödeme sayfasında açın. Dönüş adresi WooCommerce API hub_shopier_pos olur.', 'hub-entegrasyon' ),
				),
			),
			'tosla'        => array(
				'can'   => array(
					__( 'Kart Tosla sayfasında alınır.', 'hub-entegrasyon' ),
					__( 'İptal ve iade yapılabilir.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'İstemci ve API bilgilerini Tosla panelinden girin.', 'hub-entegrasyon' ) )
				),
			),
			'garanti'      => array(
				'can'   => array(
					__( 'Kart Garanti ortak ödeme sayfasında alınır.', 'hub-entegrasyon' ),
					__( 'İptal ve iade yapılabilir.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'Terminal, mağaza ve provizyon şifresini banka panelinden girin.', 'hub-entegrasyon' ) )
				),
			),
			'vakifkatilim' => array(
				'can'   => array(
					__( 'Kart Vakıf Katılım sayfasında alınır.', 'hub-entegrasyon' ),
					__( 'İptal ve iade yapılabilir.', 'hub-entegrasyon' ),
				),
				'steps' => array_merge(
					$open,
					array( __( 'Üye işyeri, müşteri numarası ve API şifresini bankadan girin.', 'hub-entegrasyon' ) )
				),
			),
			'posnet'       => array(
				'can'   => array(
					__( 'Kart Yapı Kredi ortak ödeme sayfasında alınır ve 3D Secure doğrulanır.', 'hub-entegrasyon' ),
					__( 'Tutar imzası banka yanıtıyla karşılaştırılır. Doğrulama başarısızsa tahsilat yapılmaz.', 'hub-entegrasyon' ),
					__( 'Aynı gün tam iptal edilir. Sonraki günlerde iade yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Test ve canlı sunucu IP adreslerini bankaya bildirin. IP tanımlı değilse bağlantı reddedilir.', 'hub-entegrasyon' ),
					__( 'Üye işyeri numarası, terminal numarası ve POSNET numarasını İşyeri Yönetici Ekranından girin.', 'hub-entegrasyon' ),
					__( 'Şifreleme anahtarını aynı ekrandan Anahtar Yarat ile alın. Test anahtarı banka dokümanındaki sabit test anahtarıdır. Canlı anahtar Türkçe karakter ve boşluk içermemelidir.', 'hub-entegrasyon' ),
					__( 'Bağlantıyı dene ile test ortamının yanıt verdiğini kontrol edin, sonra kartı etkinleştirin.', 'hub-entegrasyon' ),
					__( 'Sipariş numarası 20 karakterdir. Daha kısa numara veya aynı numarayı başka gün kullanmak için Posnet destekten sipariş numarası parametresini açtırın.', 'hub-entegrasyon' ),
					__( 'Canlıya geçmeden önce posnet.support@yapikredi.com.tr adresine üye işyeri, terminal, POSNET numarası, sunucu IP, sipariş numarası ve işlem tarihini yazın.', 'hub-entegrasyon' ),
					__( 'Canlıda ortamı Canlı yapın. Kart müşteri ekranında alınmaz; 3D doğrulama başarılı değilse tahsilat yapılmaz.', 'hub-entegrasyon' ),
				),
			),
			'isbank'       => self::nestpay_guide( 'İş Bankası', 'sanalpos.isbank.com.tr' ),
			'teb'          => self::nestpay_guide( 'TEB', 'sanalpos.teb.com.tr' ),
			'turkiyefinans' => self::nestpay_guide( 'Türkiye Finans', 'sanalpos.turkiyefinans.com.tr' ),
			'ziraatbank'   => self::nestpay_guide( 'Ziraat Bankası', 'sanalpos2.ziraatbank.com.tr' ),
			'moka'         => array(
				'can'   => array(
					__( 'Kart Moka United ortak ödeme sayfasında alınır.', 'hub-entegrasyon' ),
					__( 'Dönüş imzası saklanan kodla karşılaştırılır. İmza uyuşmazsa sipariş tamamlanmaz.', 'hub-entegrasyon' ),
					__( 'Aynı gün saat 22:00’ye kadar tam iptal edilir. Sonrasında iade talebi açılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Test ve canlı sunucu IP adreslerini Moka United’a bildirin. IP izinli değilse ödeme sayfası açılmaz.', 'hub-entegrasyon' ),
					__( 'Bayi kodu, API kullanıcı adı ve API şifresini girin.', 'hub-entegrasyon' ),
					__( 'Önce test ortamında bağlantıyı deneyin, sonra kartı etkinleştirin. Test adresi service.refmokaunited.com, canlı adres service.mokaunited.com.', 'hub-entegrasyon' ),
					__( 'Kart müşteri ekranında alınmaz. Bağlantı TLS 1.2 ile gider.', 'hub-entegrasyon' ),
				),
			),
			'wise'         => array(
				'can'   => array(
					__( 'Müşteriye Wise hesap bilgisi ve sipariş kodu gösterilir.', 'hub-entegrasyon' ),
					__( 'Gelen transfer bildiriminin imzası doğrulanır. Kod ve tutar uyuşursa sipariş tamamlanır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Wise Business sitesinden, iki adımlı doğrulama açıkken API token oluşturun.', 'hub-entegrasyon' ),
					__( 'Önce test ortamında bağlantıyı deneyin. Test adresi api.wise-sandbox.com, canlı adres api.wise.com.', 'hub-entegrasyon' ),
					__( 'Bildirim adresi sitenin herkese açık https adresi olmalıdır. Bağlantı denemesi gelen ödeme bildirimini bu adrese bağlar.', 'hub-entegrasyon' ),
					__( 'Müşteri açıklamaya yalnızca sipariş kodunu yazar. Para birimi için Wise’ta aktif hesap bilgisi olmalıdır.', 'hub-entegrasyon' ),
					__( 'Gelen transfer servisi her hesapta açık olmayabilir. Wise bu izni vermeden ödeme siparişi otomatik tamamlamaz.', 'hub-entegrasyon' ),
				),
			),
			'craftgate'    => array(
				'can'   => array(
					__( 'Kart Craftgate ödeme sayfasında alınır.', 'hub-entegrasyon' ),
					__( 'Dönüşte ödeme Craftgate’ten tekrar okunur. Tutar veya sipariş numarası uyuşmazsa sipariş tamamlanmaz.', 'hub-entegrasyon' ),
					__( 'Tam iade ödemenin kendisinden, kısmi iade işlem satırından yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Craftgate panelinden API anahtarı ve gizli anahtarı girin.', 'hub-entegrasyon' ),
					__( 'Önce test ortamında bağlantıyı deneyin. Test adresi sandbox-api.craftgate.io, canlı adres api.craftgate.io.', 'hub-entegrasyon' ),
					__( 'Kartı etkinleştirin. Kart müşteri ekranında alınmaz.', 'hub-entegrasyon' ),
				),
			),
			'yurtici'      => array(
				'can'   => array(
					__( 'Siparişten gönderi açılır.', 'hub-entegrasyon' ),
					__( 'Takip numarası siparişe yazılır.', 'hub-entegrasyon' ),
					__( 'Etiket alınır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Yurtiçi kullanıcı adı ve şifresini girin, kartı açın.', 'hub-entegrasyon' ),
					__( 'Ödeme sayfasında Yurtiçi yöntemini açık bırakın.', 'hub-entegrasyon' ),
					__( 'Sipariş kutusundan Kargo oluştur deyin veya otomatik oluşturmayı açın.', 'hub-entegrasyon' ),
				),
			),
			'ptt'          => array(
				'can'   => array(
					__( 'Gönderi PTT’ye iletilir.', 'hub-entegrasyon' ),
					__( 'Barkod ve gönderi sorgulanır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'PTT müşteri ve şifre bilgilerini girin.', 'hub-entegrasyon' ),
					__( 'Kargo yöntemini ödeme sayfasında açın.', 'hub-entegrasyon' ),
					__( 'Siparişten gönderi oluşturun. Barkod siparişe yazılır.', 'hub-entegrasyon' ),
				),
			),
			'aras'         => array(
				'can'   => array(
					__( 'Gönderi Aras’a açılır.', 'hub-entegrasyon' ),
					__( 'Barkod alınır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Aras kullanıcı ve şifresini girin.', 'hub-entegrasyon' ),
					__( 'Yöntemi ödeme sayfasında açın.', 'hub-entegrasyon' ),
					__( 'Sipariş kutusundan gönderi oluşturun.', 'hub-entegrasyon' ),
				),
			),
			'dhl'          => array(
				'can'   => array(
					__( 'Türkiye içi DHL eCommerce gönderisi açılır.', 'hub-entegrasyon' ),
					__( 'ZPL etiket indirilir.', 'hub-entegrasyon' ),
					__( 'Takip ve iptal yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Müşteri numarası ve şifreyi DHL eCommerce panelinden girin.', 'hub-entegrasyon' ),
					__( 'Test veya canlı ortamı seçin.', 'hub-entegrasyon' ),
					__( 'Siparişten gönderi oluşturun. Etiket sipariş kutusunda çıkar.', 'hub-entegrasyon' ),
				),
			),
			'kolaygelsin'  => array(
				'can'   => array(
					__( 'Gönderi açılır, HTML etiket alınır.', 'hub-entegrasyon' ),
					__( 'Takip ve iptal yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'API jetonunu girin ve ödeyen tarafı seçin.', 'hub-entegrasyon' ),
					__( 'Yöntemi ödeme sayfasında açın.', 'hub-entegrasyon' ),
					__( 'Siparişten gönderi oluşturun. Etiket siparişte durur.', 'hub-entegrasyon' ),
				),
			),
			'surat'        => array(
				'can'   => array(
					__( 'Barkodlu gönderi açılır.', 'hub-entegrasyon' ),
					__( 'Takip ve iptal yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Cari kodu ve şifreleri Sürat panelinden girin.', 'hub-entegrasyon' ),
					__( 'Yöntemi ödeme sayfasında açın.', 'hub-entegrasyon' ),
					__( 'Siparişten gönderi oluşturun.', 'hub-entegrasyon' ),
				),
			),
			'hepsijet'     => array(
				'can'   => array(
					__( 'Gönderi açılır ve PDF etiket alınır.', 'hub-entegrasyon' ),
					__( 'Takip ve iptal yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Kullanıcı, şifre ve firma kısa adını girin.', 'hub-entegrasyon' ),
					__( 'Yöntemi ödeme sayfasında açın.', 'hub-entegrasyon' ),
					__( 'Siparişten gönderi oluşturun. Etiket siparişte durur.', 'hub-entegrasyon' ),
				),
			),
			'geliver'      => array(
				'can'   => array(
					__( 'Gönderi açılır, seçilen teklif kabul edilir ve PDF etiket alınır.', 'hub-entegrasyon' ),
					__( 'Takip numarası oluşunca siparişe yazılır. İptal, kargo teslim almadan yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'app.geliver.io üzerinden API token alın. Gönderici adresini bir kez oluşturup kimliğini yazın.', 'hub-entegrasyon' ),
					__( 'Taşıyıcı hizmet kodu boşsa en ucuz veya en hızlı teklif kabul edilir. Kod doluysa o hizmet satın alınır.', 'hub-entegrasyon' ),
					__( 'Yöntemi ödeme sayfasında açın. Ürün ağırlığı varsa kilogram olarak gider.', 'hub-entegrasyon' ),
				),
			),
			'vatansms'     => array(
				'can'   => array(
					__( 'Sipariş alındığında, kargo açılınca ve sipariş tamamlanınca SMS gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Hesabım ekranından API ID ve API anahtarını yazın.', 'hub-entegrasyon' ),
					__( 'Onaylı gönderici adını yazın. Türkçe metin için mesaj tipi Türkçe kalsın.', 'hub-entegrasyon' ),
					__( 'Sipariş metinleri bilgilendirmedir. Kampanya metninde içerik tipini ticari yapın.', 'hub-entegrasyon' ),
					__( 'Metinde {order}, {name}, {total}, {tracking} ve {carrier} kullanılabilir.', 'hub-entegrasyon' ),
				),
			),
			'verimor'      => array(
				'can'   => array(
					__( 'Sipariş alındığında, kargo açılınca ve sipariş tamamlanınca SMS gider.', 'hub-entegrasyon' ),
					__( 'Aynı olayda, şablon adı yazılıysa WhatsApp utility mesajı da gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'SMS kullanıcı adı, API şifresi ve onaylı başlığı yazın. Bağlantı sınaması başlık listesini okur.', 'hub-entegrasyon' ),
					__( 'Numara 90 ile 12 hane gider. Ş, Ğ, ç ve ı varsa kodlama Türkçe seçilir.', 'hub-entegrasyon' ),
					__( 'WhatsApp anahtarı wapi içindir. Şablon UTILITY olmalı. Parametre sırası: sipariş no, ad, tutar, takip.', 'hub-entegrasyon' ),
				),
			),
			'bulksms'      => array(
				'can'   => array(
					__( 'Sipariş alındığında, kargo açılınca ve sipariş tamamlanınca SMS gider.', 'hub-entegrasyon' ),
					__( 'Pazarlama ekranından toplu SMS de bu kartla gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'BulkSMS hesabında Settings, Advanced, API Tokens altından bir token açın. Token kimliği ve gizli anahtarı yazın.', 'hub-entegrasyon' ),
					__( 'Gönderici adı boşsa hesabın varsayılan başlığı kullanılır. Doluysa o ad veya numara gider.', 'hub-entegrasyon' ),
					__( 'Bağlantı sınaması profili okur, SMS atmaz. Türkçe harf varsa kodlama kendiliğinden Unicode olur.', 'hub-entegrasyon' ),
					__( 'Türkiye numarası +90 ile gider. BulkSMS İYS süzmez; ticari metin yalnızca izinli numaraya gitmelidir.', 'hub-entegrasyon' ),
					__( 'Metinde {order}, {name}, {total}, {tracking} ve {carrier} kullanılabilir.', 'hub-entegrasyon' ),
				),
			),
			'mutlucell'    => array(
				'can'   => array(
					__( 'Sipariş alındığında, kargo açılınca ve sipariş tamamlanınca SMS gider.', 'hub-entegrasyon' ),
					__( 'Pazarlama ekranından toplu SMS de bu kartla gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Mutlucell abone numarası, parola ve onaylı başlığı yazın.', 'hub-entegrasyon' ),
					__( 'Bağlantı sınaması kontörü okur, SMS atmaz.', 'hub-entegrasyon' ),
					__( 'Numara 90 ile 12 hane gider. Türkçe harf varsa charset turkish olur.', 'hub-entegrasyon' ),
					__( 'Mutlucell İYS süzmez. Ticari metin yalnızca izinli numaraya gitmelidir.', 'hub-entegrasyon' ),
					__( 'Metinde {order}, {name}, {total}, {tracking} ve {carrier} kullanılabilir.', 'hub-entegrasyon' ),
				),
			),
			'telegram'     => array(
				'can'   => array(
					__( 'Sipariş alındığında, kargoya verilince ve tamamlanınca Telegram bildirimi gider.', 'hub-entegrasyon' ),
					__( 'Alıcılar: botu bağlayan müşteri, mağaza yöneticileri ve yönetici grubu.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Telegram’da @BotFather botunu açın ve /newbot yazın.', 'hub-entegrasyon' ),
					__( 'Bota bir başlık ve kullanıcı adı verin. BotFather’ın verdiği token’ı kopyalayın.', 'hub-entegrasyon' ),
					__( 'Token’ı bu karta yapıştırıp kaydedin. Bağlantıyı dene, botu doğrular. Site https ise webhook kaydolur.', 'hub-entegrasyon' ),
					__( 'Her WordPress kullanıcısının kendine özel bir komutu vardır. Komutu bota özel mesaj olarak gönderin. Anahtar yalnızca bir kişiye aittir.', 'hub-entegrasyon' ),
					__( 'Müşteri, Hesabım sayfasındaki komutu aynı bota gönderir. Bildirim yalnızca bağlı hesaba gider.', 'hub-entegrasyon' ),
					__( 'Yönetici grubu için botu gruba ekleyin. BotFather’da /setprivacy ile gizliliği kapatın, sonra aşağıdaki grup komutunu grupta gönderin. Sohbet kimliği karta yazılır.', 'hub-entegrasyon' ),
				),
			),
			'mailjet'      => array(
				'can'   => array(
					__( 'Sipariş, hesap ve form postaları Mailjet Send API ile gider.', 'hub-entegrasyon' ),
					__( 'Pazarlama ekranından kuponlu toplu mail, sipariş e-postalarına gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Mailjet’te bir API anahtarı açın. Public ve private anahtarları karta yazın.', 'hub-entegrasyon' ),
					__( 'Gönderen adresi Mailjet’te doğrulanmış olmalıdır. Bağlantı sınaması bu listeyi okur, mail atmaz.', 'hub-entegrasyon' ),
					__( 'Site postalarını Mailjet ile gönder açıkken WordPress postası Mailjet’e gider. Hata olursa sitenin kendi postası devreye girer.', 'hub-entegrasyon' ),
					__( 'Her alıcı ayrı iletidir; birbirinin adresini görmez.', 'hub-entegrasyon' ),
					__( 'Pazarlama mailinde {kupon} ve {ad} yerine kupon kodu ve müşteri adı yazılır. Ticari mail yalnızca izinli adreslere gitmelidir.', 'hub-entegrasyon' ),
				),
			),
			'sendgrid'     => array(
				'can'   => array(
					__( 'Sipariş, hesap ve form postaları SendGrid Mail Send ile gider.', 'hub-entegrasyon' ),
					__( 'Pazarlama ekranından kuponlu toplu mail, sipariş e-postalarına gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'SendGrid’te Mail Send izni olan bir API anahtarı açın ve karta yapıştırın.', 'hub-entegrasyon' ),
					__( 'Gönderen adres hesapta doğrulanmış olmalıdır. Avrupa alt hesabı kullanıyorsanız bölgeyi Avrupa seçin.', 'hub-entegrasyon' ),
					__( 'Bağlantı sınaması sandbox modundadır; istek doğrulanır, mail gitmez.', 'hub-entegrasyon' ),
					__( 'Site postalarını SendGrid ile gönder açıkken WordPress postası SendGrid’e gider. Mailgun’un site postası da açıksa Mailgun önce denenir. Hata olursa sıradaki kart, o da olmazsa sitenin kendi postası gider.', 'hub-entegrasyon' ),
					__( 'Her alıcı ayrı zarftadır; birbirinin adresini görmez. Pazarlamada {kupon} ve {ad} yerine kupon kodu ve müşteri adı yazılır. Ticari mail yalnızca izinli adreslere gitmelidir.', 'hub-entegrasyon' ),
				),
			),
			'mailgun'      => array(
				'can'   => array(
					__( 'Sipariş, hesap ve form postaları Mailgun ile gider.', 'hub-entegrasyon' ),
					__( 'Pazarlama ekranından kuponlu toplu mail, sipariş e-postalarına gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Mailgun’da bir API anahtarı açın. Alan için oluşturulmuş gönderim anahtarı da olur.', 'hub-entegrasyon' ),
					__( 'Gönderim alanını yazın. Alan ABD’de açıldıysa bölge ABD, Avrupa’da açıldıysa Avrupa kalsın.', 'hub-entegrasyon' ),
					__( 'Gönderen adres bu alana ait olmalıdır. Bağlantı sınaması test modundadır; alıcıya gitmez. Mailgun bu denemeyi de kotadan düşebilir.', 'hub-entegrasyon' ),
					__( 'Site postalarını Mailgun ile gönder açıkken WordPress postası Mailgun’a gider. Brevo’nun site postası da açıksa Brevo önce denenir. Hata olursa sıradaki kart, o da olmazsa sitenin kendi postası gider.', 'hub-entegrasyon' ),
					__( 'Toplu gönderide her alıcı ayrı iletidir. {kupon} ve {ad} yerine kupon kodu ve müşteri adı yazılır. Ticari mail yalnızca izinli adreslere gitmelidir.', 'hub-entegrasyon' ),
				),
			),
			'brevo'        => array(
				'can'   => array(
					__( 'Sipariş, hesap ve form postaları Brevo ile gider.', 'hub-entegrasyon' ),
					__( 'Pazarlama ekranından kuponlu toplu mail, sipariş e-postalarına gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Brevo’da bir API anahtarı açın ve karta yapıştırın.', 'hub-entegrasyon' ),
					__( 'Gönderen adres Brevo’da kayıtlı olmalıdır. Bağlantı sınaması hesap bilgisini okur, mail atmaz.', 'hub-entegrasyon' ),
					__( 'Site postalarını Brevo ile gönder açıkken WordPress postası Brevo’ya gider. Sıra Brevo, Mailgun, SendGrid, Mailjet, Amazon SES şeklindedir. WebifySMTP kartı açıksa site postası o sunucuya gider. Hata olursa sıradaki kart, o da olmazsa sitenin kendi postası gider.', 'hub-entegrasyon' ),
					__( 'Her alıcı ayrı iletidir. {kupon} ve {ad} yerine kupon kodu ve müşteri adı yazılır. Ticari mail yalnızca izinli adreslere gitmelidir.', 'hub-entegrasyon' ),
				),
			),
			'amazonses'    => array(
				'can'   => array(
					__( 'Sipariş, hesap ve form postaları Amazon SES ile gider.', 'hub-entegrasyon' ),
					__( 'Pazarlama ekranından kuponlu toplu mail, sipariş e-postalarına gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'IAM kullanıcısına ses:SendEmail ve ses:GetAccount izni verin. Erişim anahtarı ile gizli anahtarı yazın.', 'hub-entegrasyon' ),
					__( 'Bölge, kimliğin doğrulandığı bölge olmalıdır. Varsayılan Frankfurt’tur.', 'hub-entegrasyon' ),
					__( 'Gönderen adres ya da alan adı SES’te doğrulanmış olmalıdır. Bağlantı sınaması hesabı ve kimliği okur, mail atmaz.', 'hub-entegrasyon' ),
					__( 'Site postası anahtarı kapalı gelir. Açıkken sıra Brevo, Mailgun, SendGrid, Mailjet, Amazon SES şeklindedir. WebifySMTP kartı açıksa site postası o sunucuya gider. Hata olursa sıradaki kart, o da olmazsa sitenin kendi postası gider.', 'hub-entegrasyon' ),
					__( 'Her alıcı ayrı iletidir. {kupon} ve {ad} yerine kupon kodu ve müşteri adı yazılır. Sandbox hesabı yalnızca doğrulanmış adreslere gönderir. Ticari mail yalnızca izinli adreslere gitmelidir.', 'hub-entegrasyon' ),
				),
			),
			'smtp'         => array(
				'can'   => array(
					__( 'Sipariş, hesap ve form postaları yazdığınız SMTP sunucusundan gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'WebifySMTP kartını açın. Sunucu adresini yazın. 587 için TLS, 465 için SSL seçin.', 'hub-entegrasyon' ),
					__( 'Kullanıcı adı ve parola, posta kutusunun bilgileridir. Kimlik doğrulama kapalıysa iç relay için boş kalabilir.', 'hub-entegrasyon' ),
					__( 'Gönderen adres çoğu sunucuda bu kutuya ait olmalıdır. Gönderen adresini zorla açıksa tüm site postaları bu adresten çıkar.', 'hub-entegrasyon' ),
					__( 'Bağlantı sınaması sunucuya girer. Test e-posta adresi yazdıysanız kısa bir test maili de gider.', 'hub-entegrasyon' ),
					__( 'Kart açıkken Mailjet, SendGrid, Mailgun, Brevo ve Amazon SES site postasını üstlenmez. Pazarlama ekranındaki toplu mail, seçilen sağlayıcının kendi API’sinden gitmeye devam eder.', 'hub-entegrasyon' ),
				),
			),
			'cicekci'      => array(
				'can'   => array(
					__( 'Müşteri ürün ekranında il, ilçe, teslimat günü ve saat aralığı seçer.', 'hub-entegrasyon' ),
					__( 'Seçilen bölge hatırlanır. Sipariş notu ve teslimat bilgisi sipariş detayına yazılır.', 'hub-entegrasyon' ),
					__( 'Kapalı günler tanımlanabilir (tatil, özel günler). Saat aralığı başına kapasite sınırı koyulabilir.', 'hub-entegrasyon' ),
					__( 'Aynı gün teslimat cutoff saati ve minimum sipariş süresi ayarlanabilir.', 'hub-entegrasyon' ),
					__( 'Bölge seçildiğinde teslimat ücreti badge olarak gösterilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Kartı açın. Not sınırını ve kaç gün ileriye tarih açılacağını yazın.', 'hub-entegrasyon' ),
					__( 'Cutoff saati: aynı gün sipariş kapatma saati (ör: 14:00). Min sipariş süresi: kaç gün önceden sipariş gerekli.', 'hub-entegrasyon' ),
					__( 'Kapasite: slot başına max sipariş sayısı (0 = sınırsız). Dolan slotlar "Dolu" olarak gösterilir.', 'hub-entegrasyon' ),
					__( 'Kapalı günler: her satıra bir tarih yazın (2026-01-01 formatında). O günler takvimde görünmez.', 'hub-entegrasyon' ),
					__( 'Ürün düzenleme ekranında teslimat yapılacak il ve ilçeleri ekleyin. Teslimat günlerini ve saatleri işaretleyin.', 'hub-entegrasyon' ),
					__( 'Sipariş verilince bölge, tarih, saat ve not hem müşteri detayında hem yönetici siparişinde görünür.', 'hub-entegrasyon' ),
				),
			),
			'havale'       => array(
				'can'   => array(
					__( 'İndirim yalnızca ödeme ekranında, Havale/EFT seçilince görünür. Sepette uygulanmaz.', 'hub-entegrasyon' ),
					__( 'İndirim, ödeme yönteminin adının yanında da yazar.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'WooCommerce Ayarlar, Ödemeler bölümünde Havale/EFT yöntemini açın.', 'hub-entegrasyon' ),
					__( 'Bu kartta değeri yazın. Tip TL ise yazdığınız tutar düşer. Tip % ise yazdığınız oran düşer.', 'hub-entegrasyon' ),
					__( '100 ve TL, 100 TL indirir. 3 ve %, yüzde 3 indirir.', 'hub-entegrasyon' ),
					__( 'Müşteri ödeme ekranında Havale/EFT seçince indirim tutara yazılır. Sepette ve başka yöntemde görünmez.', 'hub-entegrasyon' ),
				),
			),
			'ozel_indirim' => array(
				'can'   => array(
					__( 'Kategori veya ürün bazlı yüzde (%) ya da sabit (TL) indirim tanımlayabilirsiniz.', 'hub-entegrasyon' ),
					__( 'Birden fazla kural eşleşirse en yüksek tasarruf sağlayan kural otomatik uygulanır.', 'hub-entegrasyon' ),
					__( 'Ürün listesi ve detayda üzeri çizili eski fiyat otomatik görünür.', 'hub-entegrasyon' ),
					__( 'İndirimli ürünlere de uygulanabilir — istersen sadece normal fiyatlılara da sınırlayabilirsin.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Kartı açın ve "Kural yönetimi" butonuna tıklayın.', 'hub-entegrasyon' ),
					__( '"Kural Ekle" ile yeni satır oluşturun: tip olarak Kategori veya Ürün ID seçin.', 'hub-entegrasyon' ),
					__( 'Kategori seçerseniz o kategorideki tüm ürünlere, Ürün ID girerseniz sadece o ürüne uygulanır.', 'hub-entegrasyon' ),
					__( 'İndirim tipi % veya TL seçin, değer girin. Etiket alanı isteğe bağlıdır.', 'hub-entegrasyon' ),
					__( '"İndirimli ürünlerde uygula" açıksa zaten indirimde olan ürünlerin indirimli fiyatı üzerinden hesaplanır. Kapalıysa indirimli ürünler atlanır.', 'hub-entegrasyon' ),
					__( 'Kaydet butonuna basın. İndirimler anında uygulanır, WooCommerce kupon ile birlikte çalışır.', 'hub-entegrasyon' ),
				),
			),
			'ek_urun'      => array(
				'can'   => array(
					__( 'Ürün sayfasında ek ürün kartları gösterir: çikolata, balon, mesaj kartı gibi.', 'hub-entegrasyon' ),
					__( 'Müşteri istediği ek ürünleri işaretleyip ana ürünle birlikte sepete ekler.', 'hub-entegrasyon' ),
					__( 'Her ürün için farklı ek ürün seti tanımlanabilir.', 'hub-entegrasyon' ),
					__( 'Fiyat geçersiz kılma ile ücretsiz veya özel fiyatlı ek ürün tanımlayabilirsiniz.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Kartı açın. Ayar gerekmez, direkt çalışır.', 'hub-entegrasyon' ),
					__( 'Ürün düzenleme ekranında "Ek Ürün Satışı" kutusunu bulun.', 'hub-entegrasyon' ),
					__( '"Ek Ürün Ekle" ile satır oluşturun. Ürün ID alanına mevcut bir WooCommerce ürün ID yazın.', 'hub-entegrasyon' ),
					__( 'İsterseniz özel etiket yazın (boş bırakırsanız ürünün kendi adı kullanılır).', 'hub-entegrasyon' ),
					__( 'Fiyat geçersiz kılma alanına "0" yazarsanız "Ücretsiz" görünür. Boş bırakırsanız ürünün kendi fiyatı gösterilir.', 'hub-entegrasyon' ),
					__( 'Kaydedin. Müşteri ürün sayfasında kartları görür ve işaretlediklerini sepete ekler.', 'hub-entegrasyon' ),
				),
			),
			'fiyat_ayar'   => array(
				'can'   => array(
					__( 'Kategori bazlı toplu fiyat artırma (zam) veya düşürme (indirim) yapabilirsiniz.', 'hub-entegrasyon' ),
					__( 'Yüzde (%) veya sabit tutar (TL) ile uygulama. Hem normal fiyata hem indirimli fiyata uygulanır.', 'hub-entegrasyon' ),
					__( 'Yuvarlama seçenekleri: X,99 TL, X,90 TL veya tam sayıya yuvarlama.', 'hub-entegrasyon' ),
					__( 'Her işlem loglanır. İstediğiniz zaman "Geri Al" butonuyla eski fiyatlara dönebilirsiniz.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Kartı açın ve "Fiyat ayarlama paneli" linkine tıklayın.', 'hub-entegrasyon' ),
					__( 'Kategori seçin. Ürün sayısı parantez içinde görünür.', 'hub-entegrasyon' ),
					__( 'İşlem: "Fiyat Artır" zam yapar, "Fiyat Düşür" indirim yapar.', 'hub-entegrasyon' ),
					__( 'Tip ve değer girin: ör. %10 artır veya 5 TL düşür.', 'hub-entegrasyon' ),
					__( 'Yuvarlama: 99,99 TL yerine 99 TL veya X,99 TL yapmak istiyorsanız seçin.', 'hub-entegrasyon' ),
					__( '"Fiyatları Güncelle" butonuna basın. Onay sonrası tüm ürünler kalıcı olarak güncellenir.', 'hub-entegrasyon' ),
					__( 'Hata yaptıysanız: Geçmiş İşlemler tablosunda "Geri Al" butonuyla anında geri alın.', 'hub-entegrasyon' ),
				),
			),
			'analytics'    => array(
				'can'   => array(
					__( 'Google Analytics 4 (GA4), Google Tag Manager (GTM) otomatik eklenir.', 'hub-entegrasyon' ),
					__( 'Google Search Console ve Yandex Webmaster doğrulama meta etiketleri eklenir.', 'hub-entegrasyon' ),
					__( 'Microsoft Clarity ve Meta Pixel (Facebook) takip kodları eklenir.', 'hub-entegrasyon' ),
					__( 'Özel head ve footer kod alanları ile herhangi bir üçüncü parti aracı ekleyebilirsiniz.', 'hub-entegrasyon' ),
					__( 'Admin kullanıcılarda gizle seçeneği ile kendi ziyaretlerinizi veriden çıkarabilirsiniz.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Kartı açın. İlgili alanlara kimlik veya doğrulama kodlarını yapıştırın.', 'hub-entegrasyon' ),
					__( 'GA4: G-XXXXXXXXXX formatında ölçüm kimliği. GA4 mülk ayarları > Veri akışları > Ölçüm kimliği.', 'hub-entegrasyon' ),
					__( 'GTM: GTM-XXXXXXX formatında kapsayıcı kimliği. Head script + body noscript otomatik eklenir.', 'hub-entegrasyon' ),
					__( 'Search Console: Doğrulama kodu veya meta etiketinin tamamı yapıştırılabilir. Kod otomatik çıkarılır.', 'hub-entegrasyon' ),
					__( 'Clarity: Proje kimliği. Clarity > Settings > Setup > "Get tracking code" bölümünden alınır.', 'hub-entegrasyon' ),
					__( 'Yandex: Meta tag doğrulama kodu. Yandex Webmaster > Site ekle > Meta tag yöntemi.', 'hub-entegrasyon' ),
					__( 'Meta Pixel: Pixel ID numarası. Meta Events Manager > Data Sources bölümünden alınır.', 'hub-entegrasyon' ),
					__( '"Admin kullanıcılarda gizle" açıksa, yönetici oturumundayken hiçbir kod eklenmez.', 'hub-entegrasyon' ),
				),
			),
			'otp'          => array(
				'can'   => array(
					__( 'WordPress ve WooCommerce Hesabım girişinde şifreden sonra 6 haneli OTP ister.', 'hub-entegrasyon' ),
					__( 'SMS kanalı: aktif SMS sağlayıcısından gider (Netgsm varsa OTP SMS API).', 'hub-entegrasyon' ),
					__( 'E-posta kanalı: WebifySMTP veya açık mail sağlayıcısı üzerinden gider.', 'hub-entegrasyon' ),
					__( 'SMS ve e-posta kanallarını yönetici ayrı ayrı açıp kapatabilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Önce en az bir SMS kartı (Netgsm önerilir) ve/veya SMTP / e-posta kartını açıp test edin.', 'hub-entegrasyon' ),
					__( 'Webify OTP Giriş kartını açın.', 'hub-entegrasyon' ),
					__( '"SMS ile gönder" ve/veya "E-posta ile gönder" toggle’larını ihtiyaca göre açın.', 'hub-entegrasyon' ),
					__( 'Kod süresini dakika cinsinden yazın (varsayılan 5).', 'hub-entegrasyon' ),
					__( 'SMS için kullanıcıda billing_phone dolu olmalı. E-posta için kullanıcı e-postası geçerli olmalı.', 'hub-entegrasyon' ),
					__( 'Yöneticilerde OTP atla varsayılan açıktır; kapatırsanız admin paneline de OTP gerekir.', 'hub-entegrasyon' ),
					__( 'Müşteri girişinde şifre doğruysa kod gider; ekranda OTP alanı açılır, kodu girip tekrar giriş yapar.', 'hub-entegrasyon' ),
				),
			),
			'passkey'      => array(
				'can'   => array(
					__( 'WebAuthn / Passkey: parmak izi, yüz tanıma, cihaz PIN’i, Windows Hello, USB güvenlik anahtarı.', 'hub-entegrasyon' ),
					__( 'Şifresiz giriş butonu ve/veya şifreden sonra ek doğrulama.', 'hub-entegrasyon' ),
					__( 'Kullanıcılar profil sayfasından passkey ekleyip silebilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Site HTTPS olmalı (localhost hariç). Kartı açın.', 'hub-entegrasyon' ),
					__( '«Passkey ile şifresiz giriş» ve/veya «Şifreden sonra Passkey iste» toggle’larını seçin.', 'hub-entegrasyon' ),
					__( 'Biyometri / PIN zorunlu (UV) varsayılan açıktır.', 'hub-entegrasyon' ),
					__( 'Her kullanıcı: WP Profil → Webify Passkey → Passkey ekle.', 'hub-entegrasyon' ),
					__( 'Girişte kullanıcı adını yazıp «Passkey ile giriş»e basın.', 'hub-entegrasyon' ),
				),
			),
			'captcha'      => array(
				'can'   => array(
					__( 'Cloudflare Turnstile, Google reCAPTCHA v2/v3 veya hCaptcha.', 'hub-entegrasyon' ),
					__( 'WP giriş/kayıt, şifremi unuttum, şifre sıfırlama, yorum, WooCommerce giriş/kayıt/ödeme.', 'hub-entegrasyon' ),
					__( 'Her kullanım yeri ayrı toggle ile açılıp kapanır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Sağlayıcı panelinden site key + secret key alın (Turnstile / reCAPTCHA / hCaptcha).', 'hub-entegrasyon' ),
					__( 'Webify Captcha kartını açın, sağlayıcıyı seçin, anahtarları yazın.', 'hub-entegrasyon' ),
					__( 'İstediğiniz yerleri açın: giriş, kayıt, şifre formları, yorum, WooCommerce…', 'hub-entegrasyon' ),
					__( 'reCAPTCHA v3 kullanıyorsanız min. skor ayarlayın (varsayılan 0.5).', 'hub-entegrasyon' ),
					__( 'Özel formlar için: do_action( \'hub_captcha_render\', \'özel_ad\' ); ve apply_filters( \'hub_captcha_verify\', true, \'özel_ad\' ).', 'hub-entegrasyon' ),
				),
			),
			'ssl'          => array(
				'can'   => array(
					__( 'Tüm HTTP isteklerini HTTPS’e 301/302 yönlendirir (Really Simple SSL benzeri).', 'hub-entegrasyon' ),
					__( 'Mixed content: içerik, medya, CSS/JS http linklerini https yapar.', 'hub-entegrasyon' ),
					__( 'WordPress URL filtreleri, wp-admin / giriş, HSTS ve hariç tutulan yollar.', 'hub-entegrasyon' ),
					__( 'Cloudflare / proxy (X-Forwarded-Proto, CF-Visitor) algılar.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Hosting’de SSL sertifikasının aktif olduğundan emin olun.', 'hub-entegrasyon' ),
					__( 'Webify SSL Yönlendirme kartını açın.', 'hub-entegrasyon' ),
					__( '«HTTP → HTTPS yönlendir» ve «Mixed content düzelt» açık kalsın (önerilen).', 'hub-entegrasyon' ),
					__( 'Bağlantı Testi ile HTTPS erişimini kontrol edin.', 'hub-entegrasyon' ),
					__( 'HSTS’yi yalnızca HTTPS sorunsuz çalışıyorsa açın.', 'hub-entegrasyon' ),
					__( 'Webhook / health gibi HTTP kalması gereken yolları «Hariç tutulan yollar»a yazın.', 'hub-entegrasyon' ),
				),
			),
			'forms'        => array(
				'can'   => array(
					__( 'WPForms benzeri form oluşturucu: istediğiniz kadar form.', 'hub-entegrasyon' ),
					__( 'Alan tipleri: metin, e-posta, telefon, textarea, select, radio, checkbox, tarih, gizli…', 'hub-entegrasyon' ),
					__( 'Shortcode: [hub_form id="form_id"] — istediğiniz sayfada gösterin.', 'hub-entegrasyon' ),
					__( 'E-posta bildirimi (SMTP / wp_mail) ve gönderim kaydı; isteğe bağlı Captcha.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Webify Formlar kartını açın.', 'hub-entegrasyon' ),
					__( '«Form yöneticisi» linkine tıklayın veya menüden Formlar’ı açın.', 'hub-entegrasyon' ),
					__( 'Yeni form ekleyin, alanları sürükleyin / ekleyin, kaydedin.', 'hub-entegrasyon' ),
					__( 'Listedeki shortcode’u kopyalayıp sayfa veya yazıya yapıştırın.', 'hub-entegrasyon' ),
					__( 'Gönderimleri Formlar → Gönderimler ekranından görün.', 'hub-entegrasyon' ),
				),
			),
			'netgsm'       => array(
				'can'   => array(
					__( 'Sipariş alındığında, kargo açılınca ve sipariş tamamlanınca müşteriye SMS gider.', 'hub-entegrasyon' ),
					__( 'İstenirse alınan siparişte OTP SMS veya WhatsApp ile 6 haneli kod gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Abonelik İşlemleri’nde API alt kullanıcısı açın. Abone numarasını ve bu şifreyi yazın.', 'hub-entegrasyon' ),
					__( 'Onaylı gönderici adını yazın. Bağlantıyı sına, başlık listede yoksa kaydı reddeder.', 'hub-entegrasyon' ),
					__( 'Sipariş SMS’i bilgilendirmedir; İYS filtresi 0 kalır. Ticari metinde 11 veya 12 seçin.', 'hub-entegrasyon' ),
					__( 'WhatsApp kodu için hesapta WhatsApp OTP paketi ve netgsm_verify_code şablonu olmalıdır. Metin yerine yalnızca kod gider.', 'hub-entegrasyon' ),
				),
			),
			'navlungo'     => array(
				'can'   => array(
					__( 'Gönderi seçilen taşıyıcıyla açılır ve PDF barkod alınır.', 'hub-entegrasyon' ),
					__( 'Taşıyıcı takip kodu oluşunca siparişe yazılır. İptal, önizleme veya teslim alınacak durumdayken yapılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Navlungo API kullanıcı adı ve şifresini girin. Gönderici adresini defterde oluşturup kimliğini yazın.', 'hub-entegrasyon' ),
					__( 'Taşıyıcıyı listeden seçin. Otomatik, hesabınızdaki kurala göre gider. Aynı gün için taşıyıcının bu hizmeti açık olmalıdır.', 'hub-entegrasyon' ),
					__( 'Yöntemi ödeme sayfasında açın. Kapıda nakit siparişte tutar 7.000 TL sınırındadır.', 'hub-entegrasyon' ),
				),
			),
			'qnb_esolutions' => array(
				'can'   => array(
					__( 'Siparişten e-Fatura, e-Arşiv veya e-İrsaliye belgesi oluşturulur.', 'hub-entegrasyon' ),
					__( 'Belge durumu sorgulanır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Dijital Köprü kullanıcı bilgilerini girin. Bu kart diğer fatura kartlarından bağımsızdır.', 'hub-entegrasyon' ),
					__( 'İsterseniz tamamlanan siparişte otomatik oluşturmayı açın.', 'hub-entegrasyon' ),
					__( 'Sipariş kutusundan fatura oluşturun.', 'hub-entegrasyon' ),
				),
			),
			'gib_earsiv'   => array(
				'can'   => array(
					__( 'GİB e-Arşiv Portalda taslak fatura açılır.', 'hub-entegrasyon' ),
					__( 'Canlı hesapta portal telefonuna SMS gider. Kod sipariş kutusundan veya GİB menüsünden girilince fatura kesilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'İnteraktif Vergi Dairesi kullanıcı kodu ve parolasını girin. Ortamı canlı seçin.', 'hub-entegrasyon' ),
					__( 'e-Arşiv portal profilinde cep telefonu kayıtlı olmalıdır. Test hesabına SMS gitmez.', 'hub-entegrasyon' ),
					__( 'Siparişten taslak açın. Gelen kodu sipariş kutusuna veya Entegrasyonlar → GİB menüsüne yazın.', 'hub-entegrasyon' ),
				),
			),
			'bizimhesap'   => array(
				'can'   => array(
					__( 'Satış faturası BizimHesap’a yazılır.', 'hub-entegrasyon' ),
					__( 'Belge bağlantısı müşteri e-postasına gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Firma numarası, API anahtarı ve jetonu girin.', 'hub-entegrasyon' ),
					__( 'Bağlantıyı dene ile anahtarları kontrol edin.', 'hub-entegrasyon' ),
					__( 'Sipariş kutusundan BizimHesap fatura oluşturun. GİB’e bu karttan gidilmez.', 'hub-entegrasyon' ),
				),
			),
			'parasut'      => array(
				'can'   => array(
					__( 'Satış faturası ve tahsilat yazılır.', 'hub-entegrasyon' ),
					__( 'e-Fatura veya e-Arşiv olarak resmileşir.', 'hub-entegrasyon' ),
					__( 'PDF müşteriye e-posta eki olarak gider.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'İstemci numarası, sır, e-posta, şifre ve firma numarasını Paraşüt’ten girin.', 'hub-entegrasyon' ),
					__( 'Resmileştirme ve tahsilat anahtarlarını ihtiyacınıza göre açık bırakın.', 'hub-entegrasyon' ),
					__( 'Sipariş kutusundan Paraşüt fatura oluşturun. PDF hazır olunca indirilir.', 'hub-entegrasyon' ),
				),
			),
			'birfatura'    => array(
				'can'   => array(
					__( 'Satış faturası e-Fatura veya e-Arşiv olarak GİB’e gider.', 'hub-entegrasyon' ),
					__( 'Durum ve PDF bağlantısı siparişte görünür.', 'hub-entegrasyon' ),
					__( 'İptalde belge iptal edilir. e-Arşiv postasını BirFatura gönderir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'API anahtarı, gizli anahtar ve entegrasyon anahtarını girin.', 'hub-entegrasyon' ),
					__( 'Canlıda alıcı VKN siparişteki vergi numarasından okunur. Testte alıcı VKN 1234567801 olur.', 'hub-entegrasyon' ),
					__( 'Sipariş kutusundan BirFatura fatura oluşturun.', 'hub-entegrasyon' ),
				),
			),
			'logo'         => array(
				'can'   => array(
					__( 'Logo Tiger ve İşbaşı aktarımı henüz açık değil.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Kart yerini tutar. Ayar girilecek bir alan yok.', 'hub-entegrasyon' ),
				),
			),
			'trendyol'     => array(
				'can'   => array(
					__( 'WooCommerce barkodu Trendyol barkodu kabul edilir. Stok ve fiyat Trendyol’a gider.', 'hub-entegrasyon' ),
					__( 'Türkiye siparişi WooCommerce siparişi olur.', 'hub-entegrasyon' ),
					__( 'BirFatura veya BizimHesap fatura bağlantısı pakete yazılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Satıcı numarası, API anahtarı ve API sırrını Trendyol entegrasyon bilgilerinden girin.', 'hub-entegrasyon' ),
					__( 'Ürün barkodunu WooCommerce stok koduyla aynı yapın.', 'hub-entegrasyon' ),
					__( 'Stok düşünce fiyat ve adet gider. Yeni sipariş saatlik kontrolde mağazaya alınır.', 'hub-entegrasyon' ),
					__( 'Mikro ihracat ve yurt dışı aracılığı siparişleri alınmaz.', 'hub-entegrasyon' ),
				),
			),
			'hepsiburada'  => array(
				'can'   => array(
					__( 'WooCommerce stok kodu Hepsiburada stok kodu kabul edilir. Stok, fiyat ve kargoya veriliş süresi gider.', 'hub-entegrasyon' ),
					__( 'Ödemesi tamamlanmış sipariş WooCommerce siparişi olur ve paketlenir.', 'hub-entegrasyon' ),
					__( 'BirFatura, BizimHesap veya Hepsiburada e-Faturam bağlantısı pakete yazılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Satıcı numarası, entegratör kullanıcı adı ve şifresini Hepsiburada panelinden girin.', 'hub-entegrasyon' ),
					__( 'Ürün stok kodunu WooCommerce stok koduyla aynı yapın.', 'hub-entegrasyon' ),
					__( 'Stok düşünce fiyat ve adet gider. Yeni sipariş saatlik kontrolde mağazaya alınır.', 'hub-entegrasyon' ),
					__( 'Ürün açılışı WooCommerce ürün ekranından gider ve onay bekler. Hepsilojistik bu kartın dışındadır. Fatura kesimi Hepsiburada e-Faturam kartındadır.', 'hub-entegrasyon' ),
				),
			),
			'ciceksepeti'  => array(
				'can'   => array(
					__( 'WooCommerce stok kodu Çiçeksepeti stok kodu kabul edilir. Stok ve fiyat ayrı isteklerle gider.', 'hub-entegrasyon' ),
					__( 'Yeni ve hazırlanan sipariş WooCommerce siparişi olur.', 'hub-entegrasyon' ),
					__( 'Hazır fatura bağlantısı sipariş kalemine yazılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Satıcı numarası ve API anahtarını Entegrasyon Bilgilerim alanından girin.', 'hub-entegrasyon' ),
					__( 'Kendi yazılımınızsa entegratör adını boş bırakın. Aracı firma varsa adını yazın.', 'hub-entegrasyon' ),
					__( 'Ürün stok kodunu WooCommerce stok koduyla aynı yapın.', 'hub-entegrasyon' ),
					__( 'Fatura, açık fatura kartından kesilir. Çiçeksepeti faturayı kendisi kesmez.', 'hub-entegrasyon' ),
				),
			),
			'amazon'       => array(
				'can'   => array(
					__( 'WooCommerce stok kodu Amazon satıcı SKU’su kabul edilir. Stok ve fiyat gider.', 'hub-entegrasyon' ),
					__( 'Türkiye siparişi WooCommerce siparişi olur. Fatura, diğer pazaryerleriyle aynı masadan kesilir.', 'hub-entegrasyon' ),
					__( 'Kesilen faturanın PDF’i Amazon’a yüklenir. Satıcının kargoladığı siparişte takip numarası yazılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Geliştirici kaydından LWA istemci kimliği, istemci sırrı ve satıcının yenileme anahtarını girin.', 'hub-entegrasyon' ),
					__( 'Satıcı kimliğini ve Türkiye mağaza onayını ekleyin. Uygulamada sipariş, stok ve fatura rolleri açık olmalıdır.', 'hub-entegrasyon' ),
					__( 'Ürün stok kodunu Amazon satıcı SKU’suyla aynı yapın.', 'hub-entegrasyon' ),
					__( 'Amazon’un gönderdiği sipariş mağaza stoğundan düşülmez ve ona kargo basılmaz.', 'hub-entegrasyon' ),
					__( 'Fatura KolayBi, Uyumsoft veya Paraşüt PDF’i hazır olunca yüklenir. Trendyol ve Hepsiburada’ya giden http bağlantısı Amazon’a yazılmaz.', 'hub-entegrasyon' ),
				),
			),
			'n11'          => array(
				'can'   => array(
					__( 'WooCommerce stok kodu n11 stok kodu kabul edilir. Stok ve fiyat birlikte gider.', 'hub-entegrasyon' ),
					__( 'Satıcı paketi WooCommerce siparişi olur ve aynı masadan faturalanır.', 'hub-entegrasyon' ),
					__( 'HTTPS fatura bağlantısı n11 sipariş numarasına yazılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Satıcı panelindeki appKey ve appSecret değerlerini girin. API hesabınızın IP izni açık olmalıdır.', 'hub-entegrasyon' ),
					__( 'Entegratör adını her gönderimde aynı bırakın. Kendi yazılımınızsa HubEntegrasyon kalabilir.', 'hub-entegrasyon' ),
					__( 'Ürün stok kodunu WooCommerce stok koduyla aynı yapın. Liste fiyatı satış fiyatından düşük olamaz.', 'hub-entegrasyon' ),
					__( 'Kategori ağacı Katalog’dan çekilir. Ürün açılışı ve içerik güncellemesi WooCommerce ürün ekranından gider. n11 deposunun gönderdiği satır içeri alınmaz.', 'hub-entegrasyon' ),
					__( 'Fatura bağlantısı https olmalı ve pdf, png veya jpeg ile bitmelidir. e-İhracat paketine bu kart link yazmaz.', 'hub-entegrasyon' ),
				),
			),
			'idefix'       => array(
				'can'   => array(
					__( 'WooCommerce stok kodu idefix barkodu kabul edilir. Stok ve fiyat gider.', 'hub-entegrasyon' ),
					__( 'Hazır sevkiyat WooCommerce siparişi olur ve aynı masadan faturalanır.', 'hub-entegrasyon' ),
					__( 'HTTPS fatura bağlantısı sevkiyata yazılır. Fatura numarası varsa faturalandı bildirilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Satıcı panelinde Entegrasyon Bilgileri alanından satıcı numarasını, API anahtarını ve API sırrını girin.', 'hub-entegrasyon' ),
					__( 'Canlı ve test anahtarları ayrıdır. Test için idefix IP izni ve test hesabı ister. Canlıda IP şartı yoktur.', 'hub-entegrasyon' ),
					__( 'Ürün barkodunu WooCommerce stok koduyla aynı yapın. Katalogda olmayan barkoda stok gitmez.', 'hub-entegrasyon' ),
					__( 'Ürün açılışı WooCommerce ürün ekranından gider. İçerik güncellemesi API’de yoktur. Paket bölme ve iade bu kartın dışındadır.', 'hub-entegrasyon' ),
					__( 'Fatura bağlantısı https olmalı ve pdf, png veya jpeg ile bitmelidir.', 'hub-entegrasyon' ),
				),
			),
			'shopier'      => array(
				'can'   => array(
					__( 'WooCommerce ürünü Shopier’a açılır. Stok ve fiyat bağlı üründe güncellenir.', 'hub-entegrasyon' ),
					__( 'Ödenmiş sipariş WooCommerce siparişi olur.', 'hub-entegrasyon' ),
					__( 'Kargo takip numarası yazılınca Shopier gönderisi kapanır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Shopier hesabında iki adımlı doğrulamayı açın. Hesap > Kişisel erişim anahtarı bölümünden anahtar üretip yapıştırın.', 'hub-entegrasyon' ),
					__( 'Katalogdan Shopier kategorilerini çekip WooCommerce kategorisiyle eşleştirin. Ürünü ürün ekranından gönderin.', 'hub-entegrasyon' ),
					__( 'Bağlantı denemesinde https sitenize sipariş, adres ve iade webhook’u yazılır. Siparişler saatlik kontrolle de alınır.', 'hub-entegrasyon' ),
					__( 'En fazla iki varyasyon özelliği gider. Görseller https olmalıdır.', 'hub-entegrasyon' ),
				),
			),
			'trendyol_efaturam' => array(
				'can'   => array(
					__( 'Sipariş Trendyol E-Faturam hesabında e-Fatura veya e-Arşiv olarak kesilir.', 'hub-entegrasyon' ),
					__( 'Kurumsal alıcıda e-Fatura denenir. Olmazsa e-Arşiv kesilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Partner kullanıcı adı ve şifresini, satıcı e-postası, şifresi ve VKN bilgisini girin.', 'hub-entegrasyon' ),
					__( 'Bu hesap pazaryeri API anahtarından ayrıdır.', 'hub-entegrasyon' ),
					__( 'Siparişler sayfasından veya sipariş kutusundan faturayı kesin.', 'hub-entegrasyon' ),
				),
			),
			'dia'          => array(
				'can'   => array(
					__( 'Satış faturası DİA’da kesilir ve e-Arşiv entegratöre iletilir.', 'hub-entegrasyon' ),
					__( 'Alıcı cari kartı yoksa açılır. Stok kodu DİA stok kartına denk gelirse stok satırı yazılır.', 'hub-entegrasyon' ),
					__( 'Posta kutusu dolu kurumsal alıcıda e-Fatura kesilir. İptalde fatura iptal edilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Sunucu kodu, kullanıcı, şifre ve API anahtarını girin. Firma, şube ve depo kodlarını DİA’dan alın.', 'hub-entegrasyon' ),
					__( 'DİA’da e-Fatura ve e-Arşiv numara şablonlarını açın.', 'hub-entegrasyon' ),
					__( 'Stok kodunu WooCommerce stok koduyla aynı yapın. Eşleşmeyen satır için hizmet kartı kodunu yazın.', 'hub-entegrasyon' ),
					__( 'Siparişler sayfasından veya sipariş kutusundan DİA faturası kesin.', 'hub-entegrasyon' ),
				),
			),
			'kolaybi'      => array(
				'can'   => array(
					__( 'WooCommerce ve pazaryeri siparişi KolayBi’de faturalanır ve GİB’e gönderilir.', 'hub-entegrasyon' ),
					__( 'Fatura numarası ve PDF sipariş kutusunda ve Siparişler sayfasında görünür.', 'hub-entegrasyon' ),
					__( 'e-Arşiv iptal edilir. Resmileşmiş e-Fatura bu uçla iptal edilmez.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'KolayBi API anahtarını ve destekten aldığınız Channel değerini girin.', 'hub-entegrasyon' ),
					__( 'Ürün kodunu veya barkodu WooCommerce stok koduyla aynı yapın. Eşleşmeyen satır için yedek ürün kodunu yazın.', 'hub-entegrasyon' ),
					__( 'Siparişler sayfasından veya sipariş kutusundan KolayBi faturası kesin.', 'hub-entegrasyon' ),
				),
			),
			'uyumsoft'     => array(
				'can'   => array(
					__( 'WooCommerce ve pazaryeri siparişi Uyumsoft’ta kesilir.', 'hub-entegrasyon' ),
					__( 'Alıcı e-Fatura mükellefi ise e-Fatura, değilse internet satışlı e-Arşiv gider.', 'hub-entegrasyon' ),
					__( 'Fatura numarası ve PDF siparişte görünür. e-Arşiv iptal edilir.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'Uyumsoft kullanıcı adı ve şifresini girin. Gönderici ünvanı Uyumsoft’taki firma kaydından gelir.', 'hub-entegrasyon' ),
					__( 'Alıcı posta kutusu boşsa VKN sorgulanır. Bulunamazsa etiketi elle yazın.', 'hub-entegrasyon' ),
					__( 'Siparişler sayfasından veya sipariş kutusundan Uyumsoft faturası kesin.', 'hub-entegrasyon' ),
				),
			),
			'hb_efaturam' => array(
				'can'   => array(
					__( 'Sipariş Hepsiburada e-Faturam hesabında taslak olarak açılır ve GİB’e gönderilir.', 'hub-entegrasyon' ),
					__( 'Alıcı VKN ise e-Fatura, değilse e-Arşiv profili kullanılır.', 'hub-entegrasyon' ),
				),
				'steps' => array(
					__( 'e-Faturam kullanıcı adı ve şifresini, gönderici ünvanını girin.', 'hub-entegrasyon' ),
					__( 'Bu hesap pazaryeri listeleme şifresinden ayrıdır.', 'hub-entegrasyon' ),
					__( 'Siparişler sayfasından veya sipariş kutusundan faturayı kesin.', 'hub-entegrasyon' ),
				),
			),
		);
	}

	/**
	 * Usage text shared by the four bank-hosted cards.
	 *
	 * @param string $bank Bank name.
	 * @param string $host Live host.
	 * @return array
	 */
	protected static function nestpay_guide( $bank, $host ) {
		return array(
			'can'   => array(
				sprintf( __( 'Kart %s ödeme sayfasında alınır.', 'hub-entegrasyon' ), $bank ),
				__( 'Dönüş imzası, sipariş numarası ve tutar karşılaştırılır. Uyuşmazsa sipariş tamamlanmaz.', 'hub-entegrasyon' ),
				__( 'Aynı gün tam iptal edilir. Sonraki günlerde iade yapılır.', 'hub-entegrasyon' ),
			),
			'steps' => array(
				sprintf( __( 'Test ve canlı sunucu IP adreslerini %s tarafına bildirin. IP tanımlı değilse bağlantı reddedilir.', 'hub-entegrasyon' ), $bank ),
				__( 'Bankada 3D Pay Hosting modeli açık olmalıdır. Mağaza numarası, mağaza anahtarı, API kullanıcısı ve API şifresini girin.', 'hub-entegrasyon' ),
				__( 'Önce test ortamında bağlantıyı deneyin, sonra kartı etkinleştirin.', 'hub-entegrasyon' ),
				sprintf( __( 'Canlıda ortamı Canlı yapın. Canlı adres %s üzerindedir.', 'hub-entegrasyon' ), $host ),
				__( 'Kart müşteri ekranında alınmaz. Banka dönüşündeki imza uyuşmazsa tahsilat işlenmez.', 'hub-entegrasyon' ),
			),
		);
	}
}
