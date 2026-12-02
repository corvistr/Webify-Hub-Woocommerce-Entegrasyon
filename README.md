<div align="center">

<img src="docs/gorseller/logo.svg" width="84" height="84" alt="Entegrasyon Merkezi logosu">

# Entegrasyon Merkezi

**WooCommerce mağazanızın ödeme, kargo, fatura, pazaryeri ve mesaj servisleri tek panelde.**

Yapımcı: [Webify](https://webify.com.tr) · [Ürün sayfası](https://webify.com.tr/urunlerimiz/hub-entegrasyon)

![Sürüm 1.1.0](https://img.shields.io/badge/s%C3%BCr%C3%BCm-1.1.0-6366f1?style=for-the-badge)
![WordPress 5.8+](https://img.shields.io/badge/WordPress-5.8%2B-21759b?style=for-the-badge&logo=wordpress&logoColor=white)
![WooCommerce 6.0+](https://img.shields.io/badge/WooCommerce-6.0%2B-96588a?style=for-the-badge&logo=woocommerce&logoColor=white)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?style=for-the-badge&logo=php&logoColor=white)
![GPLv2+](https://img.shields.io/badge/lisans-GPLv2%2B-0f172a?style=for-the-badge)

[Özellikler](#özellikler) · [Entegrasyonlar](#entegrasyonlar) · [Kurulum](#kurulum) · [Dokümantasyon](#dokümantasyon) · [Sürüm notları](CHANGELOG.md)

<br>

<img src="docs/gorseller/panel-genel-bakis.png" width="100%" alt="Yönetim panelinin genel bakış ekranı">

<br>

<table>
  <tr>
    <td align="center" width="140"><h3>19</h3><sub>Ödeme</sub></td>
    <td align="center" width="140"><h3>9</h3><sub>Kargo</sub></td>
    <td align="center" width="140"><h3>10</h3><sub>Fatura</sub></td>
    <td align="center" width="140"><h3>7</h3><sub>Pazaryeri</sub></td>
    <td align="center" width="140"><h3>11</h3><sub>Mesaj</sub></td>
    <td align="center" width="140"><h3>12</h3><sub>Özel modül</sub></td>
  </tr>
</table>

**Toplam 68 entegrasyon. Lisans anahtarı ve etkinleştirme yok.**

</div>

## Özellikler

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>Ödeme</h3>
      <p>Banka sanal POS'ları ve ödeme kuruluşları. İmza, tutar ve sipariş eşleşmesi doğrulanmadan sipariş ödenmiş sayılmaz.</p>
    </td>
    <td width="50%" valign="top">
      <h3>Kargo</h3>
      <p>Sipariş ekranından veya otomatik gönderi, takip numarası ve saatlik durum takibi.</p>
    </td>
  </tr>
  <tr>
    <td valign="top">
      <h3>Fatura</h3>
      <p>Siparişten e-Fatura ve e-Arşiv. Kupon ve ek ücretler hesaba katılır, aynı siparişe ikinci fatura kesilmesi engellenir.</p>
    </td>
    <td valign="top">
      <h3>Pazaryeri</h3>
      <p>Stok, fiyat ve siparişler tek mağazada. Kategori eşleme ve ürün gönderimi panelden yapılır.</p>
    </td>
  </tr>
  <tr>
    <td valign="top">
      <h3>Mesajlar</h3>
      <p>Sipariş bildirimleri SMS ve Telegram'dan, mağaza e-postaları seçtiğiniz servisten gider.</p>
    </td>
    <td valign="top">
      <h3>Giriş güvenliği</h3>
      <p>SMS ile giriş, Passkey, Captcha ve SSL yönlendirme için ayrı eklenti gerekmez.</p>
    </td>
  </tr>
</table>

### Panelden görüntüler

<table>
  <tr>
    <td width="50%"><img src="docs/gorseller/panel-pazaryeri.png" alt="Pazaryeri ekranı"><br><sub>Pazaryeri kartları</sub></td>
    <td width="50%"><img src="docs/gorseller/panel-ayarlar.png" alt="Ayar çekmecesi"><br><sub>Ayar çekmecesi</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/gorseller/panel-kargo.png" alt="Kargo ekranı"><br><sub>Kargo firmaları</sub></td>
    <td width="50%"><img src="docs/gorseller/panel-ozel.png" alt="Özel modüller ekranı"><br><sub>Özel modüller</sub></td>
  </tr>
</table>

## Entegrasyonlar

### Ödeme

<table>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/qnbpay.jpg" width="56" height="56" alt="QNB PayFor"><br><sub><b>QNB PayFor</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/vakifbank.jpg" width="56" height="56" alt="VakıfBank"><br><sub><b>VakıfBank</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/kuveytturk.jpg" width="56" height="56" alt="Kuveyt Türk KTPay"><br><sub><b>Kuveyt Türk KTPay</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/ziraatpay.jpg" width="56" height="56" alt="ZiraatPay"><br><sub><b>ZiraatPay</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/akbank.jpg" width="56" height="56" alt="Akbank"><br><sub><b>Akbank</b></sub></td>
  </tr>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/iyzico.jpg" width="56" height="56" alt="iyzico"><br><sub><b>iyzico</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/paytr.jpg" width="56" height="56" alt="PayTR"><br><sub><b>PayTR</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/shopier-pos.jpg" width="56" height="56" alt="Shopier POS"><br><sub><b>Shopier POS</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/tosla.jpg" width="56" height="56" alt="Tosla"><br><sub><b>Tosla</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/garanti.jpg" width="56" height="56" alt="Garanti BBVA"><br><sub><b>Garanti BBVA</b></sub></td>
  </tr>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/vakifkatilim.jpg" width="56" height="56" alt="Vakıf Katılım POS"><br><sub><b>Vakıf Katılım POS</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/yapikredi.png" width="56" height="56" alt="Yapı Kredi Posnet"><br><sub><b>Yapı Kredi Posnet</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/isbank.png" width="56" height="56" alt="İş Bankası"><br><sub><b>İş Bankası</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/teb.png" width="56" height="56" alt="TEB"><br><sub><b>TEB</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/turkiyefinans.png" width="56" height="56" alt="Türkiye Finans"><br><sub><b>Türkiye Finans</b></sub></td>
  </tr>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/ziraatbank.png" width="56" height="56" alt="Ziraat Bankası"><br><sub><b>Ziraat Bankası</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/moka.png" width="56" height="56" alt="Moka United"><br><sub><b>Moka United</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/wise.png" width="56" height="56" alt="Wise"><br><sub><b>Wise</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/craftgate.png" width="56" height="56" alt="Craftgate"><br><sub><b>Craftgate</b></sub></td>
  </tr>
</table>

### Kargo

<table>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/Yurtici.jpg" width="56" height="56" alt="Yurtiçi Kargo"><br><sub><b>Yurtiçi Kargo</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/ptt.jpg" width="56" height="56" alt="PTT Kargo"><br><sub><b>PTT Kargo</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/aras.jpg" width="56" height="56" alt="Aras Kargo"><br><sub><b>Aras Kargo</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/dhl.jpg" width="56" height="56" alt="DHL eCommerce"><br><sub><b>DHL eCommerce</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/kolaygelsin.jpg" width="56" height="56" alt="Kolay Gelsin"><br><sub><b>Kolay Gelsin</b></sub></td>
  </tr>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/surat.jpg" width="56" height="56" alt="Sürat Kargo"><br><sub><b>Sürat Kargo</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/hepsijet.jpg" width="56" height="56" alt="HepsiJET"><br><sub><b>HepsiJET</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/geliver.jpg" width="56" height="56" alt="Geliver"><br><sub><b>Geliver</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/navlungo.jpg" width="56" height="56" alt="Navlungo"><br><sub><b>Navlungo</b></sub></td>
  </tr>
</table>

### Fatura

<table>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/qnb-dijital-kopru.jpg" width="56" height="56" alt="QNB eSolutions"><br><sub><b>QNB eSolutions</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/gib-earsiv.jpg" width="56" height="56" alt="GİB e-Arşiv"><br><sub><b>GİB e-Arşiv</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/bizimhesap.jpg" width="56" height="56" alt="BizimHesap"><br><sub><b>BizimHesap</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/parasut.jpg" width="56" height="56" alt="Paraşüt"><br><sub><b>Paraşüt</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/birfatura.jpg" width="56" height="56" alt="BirFatura"><br><sub><b>BirFatura</b></sub></td>
  </tr>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/trendyol.jpg" width="56" height="56" alt="Trendyol E-Faturam"><br><sub><b>Trendyol E-Faturam</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/hepsiburada.jpg" width="56" height="56" alt="Hepsiburada e-Faturam"><br><sub><b>Hepsiburada e-Faturam</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/dia.png" width="56" height="56" alt="DİA"><br><sub><b>DİA</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/kolaybi.png" width="56" height="56" alt="KolayBi"><br><sub><b>KolayBi</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/uyumsoft.png" width="56" height="56" alt="Uyumsoft"><br><sub><b>Uyumsoft</b></sub></td>
  </tr>
</table>

### Pazaryeri

<table>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/trendyol.jpg" width="56" height="56" alt="Trendyol"><br><sub><b>Trendyol</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/hepsiburada.jpg" width="56" height="56" alt="Hepsiburada"><br><sub><b>Hepsiburada</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/ciceksepeti.png" width="56" height="56" alt="Çiçeksepeti"><br><sub><b>Çiçeksepeti</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/amazon.jpg" width="56" height="56" alt="Amazon"><br><sub><b>Amazon</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/n11.jpg" width="56" height="56" alt="n11"><br><sub><b>n11</b></sub></td>
  </tr>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/idefix.jpg" width="56" height="56" alt="idefix"><br><sub><b>idefix</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/shopier.jpg" width="56" height="56" alt="Shopier"><br><sub><b>Shopier</b></sub></td>
  </tr>
</table>

### Mesajlar

<table>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/netgsm.jpg" width="56" height="56" alt="Netgsm"><br><sub><b>Netgsm</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/vatansms.jpg" width="56" height="56" alt="VatanSMS"><br><sub><b>VatanSMS</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/verimor.jpg" width="56" height="56" alt="Verimor"><br><sub><b>Verimor</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/bulksms.svg" width="56" height="56" alt="BulkSMS"><br><sub><b>BulkSMS</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/mutlucell.jpg" width="56" height="56" alt="Mutlucell"><br><sub><b>Mutlucell</b></sub></td>
  </tr>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/telegram.jpg" width="56" height="56" alt="Telegram"><br><sub><b>Telegram</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/mailjet.jpg" width="56" height="56" alt="Mailjet"><br><sub><b>Mailjet</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/sendgrid.jpg" width="56" height="56" alt="SendGrid"><br><sub><b>SendGrid</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/mailgun.jpg" width="56" height="56" alt="Mailgun"><br><sub><b>Mailgun</b></sub></td>
    <td align="center" width="160"><img src="admin/assets/logos/brevo.svg" width="56" height="56" alt="Brevo"><br><sub><b>Brevo</b></sub></td>
  </tr>
  <tr>
    <td align="center" width="160"><img src="admin/assets/logos/amazonses.jpg" width="56" height="56" alt="Amazon SES"><br><sub><b>Amazon SES</b></sub></td>
  </tr>
</table>

### Özel modüller

| Modül | Ne yapar |
|:--|:--|
| **WebifySMTP** | Mağaza e-postalarını kendi SMTP sunucunuzdan gönderir |
| **Çiçekçi** | Teslimat günü, saat aralığı, kapalı gün ve günlük kapasite |
| **Havale/EFT İndirim** | Havale ile ödemeye özel indirim |
| **Özel İndirim** | Kurala bağlı yüzde veya tutar indirimi |
| **Ek Ürün Satışı** | Ana ürünün yanında özel fiyatlı ek ürün |
| **Fiyat Ayarlama** | Toplu fiyat değişikliği ve geri alma |
| **Analitik ve Doğrulama** | Ölçüm ve site doğrulama kodları |
| **OTP Giriş** | SMS koduyla giriş doğrulaması |
| **Passkey** | Parmak izi, yüz veya cihaz kilidiyle giriş |
| **Captcha** | Formlarda ve girişte bot koruması |
| **SSL Yönlendirme** | Ziyaretçiyi güvenli adrese yönlendirir |
| **Formlar** | Form oluşturucu ve gelen kutusu |

## Nasıl çalışır

```mermaid
flowchart LR
  M["Mağaza siparişi"] --> H["Entegrasyon Merkezi"]
  P["Pazaryeri siparişi"] --> H
  H --> O["Ödeme doğrulama"]
  H --> F["Fatura"]
  H --> K["Kargo ve takip"]
  H --> B["SMS, Telegram, e-posta"]
  H -->|"stok ve fiyat"| P
```

## Gereksinimler

| Bileşen | En düşük |
|:--|:--|
| WordPress | 5.8 |
| WooCommerce | 6.0 |
| PHP | 7.4 |
| PHP eklentileri | `curl`, `mbstring`, `openssl`, `dom`; bazı kargo ve fatura servisleri için `soap` |
| Bağlantı | Ödeme ve Passkey için HTTPS |

## Kurulum

1. [Projeyi ZIP olarak indirin](https://github.com/corvistr/Webify-Hub-Woocommerce-Entegrasyon/archive/refs/heads/main.zip), açılan klasörün adını `hub-entegrasyon` yapın ve `wp-content/plugins/` altına kopyalayın.
2. **Eklentiler** ekranından etkinleştirin.
3. **Entegrasyonlar** menüsünde kartın **Ayarlar** düğmesine basıp bilgileri girin.
4. **Kaydet** ve **Bağlantıyı dene** düğmelerini kullanın, sonra kartı açın.

> [!IMPORTANT]
> Gerçek siparişten önce her servisi kendi test ortamında deneyin. Bilinen kısıtlar [sistem dokümanlarında](docs/sistem/README.md) yazıyor.

### Ortam değişkenleri

Ortam değişkeni yoktur. Bilgiler panelden girilir ve sitenin veritabanında tutulur; veritabanı yedeklerini gizli bilgi olarak koruyun.

## Geliştirme

Derleme adımı yoktur.

```bash
# Söz dizimi denetimi
find . -name "*.php" -exec php -l {} \;

# Saatlik eşitlemeyi elle başlatma
wp cron event run hub_entegrasyon_tracking_cron
```

**Teknolojiler:** PHP, WordPress REST API, WooCommerce (HPOS uyumlu), sade JavaScript, SOAP ve JSON servisleri, UBL-TR, [WebAuthn](includes/lib/webauthn/README.md).

<details>
<summary><b>Proje yapısı</b></summary>

```text
hub-entegrasyon.php     Giriş dosyası ve sürüm
uninstall.php           Silme temizliği
admin/                  Yönetim paneli
public/, assets/        Mağaza tarafı dosyaları
includes/api/           Servis istemcileri
includes/gateways/      Ödeme yöntemleri
includes/invoice/       Fatura ortak kodu ve UBL
includes/marketplace/   Pazaryeri eşitlemeleri
includes/catalog/       Kategori eşleme ve ürün gönderimi
includes/shipping/      Kargo ücreti yöntemi
docs/                   Dokümanlar
```

</details>

## Dokümantasyon

| Kılavuz | Kime |
|:--|:--|
| [Kullanım kılavuzları](docs/kullanim/README.md) | Mağaza yöneticileri |
| [Sistem dokümanları](docs/sistem/README.md) | Geliştiriciler |
| [Sürüm notları](CHANGELOG.md) | Herkes |

## Yapımcı

Entegrasyon Merkezi, [Webify](https://webify.com.tr) tarafından geliştirilmiştir.

| | |
|:--|:--|
| **Web sitesi** | [webify.com.tr](https://webify.com.tr) |
| **Ürün sayfası** | [webify.com.tr/urunlerimiz/hub-entegrasyon](https://webify.com.tr/urunlerimiz/hub-entegrasyon) |

## Lisans

GPLv2 veya sonrası. Marka adları ve logolar ilgili sahiplerine aittir.

<div align="center">
<br>
<sub><a href="https://webify.com.tr">Webify</a> · <a href="https://webify.com.tr/urunlerimiz/hub-entegrasyon">Ürün sayfası</a></sub>
</div>
