# Changelog

Bu projedeki önemli değişiklikler bu dosyada tutulur.

Biçim [Keep a Changelog 1.1.0](https://keepachangelog.com/tr-TR/1.1.0/) kurallarını, sürüm numaraları [Semantic Versioning](https://semver.org/lang/tr/) kurallarını izler.

## [Unreleased]

## [2.0.0] - 2026-12-03

### Eklendi

- Tanıtım sayfasına ve eklenti bilgilerine yapımcı webify.com.tr ve ürün sayfası bağlantısı.

### Değişti

- **Kırıcı değişiklik:** En düşük PHP sürümü 7.4 yerine 8.2 oldu. Daha eski PHP’de eklenti çalışmaz ve yönetim ekranında uyarı gösterir.
- Eklentinin adı «Entegrasyon Merkezi» yerine «Webify Hub» oldu. Klasör adı ve kayıtlı ayarlar aynı kaldı.
- Panelde, WordPress menüsünde ve tanıtım sayfasında Webify’ın W logosu kullanılıyor.

### Güvenlik

- CVE-2024-4577 (Windows üzerinde PHP-CGI) açığından etkilenebilecek sunucularda yöneticiye uyarı gösterilir.
- Fatura servisinden gelen dosya PDF değilse veya PHP kodu içeriyorsa kaydedilmez.
- Passkey kütüphanesinde veri okunurken nesne oluşturulması engellendi.

## [1.1.0] - 2026-12-03

### Kaldırıldı

- Lisans sistemi tamamen kaldırıldı. Eklenti anahtar istemeden çalışır; güncellemede eski lisans kayıtları silinir.
- Koda gömülü ortak Akbank test hesabı kaldırıldı. Akbank kartı kapalıysa sitedeki kopyası da silinir.

### Güvenlik

- Ödeme dönüşleri sıkılaştırıldı: imza, tutar, para birimi ve sipariş eşleşmesi doğrulanmadan sipariş ödenmiş sayılmaz. Eksik ayarlı ödeme yöntemi ödeme sayfasında görünmez.
- VakıfBank kart bilgisi artık sipariş kaydına yazılmaz; şifreli ve en çok 15 dakika tutulur. Eski kayıtlar güncellemede silinir.
- Fatura PDF dosyaları tahmin edilemeyen adlarla saklanır; eski dosyalar taşınır.
- Shopier bildirimleri anahtarsız kabul edilmez. Güncellemeden sonra Shopier kartında «Bağlantıyı dene» ile bildirimler yenilenmelidir.
- Telegram yönetici grubu yalnızca yöneticinin imzalı komutuyla değişir.
- SMS ile giriş, Passkey, Captcha, SSL yönlendirme ve form gönderimleri sıkılaştırıldı. Netgsm sipariş notuna SMS kodu yazılmaz.
- Ek ürün özel fiyatı sunucuda yeniden doğrulanır.

### Değişti

- GitHub tanıtım sayfası (README) logolar, ekran görüntüleri ve özellik tablolarıyla yeniden düzenlendi.
- Kapıda ödemeli siparişlerde tahsilat bilgisi gönderilemediği için Navlungo dışındaki firmalarda otomatik ve elle kargo kaydı engellenir.
- Türk lirası dışındaki ve tutarı sıfır olan siparişlere fatura kesilmez.
- Teslimat günü kuralları (kapalı gün, hazırlık süresi, son saat, kapasite) çiçekçi modülünde sunucuda da denetlenir.
- Eklenti silinince ayarları, zamanlanmış görevleri ve tabloları da temizlenir.

### Düzeltildi

- Panelde «Webify Fiyat Ayarlama» kartının açılmayan logosu.
- Kargo ve fatura isteklerinde il ile ilçenin yer değiştirmesi.
- Aras, PTT ve Yurtiçi istek yapıları ve yanıt denetimleri; PTT ve Yurtiçi takibi.
- HepsiJET barkod çakışması; iptal veya iade edilen kargonun siparişi tamamlandı yapması.
- Faturada ek ücretler, negatif ücretler, kupon ve KDV hesapları; aynı siparişe iki fatura kesilmesi.
- Aynı pazaryeri siparişinin iki kez aktarılması, kuyruktan ürün kaybı, Amazon FBA siparişinde stok düşümü.
- Brevo, Mailgun, SendGrid, Mailjet ve SES gönderimlerinde HTML, Cc ve Bcc başlıkları.
- Bir entegrasyondaki hatanın zamanlanmış görevdeki diğer entegrasyonları durdurması.
- Fiyat ayarlama ve indirimin ürünü sıfır veya eksi fiyata düşürmesi.

## [1.0.87] - 2026-09-28

### Değişti

- WP menüde Formlar altına «Gelen Formlar» eklendi (gelen kutusu).

## [1.0.86] - 2026-09-28

### Eklendi

- Panelde Form Gelen Kutusu: gönderimleri listele, detay görüntüle, sil.

## [1.0.85] - 2026-09-28

### Eklendi

- Entegrasyon panelinde Formlar sekmesi: form listesi + son gönderimler.
- Form kaydı ve gönderimler Kayıtlar’a da düşer.

## [1.0.84] - 2026-09-28

### Düzeltildi

- Alan genişliği %50/%33 artık alta kaymadan yan yana dizilir (flex gap hatası giderildi).

## [1.0.83] - 2026-09-28

### Değişti

- «Yeni form» önce form adı ister; isimsiz form oluşturulamaz.

## [1.0.82] - 2026-09-28

### Değişti

- Sol menü: Kurulum / Alanlar / Ayarlar; Alan ekle + Alan seçenekleri sekmeleri.
- Canlı önizleme tuvali; alan genişliği %33 / %50 / %100.

## [1.0.81] - 2026-09-28

### Eklendi

- Webify Formlar: WPForms benzeri çoklu form oluşturucu.
- Shortcode [hub_form id="…"], e-posta bildirimi, gönderim kaydı, isteğe bağlı Captcha.
- Alan tipleri: metin, e-posta, tel, textarea, select, radio, checkbox, tarih, gizli…

## [1.0.80] - 2026-09-28

### Eklendi

- Webify SSL: HTTP → HTTPS 301/302 yönlendirme (Really Simple SSL benzeri).
- Mixed content düzeltme, WP URL HTTPS filtreleri, wp-admin / giriş, HSTS, hariç yollar.
- Cloudflare / proxy SSL algılama (X-Forwarded-Proto, CF-Visitor).

## [1.0.79] - 2026-09-28

### Eklendi

- Webify Captcha: Cloudflare Turnstile, Google reCAPTCHA v2/v3, hCaptcha.
- Kullanım yerleri ayrı toggle: WP giriş/kayıt, şifremi unuttum, şifre sıfırlama, yorum, Woo giriş/kayıt/ödeme.
- Özel formlar için hub_captcha_render / hub_captcha_verify kancaları.

## [1.0.77] - 2026-09-28

### Eklendi

- Webify Passkey kartı: parmak izi, yüz, cihaz PIN’i, Windows Hello, güvenlik anahtarı.
- Şifresiz giriş butonu ve şifreden sonra ek Passkey doğrulama.
- Kullanıcı profilinden passkey ekleme / silme.

## [1.0.76] - 2026-09-28

### Değişti

- Kart gölgesi yumuşatıldı; mor/mavi hale kaldırıldı.
- Başarı: yeşil daire + temiz SVG tik (kalkan ikonu kaldırıldı).

## [1.0.74] - 2026-09-28

### Düzeltildi

- OTP haneleri: WP login stilleriyle bozulan köşe radius’u düzeltildi; tek tutarlı yuvarlatılmış kutu.

## [1.0.73] - 2026-09-28

### Düzeltildi

- Çiçek spinner kaldırıldı. Kutular yuvarlatılmış kaldı; doğrulamada çerçevede dönen gradient border.
- Doğru → yeşil tik, yanlış → kırmızı çarpı.

## [1.0.72] - 2026-09-28

### Eklendi

- 6 hane dolunca kutular çembere dönüşüp döner; doğruysa yeşil tik, yanlışsa kırmızı çarpı.

## [1.0.71] - 2026-09-28

### Değişti

- Kod kutuları tamamen oval (kapsül); ağır mavi gölgeler kaldırıldı.
- OTP ekranı dikey/yatay tam ortalanıyor; kart soft blur + hafif gölge.

## [1.0.70] - 2026-09-28

### Değişti

- OTP kartı: soft gradient arka plan, kalkan rozet, marka adı, soft glow haneler.
- Maskeli e-posta/telefon, «Bu cihazı 14 gün hatırla», doğrula butonu, geri sayımlı yeniden gönder.
- Farklı hesapla giriş ve kod geçerlilik süresi metni eklendi.

## [1.0.69] - 2026-09-28

### Eklendi

- WebifySMTP ayarlarına test e-posta alanı eklendi.
- «SMTP test gönder»: önce sunucu girişi, sonra yazılan adrese kısa test maili.

## [1.0.68] - 2026-09-28

### Düzeltildi

- Entegrasyon aç/kapa anahtarı artık sunucuya doğru kaydediliyor; yenilemede kapalı kalma sorunu giderildi.
- Çift tıklama dinleyicisi kaldırıldı; toast sunucunun gerçek durumuna göre gösteriliyor.

## [1.0.67] - 2026-09-28

### Değişti

- OTP adımı ayrı light panel: 6 kutu, primary vurgu, otomatik doğrulama.
- Başarı ekranı (✓) sonrası yönlendirme; kod tekrar gönder linki.
- AJAX ile doğrulama — şifreyi ikinci kez girmeye gerek yok.

## [1.0.66] - 2026-09-28

### Eklendi

- Webify OTP Giriş: şifreden sonra 6 haneli doğrulama kodu (WordPress + WooCommerce Hesabım).
- SMS ve e-posta kanalları ayrı toggle ile açılıp kapanır.
- SMS: Netgsm OTP API öncelikli; yoksa aktif SMS sağlayıcısı kullanılır.
- E-posta: wp_mail üzerinden SMTP / Mailjet / SendGrid / Mailgun / Brevo / SES.
- Kod tekrar gönder, süre (dakika), yönetici OTP atlama ve 5 hatalı deneme limiti.

## [1.0.65] - 2026-09-27

### Eklendi

- Webify Analitik & Doğrulama modülü: GA4, GTM, Search Console, Clarity, Yandex, Meta Pixel tek panelden.
- Özel head ve footer kod alanları: herhangi bir üçüncü parti script eklenebilir.
- Doğrulama kodlarında akıllı çıkarım: meta tag veya sadece kod yapıştırılabilir.
- Admin kullanıcılarda gizle toggle: yönetici ziyaretleri veriye dahil edilmez.

## [1.0.64] - 2026-09-27

### Eklendi

- Webify Fiyat Ayarlama modülü: kategori bazlı toplu fiyat artırma/düşürme. Yüzde veya TL, yuvarlama, geri alma destekli.
- Ek Ürün: ürün arama (Select2), ürün sayfası + sepet sayfası gösterimi, AJAX sepete ekleme.
- Ek Ürün: fiyat geçersiz kılma artık sepet, mini sepet ve ödemede de uygulanıyor.
- Admin panel: alan açıklamaları (desc) desteği, çiçekçi ayarlarına detaylı açıklamalar.
- Webify Özel İndirim: indirimli ürünlerde uygula toggle, indirimli fiyattan hesaplama.

### Düzeltildi

- Ek Ürün fiyat override: set_price + set_sale_price + set_regular_price üçü birden uygulanıyor.
- Ek Ürün: session restore ile sayfa yenilemelerinde fiyat korunuyor.
- Ek Ürün kartı: boş fields sorunu düzeltildi (link tipi alan eklendi).

## [1.0.63] - 2026-09-27

### Eklendi

- Kapalı günler tanımlama (tatil, özel günler). Admin panelden YYYY-AA-GG formatında girilir.
- Saat aralığı başına kapasite sınırı. Dolan slotlar "Dolu" olarak gösterilir.
- Aynı gün teslimat cutoff saati. Cutoff sonrası bugün seçilemez.
- Minimum sipariş süresi (gün). Ör: 2 gün önceden sipariş zorunlu.
- Bölge seçilince teslimat ücreti badge gösterimi (Ücretsiz / +XX TL).
- Webify Ek Ürün Satışı modülü eklendi. Ürün sayfasında seçilebilir ek ürün kartları.
- Admin ürün düzenlemede metabox ile ek ürün tanımlama (ürün ID, özel etiket, fiyat geçersiz kılma).
- Sabit fiyat veya ücretsiz ek ürün desteği. Sepete ana ürünle birlikte eklenir.

## [1.0.62] - 2026-09-27

### Eklendi

- Kategori ve ürün bazlı yüzde veya sabit indirim/arttırım kuralları (Webify Özel İndirim).
- Birden fazla kural arasında en yüksek tasarruf otomatik seçilir.
- Ürün listesi ve detayda üzeri çizili eski fiyat görünür.
- Admin kural yönetimi sayfası: kategori seçici, ürün ID, %, TL desteği.
- Entegrasyon panelinde "link" tipi alan desteği eklendi.

## [1.0.61] - 2026-09-27

### Eklendi

- Yurtiçi Kargo track() ve cancel() API metotları eklendi (queryShipment / cancelShipment).
- Aras Kargo track() ve cancel() API metotları eklendi (GetQueryJSON / CancelDispatch).
- PTT Kargo track() metodu eklendi (gonderiSorgula WSDL).
- İl bazlı, desi bazlı ve karma dinamik kargo fiyatlandırma sistemi eklendi (7 taşıyıcı).
- Sipariş ücretsiz kargo eşiği (free_above) desteği eklendi.
- Kargo teslim edildiğinde siparişi otomatik tamamla toggle (auto_complete_on_delivered).
- Admin sipariş detayında kargo takip butonu eklendi.
- Müşteri sipariş sayfasında "Kargonuzu Takip Edin" butonu eklendi.
- Sipariş e-postalarına kargo takip linki eklendi.

## [1.0.60] - 2026-09-27

### Düzeltildi

- Tarih ve saat artık tarayıcı saatine göre hesaplanıyor, sayfa önbelleği sorunu giderildi.
- Gün kutularındaki yazılara tıklanınca seçilmeme hatası düzeltildi.
- Takvim artık anında açılıyor (özel dropdown panel, tarayıcı date-picker bağımlılığı kaldırıldı).
- Geçmiş saatler pasif ve tıklanamaz (pointer-events: none).

## [1.0.59] - 2026-12-01

### Düzeltildi

- Havale/EFT indirimi ödeme ekranında seçilince uygulanır, sepette görünmez.
- Havale/EFT seçeneğinin yanında paneldeki oran yeşil yazıyla görünür.
- Çiçekçi il ve ilçe listesi ürün ekranında yalnızca o ürüne eklenen bölgeleri gösterir.

### Değişti

- Çiçekçi ürün ekranı STS tarzında: Bugün, Yarın, Takvim kutuları ve saat butonları.
- Panelde teslimat günleri ve saatleri ayrı başlıklarla checkbox ile seçilir.

## [1.0.58] - 2026-11-28

### Eklendi

- Havale/EFT İndirim kartı Özel entegrasyonlara eklendi.
- WooCommerce Havale/EFT seçilince TL veya yüzde indirim uygulanır.
- İndirim yalnızca ödeme ekranında, Havale/EFT seçilince görünür.
- Havale/EFT seçeneğinin yanında paneldeki oran yazar.
- Çiçekçi ürün ekranı STS tarzında: Bugün, Yarın, Takvim kutuları ve saat butonları.

## [1.0.57] - 2026-11-25

### Eklendi

- Özel entegrasyonlar bölümü açıldı. WebifySMTP bu bölüme alındı.
- Çiçekçi Özel Entegrasyon eklendi. Üründe il, ilçe, gün ve saat seçilir.

## [1.0.56] - 2026-11-22

### Eklendi

- WebifySMTP kartı eklendi.
- Kart açıkken site postaları yazılan SMTP sunucusundan gider.

## [1.0.55] - 2026-11-19

### Eklendi

- Amazon SES kartı Mesajlar bölümüne eklendi.
- Site postası ve pazarlama maili SES API v2 ile gider. Her alıcı ayrı iletidir.

## [1.0.54] - 2026-11-16

### Eklendi

- Mutlucell kartı Mesajlar bölümüne eklendi.
- Sipariş SMS’i ve pazarlama toplu SMS’i XML kapısından gider.

## [1.0.53] - 2026-11-13

### Eklendi

- BulkSMS kartı Mesajlar bölümüne eklendi.
- Sipariş SMS’i ve pazarlama toplu SMS’i JSON API ile gider.

## [1.0.52] - 2026-11-10

### Eklendi

- Brevo kartı SMS kategorisine eklendi.
- Site postası ve pazarlama maili transactional API ile gider. Her alıcı ayrı iletidir.

## [1.0.51] - 2026-11-07

### Eklendi

- Mailgun kartı SMS kategorisine eklendi.
- Site postası ve pazarlama maili Messages API ile gider. Her alıcı ayrı iletidir.

## [1.0.50] - 2026-11-04

### Eklendi

- Twilio SendGrid kartı SMS kategorisine eklendi.
- Site postası ve pazarlama maili Mail Send ile gider. Her alıcı ayrı zarftadır.

## [1.0.49] - 2026-11-01

### Eklendi

- Mailjet kartı SMS kategorisine eklendi. Site postaları Send API ile gider.
- Pazarlama ekranından kuponlu toplu mail gönderilir. Her alıcı ayrı iletidir.

## [1.0.48] - 2026-10-29

### Eklendi

- Telegram botu SMS kategorisine eklendi.
- Sipariş bildirimi bağlı müşteriye, yöneticilere ve yönetici grubuna gider.

## [1.0.47] - 2026-10-26

### Eklendi

- Pazarlama menüsü eklendi.
- Açık SMS kartıyla müşteri numaralarına toplu SMS gider. Ticari gönderim İYS filtresini kullanır.

## [1.0.46] - 2026-10-23

### Eklendi

- VatanSMS ve Verimor, SMS kategorisine eklendi.
- Netgsm, VatanSMS ve Verimor sipariş alındı, kargo ve tamamlandı SMS’ini aynı şekilde gönderir.
- Verimor WhatsApp, onaylı utility şablonuyla aynı sipariş olaylarında gider.

## [1.0.45] - 2026-10-20

### Eklendi

- Netgsm, SMS kategorisinde ayrı kart oldu.
- Sipariş SMS’i, OTP SMS ve WhatsApp doğrulama kodu aynı API alt kullanıcısıyla gider.

## [1.0.44] - 2026-10-17

### Eklendi

- Shopier ödeme modülü ayrı bir sanal POS kartı olarak eklendi.
- Kart Shopier sayfasında alınır. Mağaza API kartından bağımsızdır.

## [1.0.43] - 2026-10-14

### Eklendi

- Shopier: ürün açılışı, stok ve fiyat, kategori eşlemesi.
- Ödenmiş sipariş mağazaya alınır. Takip numarası Shopier gönderisini kapatır.
- Https sitede sipariş, adres ve iade webhook’u bağlanır.

## [1.0.42] - 2026-10-11

### Eklendi

- Navlungo: çoklu taşıyıcı, gönderi, PDF barkod, takip ve iptal.
- GİB menüsü bekleyen taslakları listeler. SMS kodu oradan da keser.

## [1.0.41] - 2026-10-08

### Eklendi

- GİB e-Arşiv taslağı açılınca portal telefonuna SMS gider.
- Kod sipariş kutusuna yazılınca fatura kesilir. Test hesabında SMS çalışmaz.

## [1.0.40] - 2026-10-05

### Eklendi

- Geliver kargo kartı açıldı. Gönderi, teklif kabulü, PDF etiket, takip ve iptal aynı sipariş akışındadır.
- Taşıyıcı kodu boşsa en ucuz veya en hızlı teklif gider. Kod doluysa o hizmet satın alınır.
- Test ortamı gönderiyi test olarak açar. Takip numarası oluşunca siparişe yazılır.

## [1.0.39] - 2026-10-02

### Eklendi

- WooCommerce ürün ekranında, Katalog eşleşmesine göre Trendyol, Hepsiburada, Çiçeksepeti, n11 ve idefix zorunlu alanları sorulur.
- Tamam olan kanala ürün açılır. Görev ve onay sonucu kutu durumuna yazılır.
- İçerik güncellemesi Trendyol, n11 ve Çiçeksepeti için açılır. idefix içeriği API ile değişmez. Fiyat ve stok mevcut kuyrukta kalır.

## [1.0.38] - 2026-09-29

### Eklendi

- idefix sevkiyatı aynı sipariş masasına alınır. Fatura, açık fatura kartından kesilir.
- Stok kodu barkod kabul edilir. Stok ve fiyat onaylı ürüne gider.
- HTTPS fatura bağlantısı sevkiyata yazılır. Fatura numarası varsa faturalandı bildirilir.
- Katalog menüsünden idefix kategori ağacı çekilir. WooCommerce kategorisi en alt kategoriyle eşleştirilir.

## [1.0.37] - 2026-09-26

### Eklendi

- Katalog menüsü açıldı. WooCommerce kategorisi, pazaryerinin en alt kategorisiyle eşleştirilir.
- Trendyol, Hepsiburada, Çiçeksepeti ve n11 kategori ağacı, kart açıkken çekilir. Üst kategori seçilmez.
- Ürün gönderme sonraki adımdır. Amazon kategori kimliği kullanmaz.

## [1.0.36] - 2026-09-21

### Eklendi

- n11 satıcı paketi sipariş masasına alınır. Fatura, açık fatura kartından kesilir.
- Stok koduyla fiyat ve stok gider. Yeni paket hazırlanıyor yapılır. n11 deposunun satırı alınmaz.
- Fatura bağlantısı https olmalı ve pdf, png veya jpeg ile bitmelidir. e-İhracat paketine link yazılmaz.

## [1.0.35] - 2026-09-18

### Eklendi

- Amazon Türkiye siparişi aynı sipariş masasına alınır. Fatura, açık fatura kartından kesilir.
- Stok kodu satıcı SKU’suyla stok ve fiyat gider. Amazon’un gönderdiği sipariş stoktan düşülmez.
- Fatura, KolayBi, Uyumsoft veya Paraşüt PDF’i olarak yüklenir. Satıcı kargosunun takip numarası yazılır.

## [1.0.34] - 2026-09-10

### Eklendi

- Craftgate ortak ödeme sayfası eklendi. Kart Craftgate sayfasında alınır.
- Ödeme sonucu Craftgate’ten tekrar okunur. Tam iade ve kalem iadesi yapılır.

## [1.0.33] - 2026-09-06

### Eklendi

- Wise kart tahsilatı değildir. Hesap bilgisi ve sipariş referansı gösterilir, sipariş beklemeye alınır.
- Gelen transfer imzayla doğrulanır. Referans, tutar ve para birimi uyuşursa sipariş tamamlanır.

## [1.0.32] - 2026-08-31

### Eklendi

- Moka United ortak ödeme sayfası eklendi. Kart Moka sayfasında alınır.
- Dönüş imzası doğrulanır. Aynı gün saat 22:00’ye kadar tam iptal, sonrasında iade yapılır.

## [1.0.31] - 2026-08-28

### Eklendi

- Dört bankanın ortak ödeme sayfası eklendi. Kart bankada alınır.
- Dönüş imzası doğrulanır. Aynı gün tam iptal, sonraki günlerde iade yapılır.
- ZiraatPay kartı ayrı durur.

## [1.0.30] - 2026-08-21

### Eklendi

- Yapı Kredi Posnet: ortak ödeme sayfası, 3D Secure, tutar imzası, aynı gün iptal ve iade.

## [1.0.29] - 2026-08-17

### Eklendi

- Uyumsoft: siparişten e-Fatura veya e-Arşiv, mükellef sorgusu, fatura numarası ve panele kaydedilen PDF.

## [1.0.28] - 2026-08-12

### Eklendi

- KolayBi: sipariş faturası, GİB gönderimi, fatura numarası ve panele kaydedilen PDF. e-Arşiv iptali.

## [1.0.27] - 2026-08-04

### Eklendi

- DİA: cari kart, stok veya hizmet satırı, e-Arşiv veya e-Fatura ve iptal. Siparişler sayfasından kesilir.

## [1.0.26] - 2026-08-01

### Eklendi

- Çiçeksepeti: stok kodu, stok, fiyat, sipariş ve fatura bağlantısı.
- Trendyol E-Faturam ve Hepsiburada e-Faturam ayrı fatura kartı. Siparişler sayfasından kesilebilir.

## [1.0.25] - 2026-07-28

### Eklendi

- Siparişler sayfası: mağaza, Trendyol, Hepsiburada ve Çiçeksepeti ayrı listelenir. Fatura, açık fatura kartından kesilir.

## [1.0.24] - 2026-07-22

### Eklendi

- Hepsiburada: stok ve fiyat, sipariş içeri alma, fatura bağlantısı.

## [1.0.23] - 2026-07-17

### Eklendi

- Her entegrasyon kartında Kullanım ve Bilgiler: ne yapılır ve nasıl kullanılır.

## [1.0.22] - 2026-07-14

### Eklendi

- Trendyol Türkiye pazaryeri: barkod stok ve fiyat, sipariş içeri alma, fatura bağlantısı.

## [1.0.21] - 2026-07-07

### Eklendi

- BirFatura: satış faturası e-Fatura veya e-Arşiv, durum, PDF bağlantısı ve iptal.

## [1.0.20] - 2026-07-03

### Eklendi

- Paraşüt: satış faturası, tahsilat, e-Fatura veya e-Arşiv ve PDF’in müşteriye gönderilmesi.

## [1.0.19] - 2026-06-25

### Eklendi

- BizimHesap satış faturası ve belge bağlantısının müşteriye e-posta ile iletilmesi.

## [1.0.18] - 2026-06-22

### Eklendi

- Kolay Gelsin, Sürat Kargo ve HepsiJET: gönderi, etiket, takip ve iptal. Dış kargo kütüphanesi yok.

## [1.0.17] - 2026-06-17

### Eklendi

- Türkiye içi DHL eCommerce (MNG): gönderi, ZPL etiket, takip ve checkout kargo yöntemi.

## [1.0.16] - 2026-06-11

### Eklendi

- PayTR ödeme modeli: iFrame (3D Host), Direkt API (3D Pay) ve Direkt API (NonSecure). Kart formu PayTR’ye post edilir.

## [1.0.15] - 2026-06-07

### Eklendi

- iyzico Checkout Form, PayTR iframe, Tosla 3D Host, Garanti ortak ödeme ve Vakıf Katılım ortak ödeme. Kart banka sayfasında; iptal ve iade panelden.

## [1.0.14] - 2026-06-04

### Eklendi

- Akbank 3D Pay Hosting, hash doğrulama, işlem sorgulama ve iade/iptal.

## [1.0.13] - 2026-05-27

### Eklendi

- ZiraatPay sanal POS: Direct POST 3D, ortak ödeme sayfası (HPP), taksit, iade ve hash doğrulama.

## [1.0.11] - 2026-05-22

### Eklendi

- Kuveyt Türk sanal POS: 3D / non-3D, onus taksit ve hosting paneli ödeme formu.

## [1.0.10] - 2026-05-18

### Düzeltildi

- Başarı / hata bildirimleri ayar çekmecesinin üstünde görünüyor.

## [1.0.9] - 2026-05-11

### Eklendi

- mlevent/fatura ile aynı GİB e-Arşiv Portal API: giriş, taslak fatura (EARSIV_PORTAL_FATURA_OLUSTUR).
- Sipariş metaboxundan taslak oluşturma ve isteğe bağlı otomatik kesim. SMS imzası GİB’de kalır.

## [1.0.8] - 2026-05-08

### Değişti

- Fatura kartı genel e-Arşiv değil; QNB E-Solution (Dijital Köprü) olarak ayrıldı.

## [1.0.7] - 2026-05-02

### Eklendi

- QNB eSolutions connector: efaturaKullaniciBilgisi, belgeGonderExt, gidenBelgeDurumSorgulaExt, gelen/giden indirme.
- Alıcı mükellef değilse veya kayıt tarihinden önceyse e-Arşiv faturaOlustur.
- Siparişten UBL-TR fatura, otomatik kesim ve durum cron’u (Alındı / hata / işlendi / ulastiMi).

## [1.0.6] - 2026-04-28

### Düzeltildi

- Ayar alanlarına girintili çerçeve verildi; çekmece body’de olduğu için kenarlık rengi kayboluyordu.
- VakıfBank MPI alan adları örnek koddaki SuccessUrl / SessionInfo ile hizalandı.
- Yurtiçi ShippingOrderVO alanları (cityName, townName ve WSDL boş alanları) mevcut eklentiyle eşleştirildi.

## [1.0.5] - 2026-04-23

### Düzeltildi

- Ayarlar kapatıldıktan sonra yeni bir entegrasyonun paneli açılmıyordu; kapatma artık modal katmanını kilitli bırakmıyor.

## [1.0.4] - 2026-04-15

### Düzeltildi

- Ayarlar artık native dialog + doğrudan onclick ile açılıyor; WordPress admin grid/overflow/z-index paneli gizleyemiyor.

## [1.0.3] - 2026-04-12

### Düzeltildi

- Ayarlar tıklanınca çekmece WordPress admin grid/overflow yüzünden görünmüyordu; panel artık body üzerine açılıyor.

## [1.0.2] - 2026-04-08

### Düzeltildi

- Ayarlar butonu çekmeceyi açmıyordu; WordPress admin CSS kardeş öğeleri gizliyordu.

## [1.0.1] - 2026-04-02

### Değişti

- admin/assets/logos klasöründeki 512×512 PNG/JPG logolar panel kartlarında, ayar çekmecesinde ve ödeme ikonunda küçültülerek kullanılıyor.
- Raster logo varsa SVG yer tutucunun yerine o gösterilir (qnb.jpg, vakifbank.jpg, yurtici.jpg, ptt.jpg, aras.jpg).

## [1.0.0] - 2026-03-28

### Eklendi

- Webify Entegrasyon Merkezi: WooCommerce için tek panelden ödeme, kargo ve fatura yönetimi.
- Hosting paneli tarzı yönetim ekranı: kenar menü, kartlar, anahtar, ayar çekmecesi, arama ve bildirimler.
- QNB PayFor 3D Host sanal POS ödeme geçidi.
- VakıfBank 3D GET724 MPI + VPOS 724 ödeme geçidi.
- Yurtiçi Kargo V3 SOAP gönderi oluşturma, otomatik tetik ve takip altyapısı.
- PTT Kargo SOAP (kabulEkle2) gönderi ve barkod yönetimi.
- Aras Kargo SetOrder SOAP sevkiyat entegrasyonu.
- Fatura yer tutucuları: e-Fatura / e-Arşiv, Paraşüt, Logo (yakında).
- Entegrasyonları tek tıkla aç/kapa; ayarlar REST ile kaydedilir.
- Bağlantı testi, sipariş meta kutusu ve “Kargo oluştur” işlemi.
- Sipariş durumu değişince otomatik kargo oluşturma.
- Aktivite kayıtları ve WooCommerce HPOS uyumu.
- Marka logoları ve genişletilebilir entegrasyon kayıt defteri.
- Panelde Changelog sekmesi; sürüm notları tek kaynaktan yönetilir.
- Eklenti yapımcısı: Webify — https://webify.com.tr

[Unreleased]: https://github.com/corvistr/Webify-Hub-Woocommerce-Entegrasyon/commits/main
