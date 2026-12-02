# Kargo

## Amaç ve kapsam

Gönderi oluşturma, etiket, takip, iptal ve sepette kargo ücreti.

## Akış

```mermaid
flowchart TD
  A[Sipariş durumu değişti veya düğmeye basıldı] --> B{Kargo gerekli mi?}
  B -- Hayır --> Z[İşlem yok]
  B -- Evet --> C[Firmayı seç]
  C --> D{Kapıda ödeme ve Navlungo değil mi?}
  D -- Evet --> H[Hata kaydı]
  D -- Hayır --> E[Gönderi oluştur]
  E --> F[Takip numarası]
  F --> G[Saatlik takip]
```

## İlgili dosyalar

- [class-hub-loader.php](../../includes/class-hub-loader.php): `create_shipment_for_order`, `needs_carrier`, `chosen_carrier`, `cron_carriers`
- [class-hub-place.php](../../includes/class-hub-place.php): il, ilçe ve teslim durumu çözümü
- [class-hub-shipping-method.php](../../includes/shipping/class-hub-shipping-method.php): kargo ücreti
- [includes/api/](../../includes/api/): firma istemcileri

## Veri modeli

Sipariş metaları: `_hub_carrier`, `_hub_tracking`, `_hub_track_status`, `_hub_label`, `_hub_dhl_ref`, `_hub_dhl_zpl`, `_hub_dhl_status`.

## İş kuralları

- WooCommerce'te il `state`, ilçe `city` alanındadır. Her istemci `Hub_Place::il()` ve `Hub_Place::ilce()` kullanmalıdır.
- Otomatik gönderi yalnızca seçilen firmada açılır. Mağazadan teslim, sanal ürün ve pazaryerinin gönderdiği siparişler atlanır.
- Kapıda ödeme tutarını yalnızca Navlungo iletir. Diğerleri engellenir; `hub_allow_cod_without_collection` filtresi bunu açar.
- Takip görevi son 45 günün siparişlerinden, firma başına en çok 25 sorgu yapar.
- İptal, iade veya kayıp gönderi siparişi tamamlandı yapmaz.

## Yapılandırma

PHP `soap` eklentisi Aras, PTT ve Yurtiçi için gereklidir.

## Bilinen kısıtlar

- Aras takibi çalışmaz: kullanılan sorgu metodu servis tanımında yoktur.
- Aras, PTT ve Yurtiçi istekleri resmî servis tanımlarına göre denetlendi. Canlı hesapla gönderim yapılmadı; başarı kodları gerçek yanıtla doğrulanmalıdır.
- DHL takibinde sorgu sınırı, iptalde takip numarasının silinmesi, PTT barkod sayacının eşzamanlı kullanımı ve Kolay Gelsin bağlantı testi açık işlerdir.
