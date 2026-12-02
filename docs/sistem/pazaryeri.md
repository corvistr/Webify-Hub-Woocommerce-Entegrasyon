# Pazaryeri ve katalog

## Amaç ve kapsam

Trendyol, Hepsiburada, Çiçeksepeti, Amazon, n11, idefix ve Shopier ile ürün, stok, fiyat ve sipariş eşitlemesi.

## Akış

```mermaid
flowchart LR
  U[Ürün veya stok değişti] --> K[Kanal kuyruğu] --> F[hub_*_flush] --> P[Pazaryeri]
  P --> C[Saatlik görev veya Shopier webhook] --> S[WooCommerce siparişi]
  S --> T[Fatura ve kargo bilgisi] --> P
```

## İlgili dosyalar

- [includes/marketplace/](../../includes/marketplace/): kanal eşitlemeleri
- [class-hub-market-kit.php](../../includes/marketplace/class-hub-market-kit.php): kuyruk, tekrar denetimi, stok ve bildirim kuralları
- [class-hub-marketplace-desk.php](../../includes/class-hub-marketplace-desk.php): sipariş ekranı
- [class-hub-catalog.php](../../includes/class-hub-catalog.php) ve [includes/catalog/](../../includes/catalog/): kategori eşleme ve ürün gönderimi

## Veri modeli

Kategori tabloları:

| Tablo | Alanlar |
|---|---|
| Uzak kategoriler | `id`, `channel`, `remote_id`, `name`, `path`; `(channel, remote_id)` tekil |
| Eşlemeler | `term_id`, `channel`, `remote_id`, `label`; birincil anahtar `(term_id, channel)` |

Sipariş metaları: `_hub_ty_order`, `_hub_hb_order`, `_hub_cs_order`, `_hub_az_order`, `_hub_idf_order`, `_hub_shopier_order`.

## İş kuralları

- Aynı uzak sipariş ikinci kez aktarılmaz.
- Pazaryerinin gönderdiği siparişte (ör. Amazon FBA) stok düşmez, müşteriye SMS gitmez, kargo açılmaz.
- Amazon'da bekleyen ve boş siparişler aktarılmaz.
- Shopier webhook anahtarsız kabul edilmez. «Bağlantıyı dene», anahtarı bilinmeyen eski webhook'ları silip yeniden kurar.

## Bilinen kısıtlar

- Fatura ve takip bildirimi sorgu sınırı nedeniyle yoğun mağazada gecikebilir.
- Hepsiburada ve Çiçeksepeti sipariş çekimi 50 kayıtla sınırlıdır.
- Hepsiburada'da tek satırın iptali bütün siparişi iptal eder. Çiçeksepeti iptalleri aktarılmaz.
- Shopier varyasyon eşleşmesi ve içe aktarılan siparişlerde KDV ayrıntısı geliştirilmelidir.
- Stok takibi kapalı ürünler Trendyol, Hepsiburada ve Çiçeksepeti'ne varsayılan adetle gider.
