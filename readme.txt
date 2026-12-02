=== Entegrasyon Merkezi ===
Contributors: webify
Donate link: https://webify.com.tr
Requires at least: 5.8
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later

WooCommerce için merkezi ödeme, kargo ve fatura entegrasyon paneli. Yapımcı: Webify (https://webify.com.tr).

Ürün sayfası: https://webify.com.tr/urunlerimiz/hub-entegrasyon

== Description ==

Ödeme, kargo, fatura, pazaryeri, SMS ve e-posta servislerini tek ekrandan açıp kapatın ve yapılandırın. Lisans anahtarı gerekmez.

== Installation ==

1. `hub-entegrasyon` klasörünü `wp-content/plugins/` altına kopyalayın.
2. Eklentiler ekranından etkinleştirin.
3. Sol menüden **Entegrasyonlar** paneline gidin.

== Changelog ==

= 1.1.0 =
* Lisans sistemi kaldırıldı.
* Ödeme dönüşleri, webhook'lar, giriş modülleri ve fatura dosyaları için güvenlik düzeltmeleri.
* Kargo, fatura, pazaryeri ve e-posta düzeltmeleri. Ayrıntılar CHANGELOG.md dosyasında.

= 1.0.1 =
* 512×512 logolar panel ve ödeme ikonunda ölçeklenerek kullanılıyor.
* PNG/JPG varsa SVG yerine o logo gösterilir (qnb.jpg, vakifbank.jpg, yurtici.jpg, ptt.jpg, aras.jpg).

= 1.0.0 =
* Webify Entegrasyon Merkezi: WooCommerce için tek panelden ödeme, kargo ve fatura yönetimi.
* Hosting paneli tarzı yönetim ekranı (kartlar, anahtar, ayar çekmecesi).
* QNB PayFor 3D Host sanal POS.
* VakıfBank 3D GET724 MPI + VPOS 724.
* Yurtiçi Kargo V3 SOAP gönderi oluşturma ve otomatik tetik.
* PTT Kargo SOAP (kabulEkle2) ve barkod yönetimi.
* Aras Kargo SetOrder SOAP sevkiyat.
* Fatura yer tutucuları: e-Fatura, Paraşüt, Logo (yakında).
* REST ile aç/kapa, ayar kaydı ve bağlantı testi.
* Sipariş meta kutusu, otomatik kargo ve aktivite kayıtları.
* WooCommerce HPOS uyumu.
* Changelog sekmesi (sürüm notları).
* Yapımcı: Webify (https://webify.com.tr).
