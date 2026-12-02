# Çekirdek, kurulum ve yükseltme

## Amaç ve kapsam

Entegrasyon kayıt defteri, ayarlar, yönetim paneli, zamanlanmış görev, sürüm yükseltme ve silme temizliği.

## Akış

```mermaid
flowchart LR
  Panel[Yönetim paneli] -->|REST hub/v1| Rest[Hub_Rest]
  Rest --> Settings[Hub_Settings]
  Registry[Hub_Registry] --> Panel
  Loader[Hub_Loader] --> Settings
  Cron[Saatlik görev] --> Loader
  Loader --> Moduller[Ödeme, kargo, fatura, pazaryeri]
```

## İlgili dosyalar

- [hub-entegrasyon.php](../../hub-entegrasyon.php): giriş dosyası
- [class-hub-registry.php](../../includes/class-hub-registry.php): entegrasyonlar ve ayar alanları
- [class-hub-settings.php](../../includes/class-hub-settings.php): ayar okuma ve temizleme
- [class-hub-rest.php](../../includes/class-hub-rest.php): panel uçları
- [class-hub-loader.php](../../includes/class-hub-loader.php): kancalar ve cron adımları
- [class-hub-upgrade.php](../../includes/class-hub-upgrade.php): sürüm geçişleri
- [class-hub-changelog.php](../../includes/class-hub-changelog.php): panelde görünen sürüm notları
- [uninstall.php](../../uninstall.php): silme temizliği

## Veri modeli

| Kayıt | İçerik |
|---|---|
| `hub_entegrasyon_settings` (option) | Entegrasyon ayarları, `enabled` alanı `yes` / `no` |
| `hub_entegrasyon_logs` (option) | Son 80 işlem kaydı |
| `hub_entegrasyon_version` (option) | Son çalışan yükseltmenin sürümü |

## API uçları

Ad alanı `hub/v1`. Panel uçları yetkisiz kullanıcıya kapalıdır.

| Uç | İş |
|---|---|
| `/bootstrap` | Panel verisi |
| `/integrations/{id}/settings`, `/toggle`, `/test` | Kaydet, aç/kapa, bağlantı denemesi |
| `/catalog`, `/catalog/map`, `/catalog/pull`, `/catalog/search` | Kategori eşleme |
| `/forms`, `/forms/entries/{id}` | Form kayıtları |
| `/gib`, `/gib/sms`, `/gib/sign` | GİB taslak ve SMS onayı |
| `/marketing/mail`, `/marketing/sms` | Toplu gönderim |
| `/marketplace-orders`, `/marketplace-orders/{id}/invoice` | Pazaryeri siparişleri |
| `/shopier/webhook`, `/telegram/webhook` | Herkese açık; gizli anahtar doğrulanır |

## İş kuralları

- Gizli alanlar `clean_secret()` ile temizlenir; şifredeki özel karakterler korunur.
- Cron adımları ayrı ayrı `try/catch` içindedir. Bir servisin hatası diğerlerini durdurmaz.
- Sürüm değişince `Hub_Upgrade::maybe_run()` bir kez çalışır. 1.1.0 geçişi eski lisans kayıtlarını, kullanılmayan ortak Akbank test hesabını ve VakıfBank kart metasını siler, fatura dosyalarını taşır.
- Devre dışı bırakma yalnızca zamanlanmış görevleri temizler. Silme, verileri de kaldırır.
- `hub_license_*` adları yalnızca yükseltme ve silme temizliğinde geçer; çalışan lisans kodu yoktur.

## Yapılandırma

Ortam değişkeni yoktur. `hub_entegrasyon_registry` filtresiyle kayıt defteri genişletilir.

## PHP sürümü ve kod çalıştırma güvenliği

- En düşük sürüm `HUB_MIN_PHP` (8.2) ile [hub-entegrasyon.php](../../hub-entegrasyon.php) içinde denetlenir. Eski sürümde hiçbir modül yüklenmez.
- `Hub_Entegrasyon::php_cgi_exposed()` CVE-2024-4577 için işletim sistemi, SAPI ve sürüme bakar. Eklenti bu açığı kapatamaz, yalnızca uyarır.
- Kodda `eval`, kabuk komutu veya dosya yükleme ucu yoktur. Değişkenli `require` yolları sabit listelerden gelir. Bu kuralı koruyun.
- Yükleme klasörüne yalnızca fatura PDF'i ve koruma dosyaları yazılır. `Hub_Invoice_Row::store_pdf()` PDF olmayan veya `<?php` içeren içeriği reddeder.
- [ByteBuffer.php](../../includes/lib/webauthn/src/Binary/ByteBuffer.php) yerel olarak değiştirildi (`allowed_classes => false`). Kütüphane güncellenirse değişikliği yeniden uygulayın.

## Marka

Görünen ad **Webify Hub**. Klasör adı, metin alanı ve `hub_entegrasyon_*` kayıt adları eski haliyle kalır; değişirse kurulu sitelerde ayarlar kaybolur.

Webify W işareti üç yerde SVG olarak durur: [panel](../../admin/views/app.php), WordPress menüsü ([class-hub-admin.php](../../includes/class-hub-admin.php) içindeki `menu_icon()`) ve [README logosu](../gorseller/logo.svg). Değişirse üçünü birlikte güncelleyin.

## Yeni sürüm çıkarma

1. [hub-entegrasyon.php](../../hub-entegrasyon.php) içindeki iki sürüm numarasını ve [readme.txt](../../readme.txt) içindeki `Stable tag` değerini güncelleyin.
2. [class-hub-changelog.php](../../includes/class-hub-changelog.php) ve [CHANGELOG.md](../../CHANGELOG.md) dosyalarına aynı notları ekleyin.

## Bilinen kısıtlar

- Servis bilgileri veritabanında tutulur; veritabanı erişimi olan kişi görebilir.
- WP-Cron ziyaretle tetiklenir. Az ziyaret alan sitede gerçek sunucu cron'u önerilir.
