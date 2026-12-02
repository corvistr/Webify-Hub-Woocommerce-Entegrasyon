<?php
/**
 * Plugin changelog (single source of truth).
 *
 * @package Hub_Entegrasyon
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Hub_Changelog
 */
class Hub_Changelog {

	/**
	 * All releases, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function all() {
		return array(
			array(
				'version'  => '2.0.0',
				'date'     => '2026-12-03',
				'title'    => __( 'Webify Hub ve PHP 8.2', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Tanıtım sayfasına ve eklenti bilgilerine yapımcı webify.com.tr ve ürün sayfası bağlantısı.', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Değişti', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kırıcı değişiklik: En düşük PHP sürümü 7.4 yerine 8.2 oldu. Daha eski PHP’de eklenti çalışmaz ve yönetim ekranında uyarı gösterir.', 'hub-entegrasyon' ),
							__( 'Eklentinin adı «Entegrasyon Merkezi» yerine «Webify Hub» oldu. Klasör adı ve kayıtlı ayarlar aynı kaldı.', 'hub-entegrasyon' ),
							__( 'Panelde, WordPress menüsünde ve tanıtım sayfasında Webify’ın W logosu kullanılıyor.', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Güvenlik', 'hub-entegrasyon' ),
						'items' => array(
							__( 'CVE-2024-4577 (Windows üzerinde PHP-CGI) açığından etkilenebilecek sunucularda yöneticiye uyarı gösterilir.', 'hub-entegrasyon' ),
							__( 'Fatura servisinden gelen dosya PDF değilse veya PHP kodu içeriyorsa kaydedilmez.', 'hub-entegrasyon' ),
							__( 'Passkey kütüphanesinde veri okunurken nesne oluşturulması engellendi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.1.0',
				'date'     => '2026-12-03',
				'title'    => __( 'Lisanssız sürüm ve güvenlik', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Kaldırıldı', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Lisans sistemi tamamen kaldırıldı. Eklenti anahtar istemeden çalışır; güncellemede eski lisans kayıtları silinir.', 'hub-entegrasyon' ),
							__( 'Koda gömülü ortak Akbank test hesabı kaldırıldı. Akbank kartı kapalıysa sitedeki kopyası da silinir.', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Güvenlik', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Ödeme dönüşleri sıkılaştırıldı: imza, tutar, para birimi ve sipariş eşleşmesi doğrulanmadan sipariş ödenmiş sayılmaz. Eksik ayarlı ödeme yöntemi ödeme sayfasında görünmez.', 'hub-entegrasyon' ),
							__( 'VakıfBank kart bilgisi artık sipariş kaydına yazılmaz; şifreli ve en çok 15 dakika tutulur. Eski kayıtlar güncellemede silinir.', 'hub-entegrasyon' ),
							__( 'Fatura PDF dosyaları tahmin edilemeyen adlarla saklanır; eski dosyalar taşınır.', 'hub-entegrasyon' ),
							__( 'Shopier bildirimleri anahtarsız kabul edilmez. Güncellemeden sonra Shopier kartında «Bağlantıyı dene» ile bildirimler yenilenmelidir.', 'hub-entegrasyon' ),
							__( 'Telegram yönetici grubu yalnızca yöneticinin imzalı komutuyla değişir.', 'hub-entegrasyon' ),
							__( 'SMS ile giriş, Passkey, Captcha, SSL yönlendirme ve form gönderimleri sıkılaştırıldı. Netgsm sipariş notuna SMS kodu yazılmaz.', 'hub-entegrasyon' ),
							__( 'Ek ürün özel fiyatı sunucuda yeniden doğrulanır.', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Değişti', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kapıda ödemeli siparişlerde tahsilat bilgisi gönderilemediği için Navlungo dışındaki firmalarda otomatik ve elle kargo kaydı engellenir.', 'hub-entegrasyon' ),
							__( 'Türk lirası dışındaki ve tutarı sıfır olan siparişlere fatura kesilmez.', 'hub-entegrasyon' ),
							__( 'Teslimat günü kuralları (kapalı gün, hazırlık süresi, son saat, kapasite) çiçekçi modülünde sunucuda da denetlenir.', 'hub-entegrasyon' ),
							__( 'Eklenti silinince ayarları, zamanlanmış görevleri ve tabloları da temizlenir.', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kargo ve fatura isteklerinde il ile ilçenin yer değiştirmesi.', 'hub-entegrasyon' ),
							__( 'Aras, PTT ve Yurtiçi istek yapıları ve yanıt denetimleri; PTT ve Yurtiçi takibi.', 'hub-entegrasyon' ),
							__( 'HepsiJET barkod çakışması; iptal veya iade edilen kargonun siparişi tamamlandı yapması.', 'hub-entegrasyon' ),
							__( 'Faturada ek ücretler, negatif ücretler, kupon ve KDV hesapları; aynı siparişe iki fatura kesilmesi.', 'hub-entegrasyon' ),
							__( 'Aynı pazaryeri siparişinin iki kez aktarılması, kuyruktan ürün kaybı, Amazon FBA siparişinde stok düşümü.', 'hub-entegrasyon' ),
							__( 'Brevo, Mailgun, SendGrid, Mailjet ve SES gönderimlerinde HTML, Cc ve Bcc başlıkları.', 'hub-entegrasyon' ),
							__( 'Bir entegrasyondaki hatanın zamanlanmış görevdeki diğer entegrasyonları durdurması.', 'hub-entegrasyon' ),
							__( 'Fiyat ayarlama ve indirimin ürünü sıfır veya eksi fiyata düşürmesi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.87',
				'date'     => '2026-09-28',
				'title'    => __( 'Gelen Formlar menü öğesi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Geliştirildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'WP menüde Formlar altına «Gelen Formlar» eklendi (gelen kutusu).', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.86',
				'date'     => '2026-09-28',
				'title'    => __( 'Form Gelen Kutusu', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Panelde Form Gelen Kutusu: gönderimleri listele, detay görüntüle, sil.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.85',
				'date'     => '2026-09-28',
				'title'    => __( 'Formlar panel kaydı', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Entegrasyon panelinde Formlar sekmesi: form listesi + son gönderimler.', 'hub-entegrasyon' ),
							__( 'Form kaydı ve gönderimler Kayıtlar’a da düşer.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.84',
				'date'     => '2026-09-28',
				'title'    => __( 'Form builder: %50 yan yana düzeltmesi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Alan genişliği %50/%33 artık alta kaymadan yan yana dizilir (flex gap hatası giderildi).', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.83',
				'date'     => '2026-09-28',
				'title'    => __( 'Form oluştururken ad zorunlu', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Geliştirildi', 'hub-entegrasyon' ),
						'items' => array(
							__( '«Yeni form» önce form adı ister; isimsiz form oluşturulamaz.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.82',
				'date'     => '2026-09-28',
				'title'    => __( 'Form oluşturucu: WPForms tarzı arayüz', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Geliştirildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Sol menü: Kurulum / Alanlar / Ayarlar; Alan ekle + Alan seçenekleri sekmeleri.', 'hub-entegrasyon' ),
							__( 'Canlı önizleme tuvali; alan genişliği %33 / %50 / %100.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.81',
				'date'     => '2026-09-28',
				'title'    => __( 'Webify Formlar (form oluşturucu)', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify Formlar: WPForms benzeri çoklu form oluşturucu.', 'hub-entegrasyon' ),
							__( 'Shortcode [hub_form id="…"], e-posta bildirimi, gönderim kaydı, isteğe bağlı Captcha.', 'hub-entegrasyon' ),
							__( 'Alan tipleri: metin, e-posta, tel, textarea, select, radio, checkbox, tarih, gizli…', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.80',
				'date'     => '2026-09-28',
				'title'    => __( 'Webify SSL Yönlendirme', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify SSL: HTTP → HTTPS 301/302 yönlendirme (Really Simple SSL benzeri).', 'hub-entegrasyon' ),
							__( 'Mixed content düzeltme, WP URL HTTPS filtreleri, wp-admin / giriş, HSTS, hariç yollar.', 'hub-entegrasyon' ),
							__( 'Cloudflare / proxy SSL algılama (X-Forwarded-Proto, CF-Visitor).', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.79',
				'date'     => '2026-09-28',
				'title'    => __( 'Webify Captcha (Turnstile / reCAPTCHA / hCaptcha)', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify Captcha: Cloudflare Turnstile, Google reCAPTCHA v2/v3, hCaptcha.', 'hub-entegrasyon' ),
							__( 'Kullanım yerleri ayrı toggle: WP giriş/kayıt, şifremi unuttum, şifre sıfırlama, yorum, Woo giriş/kayıt/ödeme.', 'hub-entegrasyon' ),
							__( 'Özel formlar için hub_captcha_render / hub_captcha_verify kancaları.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.77',
				'date'     => '2026-09-28',
				'title'    => __( 'Webify Passkey (WebAuthn)', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify Passkey kartı: parmak izi, yüz, cihaz PIN’i, Windows Hello, güvenlik anahtarı.', 'hub-entegrasyon' ),
							__( 'Şifresiz giriş butonu ve şifreden sonra ek Passkey doğrulama.', 'hub-entegrasyon' ),
							__( 'Kullanıcı profilinden passkey ekleme / silme.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.76',
				'date'     => '2026-09-28',
				'title'    => __( 'OTP başarı ekranı ve gölge', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Geliştirildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kart gölgesi yumuşatıldı; mor/mavi hale kaldırıldı.', 'hub-entegrasyon' ),
							__( 'Başarı: yeşil daire + temiz SVG tik (kalkan ikonu kaldırıldı).', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.74',
				'date'     => '2026-09-28',
				'title'    => __( 'OTP kutu radius düzeltmesi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'OTP haneleri: WP login stilleriyle bozulan köşe radius’u düzeltildi; tek tutarlı yuvarlatılmış kutu.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.73',
				'date'     => '2026-09-28',
				'title'    => __( 'OTP: çerçevede dönen border (çiçek kaldırıldı)', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Çiçek spinner kaldırıldı. Kutular yuvarlatılmış kaldı; doğrulamada çerçevede dönen gradient border.', 'hub-entegrasyon' ),
							__( 'Doğru → yeşil tik, yanlış → kırmızı çarpı.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.72',
				'date'     => '2026-09-28',
				'title'    => __( 'OTP: dönen çember → tik / çarpı animasyonu', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( '6 hane dolunca kutular çembere dönüşüp döner; doğruysa yeşil tik, yanlışsa kırmızı çarpı.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.71',
				'date'     => '2026-09-28',
				'title'    => __( 'OTP UI: oval kutular, soft gölge, tam ortalama', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Geliştirildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kod kutuları tamamen oval (kapsül); ağır mavi gölgeler kaldırıldı.', 'hub-entegrasyon' ),
							__( 'OTP ekranı dikey/yatay tam ortalanıyor; kart soft blur + hafif gölge.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.70',
				'date'     => '2026-09-28',
				'title'    => __( 'OTP giriş ekranı premium tasarım', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Geliştirildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'OTP kartı: soft gradient arka plan, kalkan rozet, marka adı, soft glow haneler.', 'hub-entegrasyon' ),
							__( 'Maskeli e-posta/telefon, «Bu cihazı 14 gün hatırla», doğrula butonu, geri sayımlı yeniden gönder.', 'hub-entegrasyon' ),
							__( 'Farklı hesapla giriş ve kod geçerlilik süresi metni eklendi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.69',
				'date'     => '2026-09-28',
				'title'    => __( 'WebifySMTP test maili', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'WebifySMTP ayarlarına test e-posta alanı eklendi.', 'hub-entegrasyon' ),
							__( '«SMTP test gönder»: önce sunucu girişi, sonra yazılan adrese kısa test maili.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.68',
				'date'     => '2026-09-28',
				'title'    => __( 'Kart toggle kaydı düzeltildi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Entegrasyon aç/kapa anahtarı artık sunucuya doğru kaydediliyor; yenilemede kapalı kalma sorunu giderildi.', 'hub-entegrasyon' ),
							__( 'Çift tıklama dinleyicisi kaldırıldı; toast sunucunun gerçek durumuna göre gösteriliyor.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.67',
				'date'     => '2026-09-28',
				'title'    => __( 'OTP giriş ekranı yenilendi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Geliştirildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'OTP adımı ayrı light panel: 6 kutu, primary vurgu, otomatik doğrulama.', 'hub-entegrasyon' ),
							__( 'Başarı ekranı (✓) sonrası yönlendirme; kod tekrar gönder linki.', 'hub-entegrasyon' ),
							__( 'AJAX ile doğrulama — şifreyi ikinci kez girmeye gerek yok.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.66',
				'date'     => '2026-09-28',
				'title'    => __( 'Webify OTP Giriş modülü', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify OTP Giriş: şifreden sonra 6 haneli doğrulama kodu (WordPress + WooCommerce Hesabım).', 'hub-entegrasyon' ),
							__( 'SMS ve e-posta kanalları ayrı toggle ile açılıp kapanır.', 'hub-entegrasyon' ),
							__( 'SMS: Netgsm OTP API öncelikli; yoksa aktif SMS sağlayıcısı kullanılır.', 'hub-entegrasyon' ),
							__( 'E-posta: wp_mail üzerinden SMTP / Mailjet / SendGrid / Mailgun / Brevo / SES.', 'hub-entegrasyon' ),
							__( 'Kod tekrar gönder, süre (dakika), yönetici OTP atlama ve 5 hatalı deneme limiti.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.65',
				'date'     => '2026-09-27',
				'title'    => __( 'Webify Analitik & Doğrulama modülü', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify Analitik & Doğrulama modülü: GA4, GTM, Search Console, Clarity, Yandex, Meta Pixel tek panelden.', 'hub-entegrasyon' ),
							__( 'Özel head ve footer kod alanları: herhangi bir üçüncü parti script eklenebilir.', 'hub-entegrasyon' ),
							__( 'Doğrulama kodlarında akıllı çıkarım: meta tag veya sadece kod yapıştırılabilir.', 'hub-entegrasyon' ),
							__( 'Admin kullanıcılarda gizle toggle: yönetici ziyaretleri veriye dahil edilmez.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.64',
				'date'     => '2026-09-27',
				'title'    => __( 'Webify Özel İndirim iyileştirmeleri, Ek Ürün fiyat override, Fiyat Ayarlama modülü', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify Fiyat Ayarlama modülü: kategori bazlı toplu fiyat artırma/düşürme. Yüzde veya TL, yuvarlama, geri alma destekli.', 'hub-entegrasyon' ),
							__( 'Ek Ürün: ürün arama (Select2), ürün sayfası + sepet sayfası gösterimi, AJAX sepete ekleme.', 'hub-entegrasyon' ),
							__( 'Ek Ürün: fiyat geçersiz kılma artık sepet, mini sepet ve ödemede de uygulanıyor.', 'hub-entegrasyon' ),
							__( 'Admin panel: alan açıklamaları (desc) desteği, çiçekçi ayarlarına detaylı açıklamalar.', 'hub-entegrasyon' ),
							__( 'Webify Özel İndirim: indirimli ürünlerde uygula toggle, indirimli fiyattan hesaplama.', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Ek Ürün fiyat override: set_price + set_sale_price + set_regular_price üçü birden uygulanıyor.', 'hub-entegrasyon' ),
							__( 'Ek Ürün: session restore ile sayfa yenilemelerinde fiyat korunuyor.', 'hub-entegrasyon' ),
							__( 'Ek Ürün kartı: boş fields sorunu düzeltildi (link tipi alan eklendi).', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.63',
				'date'     => '2026-09-27',
				'title'    => __( 'Çiçekçi gelişmiş teslimat + Ek Ürün Satışı modülü', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni — Çiçekçi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kapalı günler tanımlama (tatil, özel günler). Admin panelden YYYY-AA-GG formatında girilir.', 'hub-entegrasyon' ),
							__( 'Saat aralığı başına kapasite sınırı. Dolan slotlar "Dolu" olarak gösterilir.', 'hub-entegrasyon' ),
							__( 'Aynı gün teslimat cutoff saati. Cutoff sonrası bugün seçilemez.', 'hub-entegrasyon' ),
							__( 'Minimum sipariş süresi (gün). Ör: 2 gün önceden sipariş zorunlu.', 'hub-entegrasyon' ),
							__( 'Bölge seçilince teslimat ücreti badge gösterimi (Ücretsiz / +XX TL).', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Yeni — Ek Ürün Satışı', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify Ek Ürün Satışı modülü eklendi. Ürün sayfasında seçilebilir ek ürün kartları.', 'hub-entegrasyon' ),
							__( 'Admin ürün düzenlemede metabox ile ek ürün tanımlama (ürün ID, özel etiket, fiyat geçersiz kılma).', 'hub-entegrasyon' ),
							__( 'Sabit fiyat veya ücretsiz ek ürün desteği. Sepete ana ürünle birlikte eklenir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.62',
				'date'     => '2026-09-27',
				'title'    => __( 'Webify Özel İndirim modülü eklendi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kategori ve ürün bazlı yüzde veya sabit indirim/arttırım kuralları (Webify Özel İndirim).', 'hub-entegrasyon' ),
							__( 'Birden fazla kural arasında en yüksek tasarruf otomatik seçilir.', 'hub-entegrasyon' ),
							__( 'Ürün listesi ve detayda üzeri çizili eski fiyat görünür.', 'hub-entegrasyon' ),
							__( 'Admin kural yönetimi sayfası: kategori seçici, ürün ID, %, TL desteği.', 'hub-entegrasyon' ),
							__( 'Entegrasyon panelinde "link" tipi alan desteği eklendi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.61',
				'date'     => '2026-09-27',
				'title'    => __( 'Kargo modülü: takip, iptal, dinamik fiyat ve otomatik tamamlama', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Yeni', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Yurtiçi Kargo track() ve cancel() API metotları eklendi (queryShipment / cancelShipment).', 'hub-entegrasyon' ),
							__( 'Aras Kargo track() ve cancel() API metotları eklendi (GetQueryJSON / CancelDispatch).', 'hub-entegrasyon' ),
							__( 'PTT Kargo track() metodu eklendi (gonderiSorgula WSDL).', 'hub-entegrasyon' ),
							__( 'İl bazlı, desi bazlı ve karma dinamik kargo fiyatlandırma sistemi eklendi (7 taşıyıcı).', 'hub-entegrasyon' ),
							__( 'Sipariş ücretsiz kargo eşiği (free_above) desteği eklendi.', 'hub-entegrasyon' ),
							__( 'Kargo teslim edildiğinde siparişi otomatik tamamla toggle (auto_complete_on_delivered).', 'hub-entegrasyon' ),
							__( 'Admin sipariş detayında kargo takip butonu eklendi.', 'hub-entegrasyon' ),
							__( 'Müşteri sipariş sayfasında "Kargonuzu Takip Edin" butonu eklendi.', 'hub-entegrasyon' ),
							__( 'Sipariş e-postalarına kargo takip linki eklendi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.60',
				'date'     => '2026-09-27',
				'title'    => __( 'Çiçekçi widget tamamen yeniden yazıldı', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Tarih ve saat artık tarayıcı saatine göre hesaplanıyor, sayfa önbelleği sorunu giderildi.', 'hub-entegrasyon' ),
							__( 'Gün kutularındaki yazılara tıklanınca seçilmeme hatası düzeltildi.', 'hub-entegrasyon' ),
							__( 'Takvim artık anında açılıyor (özel dropdown panel, tarayıcı date-picker bağımlılığı kaldırıldı).', 'hub-entegrasyon' ),
							__( 'Geçmiş saatler pasif ve tıklanamaz (pointer-events: none).', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.59',
				'date'     => '2026-12-01',
				'title'    => __( 'Çiçekçi teslimat yenilendi ve Havale/EFT düzeltmesi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Havale/EFT indirimi ödeme ekranında seçilince uygulanır, sepette görünmez.', 'hub-entegrasyon' ),
							__( 'Havale/EFT seçeneğinin yanında paneldeki oran yeşil yazıyla görünür.', 'hub-entegrasyon' ),
							__( 'Çiçekçi il ve ilçe listesi ürün ekranında yalnızca o ürüne eklenen bölgeleri gösterir.', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Değişti', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Çiçekçi ürün ekranı STS tarzında: Bugün, Yarın, Takvim kutuları ve saat butonları.', 'hub-entegrasyon' ),
							__( 'Panelde teslimat günleri ve saatleri ayrı başlıklarla checkbox ile seçilir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.58',
				'date'     => '2026-11-28',
				'title'    => __( 'Havale/EFT indirimi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Havale/EFT İndirim kartı Özel entegrasyonlara eklendi.', 'hub-entegrasyon' ),
							__( 'WooCommerce Havale/EFT seçilince TL veya yüzde indirim uygulanır.', 'hub-entegrasyon' ),
							__( 'İndirim yalnızca ödeme ekranında, Havale/EFT seçilince görünür.', 'hub-entegrasyon' ),
							__( 'Havale/EFT seçeneğinin yanında paneldeki oran yazar.', 'hub-entegrasyon' ),
							__( 'Çiçekçi ürün ekranı STS tarzında: Bugün, Yarın, Takvim kutuları ve saat butonları.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.57',
				'date'     => '2026-11-25',
				'title'    => __( 'Çiçekçi teslimat', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Özel entegrasyonlar bölümü açıldı. WebifySMTP bu bölüme alındı.', 'hub-entegrasyon' ),
							__( 'Çiçekçi Özel Entegrasyon eklendi. Üründe il, ilçe, gün ve saat seçilir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.56',
				'date'     => '2026-11-22',
				'title'    => __( 'WebifySMTP', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'WebifySMTP kartı eklendi.', 'hub-entegrasyon' ),
							__( 'Kart açıkken site postaları yazılan SMTP sunucusundan gider.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.55',
				'date'     => '2026-11-19',
				'title'    => __( 'Amazon SES', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Amazon SES kartı Mesajlar bölümüne eklendi.', 'hub-entegrasyon' ),
							__( 'Site postası ve pazarlama maili SES API v2 ile gider. Her alıcı ayrı iletidir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.54',
				'date'     => '2026-11-16',
				'title'    => __( 'Mutlucell', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Mutlucell kartı Mesajlar bölümüne eklendi.', 'hub-entegrasyon' ),
							__( 'Sipariş SMS’i ve pazarlama toplu SMS’i XML kapısından gider.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.53',
				'date'     => '2026-11-13',
				'title'    => __( 'BulkSMS', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'BulkSMS kartı Mesajlar bölümüne eklendi.', 'hub-entegrasyon' ),
							__( 'Sipariş SMS’i ve pazarlama toplu SMS’i JSON API ile gider.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.52',
				'date'     => '2026-11-10',
				'title'    => __( 'Brevo', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Brevo kartı SMS kategorisine eklendi.', 'hub-entegrasyon' ),
							__( 'Site postası ve pazarlama maili transactional API ile gider. Her alıcı ayrı iletidir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.51',
				'date'     => '2026-11-07',
				'title'    => __( 'Mailgun', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Mailgun kartı SMS kategorisine eklendi.', 'hub-entegrasyon' ),
							__( 'Site postası ve pazarlama maili Messages API ile gider. Her alıcı ayrı iletidir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.50',
				'date'     => '2026-11-04',
				'title'    => __( 'SendGrid', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Twilio SendGrid kartı SMS kategorisine eklendi.', 'hub-entegrasyon' ),
							__( 'Site postası ve pazarlama maili Mail Send ile gider. Her alıcı ayrı zarftadır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.49',
				'date'     => '2026-11-01',
				'title'    => __( 'Mailjet', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Mailjet kartı SMS kategorisine eklendi. Site postaları Send API ile gider.', 'hub-entegrasyon' ),
							__( 'Pazarlama ekranından kuponlu toplu mail gönderilir. Her alıcı ayrı iletidir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.48',
				'date'     => '2026-10-29',
				'title'    => __( 'Telegram', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Telegram botu SMS kategorisine eklendi.', 'hub-entegrasyon' ),
							__( 'Sipariş bildirimi bağlı müşteriye, yöneticilere ve yönetici grubuna gider.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.47',
				'date'     => '2026-10-26',
				'title'    => __( 'Pazarlama', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Pazarlama menüsü eklendi.', 'hub-entegrasyon' ),
							__( 'Açık SMS kartıyla müşteri numaralarına toplu SMS gider. Ticari gönderim İYS filtresini kullanır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.46',
				'date'     => '2026-10-23',
				'title'    => __( 'VatanSMS ve Verimor', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'VatanSMS ve Verimor, SMS kategorisine eklendi.', 'hub-entegrasyon' ),
							__( 'Netgsm, VatanSMS ve Verimor sipariş alındı, kargo ve tamamlandı SMS’ini aynı şekilde gönderir.', 'hub-entegrasyon' ),
							__( 'Verimor WhatsApp, onaylı utility şablonuyla aynı sipariş olaylarında gider.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.45',
				'date'     => '2026-10-20',
				'title'    => __( 'Netgsm', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Netgsm, SMS kategorisinde ayrı kart oldu.', 'hub-entegrasyon' ),
							__( 'Sipariş SMS’i, OTP SMS ve WhatsApp doğrulama kodu aynı API alt kullanıcısıyla gider.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.44',
				'date'     => '2026-10-17',
				'title'    => __( 'Shopier POS', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Shopier ödeme modülü ayrı bir sanal POS kartı olarak eklendi.', 'hub-entegrasyon' ),
							__( 'Kart Shopier sayfasında alınır. Mağaza API kartından bağımsızdır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.43',
				'date'     => '2026-10-14',
				'title'    => __( 'Shopier', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Shopier: ürün açılışı, stok ve fiyat, kategori eşlemesi.', 'hub-entegrasyon' ),
							__( 'Ödenmiş sipariş mağazaya alınır. Takip numarası Shopier gönderisini kapatır.', 'hub-entegrasyon' ),
							__( 'Https sitede sipariş, adres ve iade webhook’u bağlanır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.42',
				'date'     => '2026-10-11',
				'title'    => __( 'Navlungo ve GİB menüsü', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Navlungo: çoklu taşıyıcı, gönderi, PDF barkod, takip ve iptal.', 'hub-entegrasyon' ),
							__( 'GİB menüsü bekleyen taslakları listeler. SMS kodu oradan da keser.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.41',
				'date'     => '2026-10-08',
				'title'    => __( 'GİB SMS imza', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'GİB e-Arşiv taslağı açılınca portal telefonuna SMS gider.', 'hub-entegrasyon' ),
							__( 'Kod sipariş kutusuna yazılınca fatura kesilir. Test hesabında SMS çalışmaz.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.40',
				'date'     => '2026-10-05',
				'title'    => __( 'Geliver', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Geliver kargo kartı açıldı. Gönderi, teklif kabulü, PDF etiket, takip ve iptal aynı sipariş akışındadır.', 'hub-entegrasyon' ),
							__( 'Taşıyıcı kodu boşsa en ucuz veya en hızlı teklif gider. Kod doluysa o hizmet satın alınır.', 'hub-entegrasyon' ),
							__( 'Test ortamı gönderiyi test olarak açar. Takip numarası oluşunca siparişe yazılır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version'  => '1.0.39',
				'date'     => '2026-10-02',
				'title'    => __( 'Pazaryeri ürün', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'WooCommerce ürün ekranında, Katalog eşleşmesine göre Trendyol, Hepsiburada, Çiçeksepeti, n11 ve idefix zorunlu alanları sorulur.', 'hub-entegrasyon' ),
							__( 'Tamam olan kanala ürün açılır. Görev ve onay sonucu kutu durumuna yazılır.', 'hub-entegrasyon' ),
							__( 'İçerik güncellemesi Trendyol, n11 ve Çiçeksepeti için açılır. idefix içeriği API ile değişmez. Fiyat ve stok mevcut kuyrukta kalır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.38',
				'date'    => '2026-09-29',
				'title'   => __( 'idefix', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'idefix sevkiyatı aynı sipariş masasına alınır. Fatura, açık fatura kartından kesilir.', 'hub-entegrasyon' ),
							__( 'Stok kodu barkod kabul edilir. Stok ve fiyat onaylı ürüne gider.', 'hub-entegrasyon' ),
							__( 'HTTPS fatura bağlantısı sevkiyata yazılır. Fatura numarası varsa faturalandı bildirilir.', 'hub-entegrasyon' ),
							__( 'Katalog menüsünden idefix kategori ağacı çekilir. WooCommerce kategorisi en alt kategoriyle eşleştirilir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.37',
				'date'    => '2026-09-26',
				'title'   => __( 'Katalog', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Katalog menüsü açıldı. WooCommerce kategorisi, pazaryerinin en alt kategorisiyle eşleştirilir.', 'hub-entegrasyon' ),
							__( 'Trendyol, Hepsiburada, Çiçeksepeti ve n11 kategori ağacı, kart açıkken çekilir. Üst kategori seçilmez.', 'hub-entegrasyon' ),
							__( 'Ürün gönderme sonraki adımdır. Amazon kategori kimliği kullanmaz.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.36',
				'date'    => '2026-09-21',
				'title'   => __( 'n11', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'n11 satıcı paketi sipariş masasına alınır. Fatura, açık fatura kartından kesilir.', 'hub-entegrasyon' ),
							__( 'Stok koduyla fiyat ve stok gider. Yeni paket hazırlanıyor yapılır. n11 deposunun satırı alınmaz.', 'hub-entegrasyon' ),
							__( 'Fatura bağlantısı https olmalı ve pdf, png veya jpeg ile bitmelidir. e-İhracat paketine link yazılmaz.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.35',
				'date'    => '2026-09-18',
				'title'   => __( 'Amazon Türkiye', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Amazon Türkiye siparişi aynı sipariş masasına alınır. Fatura, açık fatura kartından kesilir.', 'hub-entegrasyon' ),
							__( 'Stok kodu satıcı SKU’suyla stok ve fiyat gider. Amazon’un gönderdiği sipariş stoktan düşülmez.', 'hub-entegrasyon' ),
							__( 'Fatura, KolayBi, Uyumsoft veya Paraşüt PDF’i olarak yüklenir. Satıcı kargosunun takip numarası yazılır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.34',
				'date'    => '2026-09-10',
				'title'   => __( 'Craftgate', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Craftgate ortak ödeme sayfası eklendi. Kart Craftgate sayfasında alınır.', 'hub-entegrasyon' ),
							__( 'Ödeme sonucu Craftgate’ten tekrar okunur. Tam iade ve kalem iadesi yapılır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.33',
				'date'    => '2026-09-06',
				'title'   => __( 'Wise', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Wise kart tahsilatı değildir. Hesap bilgisi ve sipariş referansı gösterilir, sipariş beklemeye alınır.', 'hub-entegrasyon' ),
							__( 'Gelen transfer imzayla doğrulanır. Referans, tutar ve para birimi uyuşursa sipariş tamamlanır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.32',
				'date'    => '2026-08-31',
				'title'   => __( 'Moka United', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Moka United ortak ödeme sayfası eklendi. Kart Moka sayfasında alınır.', 'hub-entegrasyon' ),
							__( 'Dönüş imzası doğrulanır. Aynı gün saat 22:00’ye kadar tam iptal, sonrasında iade yapılır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.31',
				'date'    => '2026-08-28',
				'title'   => __( 'İş Bankası, TEB, Türkiye Finans ve Ziraat Bankası', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Dört bankanın ortak ödeme sayfası eklendi. Kart bankada alınır.', 'hub-entegrasyon' ),
							__( 'Dönüş imzası doğrulanır. Aynı gün tam iptal, sonraki günlerde iade yapılır.', 'hub-entegrasyon' ),
							__( 'ZiraatPay kartı ayrı durur.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.30',
				'date'    => '2026-08-21',
				'title'   => __( 'Yapı Kredi Posnet', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Yapı Kredi Posnet: ortak ödeme sayfası, 3D Secure, tutar imzası, aynı gün iptal ve iade.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.29',
				'date'    => '2026-08-17',
				'title'   => __( 'Uyumsoft fatura', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Uyumsoft: siparişten e-Fatura veya e-Arşiv, mükellef sorgusu, fatura numarası ve panele kaydedilen PDF.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.28',
				'date'    => '2026-08-12',
				'title'   => __( 'KolayBi fatura', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'KolayBi: sipariş faturası, GİB gönderimi, fatura numarası ve panele kaydedilen PDF. e-Arşiv iptali.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.27',
				'date'    => '2026-08-04',
				'title'   => __( 'DİA fatura', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'DİA: cari kart, stok veya hizmet satırı, e-Arşiv veya e-Fatura ve iptal. Siparişler sayfasından kesilir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.26',
				'date'    => '2026-08-01',
				'title'   => __( 'Çiçeksepeti ve pazaryeri faturaları', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Çiçeksepeti: stok kodu, stok, fiyat, sipariş ve fatura bağlantısı.', 'hub-entegrasyon' ),
							__( 'Trendyol E-Faturam ve Hepsiburada e-Faturam ayrı fatura kartı. Siparişler sayfasından kesilebilir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.25',
				'date'    => '2026-07-28',
				'title'   => __( 'Pazaryeri sipariş ekranı', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Siparişler sayfası: mağaza, Trendyol, Hepsiburada ve Çiçeksepeti ayrı listelenir. Fatura, açık fatura kartından kesilir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.24',
				'date'    => '2026-07-22',
				'title'   => __( 'Hepsiburada pazaryeri', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Hepsiburada: stok ve fiyat, sipariş içeri alma, fatura bağlantısı.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.23',
				'date'    => '2026-07-17',
				'title'   => __( 'Kullanım rehberi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Her entegrasyon kartında Kullanım ve Bilgiler: ne yapılır ve nasıl kullanılır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.22',
				'date'    => '2026-07-14',
				'title'   => __( 'Trendyol Türkiye', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Trendyol Türkiye pazaryeri: barkod stok ve fiyat, sipariş içeri alma, fatura bağlantısı.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.21',
				'date'    => '2026-07-07',
				'title'   => __( 'BirFatura e-belge', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'BirFatura: satış faturası e-Fatura veya e-Arşiv, durum, PDF bağlantısı ve iptal.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.20',
				'date'    => '2026-07-03',
				'title'   => __( 'Paraşüt e-belge', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Paraşüt: satış faturası, tahsilat, e-Fatura veya e-Arşiv ve PDF’in müşteriye gönderilmesi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.19',
				'date'    => '2026-06-25',
				'title'   => __( 'BizimHesap fatura', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'BizimHesap satış faturası ve belge bağlantısının müşteriye e-posta ile iletilmesi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.18',
				'date'    => '2026-06-22',
				'title'   => __( 'Kolay Gelsin, Sürat, HepsiJET', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kolay Gelsin, Sürat Kargo ve HepsiJET: gönderi, etiket, takip ve iptal. Dış kargo kütüphanesi yok.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.17',
				'date'    => '2026-06-17',
				'title'   => __( 'DHL eCommerce', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Türkiye içi DHL eCommerce (MNG): gönderi, ZPL etiket, takip ve checkout kargo yöntemi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.16',
				'date'    => '2026-06-11',
				'title'   => __( 'PayTR Direkt API', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'PayTR ödeme modeli: iFrame (3D Host), Direkt API (3D Pay) ve Direkt API (NonSecure). Kart formu PayTR’ye post edilir.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.15',
				'date'    => '2026-06-07',
				'title'   => __( 'iyzico, PayTR, Tosla, Garanti, Vakıf Katılım', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'iyzico Checkout Form, PayTR iframe, Tosla 3D Host, Garanti ortak ödeme ve Vakıf Katılım ortak ödeme. Kart banka sayfasında; iptal ve iade panelden.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.14',
				'date'    => '2026-06-04',
				'title'   => __( 'Akbank Sanal POS', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Akbank 3D Pay Hosting, hash doğrulama, işlem sorgulama ve iade/iptal.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.13',
				'date'    => '2026-05-27',
				'title'   => __( 'ZiraatPay', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'ZiraatPay sanal POS: Direct POST 3D, ortak ödeme sayfası (HPP), taksit, iade ve hash doğrulama.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.11',
				'date'    => '2026-05-22',
				'title'   => __( 'Kuveyt Türk KTPay', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Kuveyt Türk sanal POS: 3D / non-3D, onus taksit ve hosting paneli ödeme formu.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.10',
				'date'    => '2026-05-18',
				'title'   => __( 'Bildirim katmanı', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Başarı / hata bildirimleri ayar çekmecesinin üstünde görünüyor.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.9',
				'date'    => '2026-05-11',
				'title'   => __( 'GİB e-Arşiv Portal', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'mlevent/fatura ile aynı GİB e-Arşiv Portal API: giriş, taslak fatura (EARSIV_PORTAL_FATURA_OLUSTUR).', 'hub-entegrasyon' ),
							__( 'Sipariş metaboxundan taslak oluşturma ve isteğe bağlı otomatik kesim. SMS imzası GİB’de kalır.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.8',
				'date'    => '2026-05-08',
				'title'   => __( 'QNB E-Solution (Dijital Köprü)', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Değişti', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Fatura kartı genel e-Arşiv değil; QNB E-Solution (Dijital Köprü) olarak ayrıldı.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.7',
				'date'    => '2026-05-02',
				'title'   => __( 'QNB eSolutions (Dijital Köprü)', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'QNB eSolutions connector: efaturaKullaniciBilgisi, belgeGonderExt, gidenBelgeDurumSorgulaExt, gelen/giden indirme.', 'hub-entegrasyon' ),
							__( 'Alıcı mükellef değilse veya kayıt tarihinden önceyse e-Arşiv faturaOlustur.', 'hub-entegrasyon' ),
							__( 'Siparişten UBL-TR fatura, otomatik kesim ve durum cron’u (Alındı / hata / işlendi / ulastiMi).', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.6',
				'date'    => '2026-04-28',
				'title'   => __( 'Ayar alanları ve API hizası', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Ayar alanlarına girintili çerçeve verildi; çekmece body’de olduğu için kenarlık rengi kayboluyordu.', 'hub-entegrasyon' ),
							__( 'VakıfBank MPI alan adları örnek koddaki SuccessUrl / SessionInfo ile hizalandı.', 'hub-entegrasyon' ),
							__( 'Yurtiçi ShippingOrderVO alanları (cityName, townName ve WSDL boş alanları) mevcut eklentiyle eşleştirildi.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.5',
				'date'    => '2026-04-23',
				'title'   => __( 'Ayarlar tekrar açılışı', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Ayarlar kapatıldıktan sonra yeni bir entegrasyonun paneli açılmıyordu; kapatma artık modal katmanını kilitli bırakmıyor.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.4',
				'date'    => '2026-04-15',
				'title'   => __( 'Ayarlar paneli (kesin açılış)', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Ayarlar artık native dialog + doğrudan onclick ile açılıyor; WordPress admin grid/overflow/z-index paneli gizleyemiyor.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.3',
				'date'    => '2026-04-12',
				'title'   => __( 'Ayarlar paneli', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Ayarlar tıklanınca çekmece WordPress admin grid/overflow yüzünden görünmüyordu; panel artık body üzerine açılıyor.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.2',
				'date'    => '2026-04-08',
				'title'   => __( 'Ayarlar çekmecesi', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Düzeltildi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Ayarlar butonu çekmeceyi açmıyordu; WordPress admin CSS kardeş öğeleri gizliyordu.', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.1',
				'date'    => '2026-04-02',
				'title'   => __( 'Logolar', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Değişti', 'hub-entegrasyon' ),
						'items' => array(
							__( 'admin/assets/logos klasöründeki 512×512 PNG/JPG logolar panel kartlarında, ayar çekmecesinde ve ödeme ikonunda küçültülerek kullanılıyor.', 'hub-entegrasyon' ),
							__( 'Raster logo varsa SVG yer tutucunun yerine o gösterilir (qnb.jpg, vakifbank.jpg, yurtici.jpg, ptt.jpg, aras.jpg).', 'hub-entegrasyon' ),
						),
					),
				),
			),
			array(
				'version' => '1.0.0',
				'date'    => '2026-03-28',
				'title'   => __( 'İlk sürüm', 'hub-entegrasyon' ),
				'sections' => array(
					array(
						'label' => __( 'Eklendi', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Webify Entegrasyon Merkezi: WooCommerce için tek panelden ödeme, kargo ve fatura yönetimi.', 'hub-entegrasyon' ),
							__( 'Hosting paneli tarzı yönetim ekranı: kenar menü, kartlar, anahtar, ayar çekmecesi, arama ve bildirimler.', 'hub-entegrasyon' ),
							__( 'QNB PayFor 3D Host sanal POS ödeme geçidi.', 'hub-entegrasyon' ),
							__( 'VakıfBank 3D GET724 MPI + VPOS 724 ödeme geçidi.', 'hub-entegrasyon' ),
							__( 'Yurtiçi Kargo V3 SOAP gönderi oluşturma, otomatik tetik ve takip altyapısı.', 'hub-entegrasyon' ),
							__( 'PTT Kargo SOAP (kabulEkle2) gönderi ve barkod yönetimi.', 'hub-entegrasyon' ),
							__( 'Aras Kargo SetOrder SOAP sevkiyat entegrasyonu.', 'hub-entegrasyon' ),
							__( 'Fatura yer tutucuları: e-Fatura / e-Arşiv, Paraşüt, Logo (yakında).', 'hub-entegrasyon' ),
							__( 'Entegrasyonları tek tıkla aç/kapa; ayarlar REST ile kaydedilir.', 'hub-entegrasyon' ),
							__( 'Bağlantı testi, sipariş meta kutusu ve “Kargo oluştur” işlemi.', 'hub-entegrasyon' ),
							__( 'Sipariş durumu değişince otomatik kargo oluşturma.', 'hub-entegrasyon' ),
							__( 'Aktivite kayıtları ve WooCommerce HPOS uyumu.', 'hub-entegrasyon' ),
							__( 'Marka logoları ve genişletilebilir entegrasyon kayıt defteri.', 'hub-entegrasyon' ),
							__( 'Panelde Changelog sekmesi; sürüm notları tek kaynaktan yönetilir.', 'hub-entegrasyon' ),
						),
					),
					array(
						'label' => __( 'Yapımcı', 'hub-entegrasyon' ),
						'items' => array(
							__( 'Eklenti yapımcısı: Webify — https://webify.com.tr', 'hub-entegrasyon' ),
						),
					),
				),
			),
		);
	}
}
