# Ödeme

## Amaç ve kapsam

Banka ve ödeme kuruluşlarının WooCommerce ödeme yöntemleri ile dönüşlerinin doğrulanması.

## Akış

```mermaid
sequenceDiagram
  participant M as Müşteri
  participant E as Eklenti
  participant B as Banka
  M->>E: Siparişi ver
  E->>B: İmzalı form veya API isteği
  B-->>E: woocommerce_api_hub_* dönüşü
  E->>E: Ayar, sipariş, imza, tutar, para birimi denetimi
  alt Doğrulandı
    E->>M: Sipariş alındı
  else Doğrulanmadı
    E->>M: Ödeme sayfası ve hata
  end
```

## İlgili dosyalar

- [class-hub-pay-guard.php](../../includes/gateways/class-hub-pay-guard.php): ortak denetimler
- [includes/gateways/](../../includes/gateways/): ödeme yöntemleri ve [formlar](../../includes/gateways/views/)
- [includes/api/](../../includes/api/): banka istemcileri

## Hub_Pay_Guard

| Metot | İş |
|---|---|
| `available` | Bilgisi eksik veya para birimini desteklemeyen yöntemi gizler |
| `settings_or_die` | Gizli anahtar boşsa dönüşü reddeder; boş anahtarla imza herkesçe hesaplanabilir |
| `oid` | Her denemeye özgü, tahmin edilemeyen, en çok 20 karakterlik sipariş numarası |
| `find` | Siparişi meta değeri ve ödeme yöntemiyle bulur |
| `already_paid` | Ödenmiş siparişe tekrar gelen dönüşü yönlendirir |
| `back` | Sipariş durumuna dokunmadan ödeme sayfasına döner |
| `complete` | Tutarı denetleyip siparişi ödenmiş yapar |

## Veri modeli

Deneme numarası sipariş metasındadır: `_hub_tosla_oid`, `_hub_paytr_oid`, `_hub_vk_oid`, `_hub_posnet_xid`, `_hub_moka_oid` gibi.

VakıfBank kart bilgisi yalnızca `hub_vb_*` transient kaydında, şifreli, en çok 15 dakika ve tek kullanımlık durur.

## İş kuralları

- İmzasız bir dönüş sipariş durumunu değiştirmez.
- İmza karşılaştırması `hash_equals` ile yapılır.
- Vakıf Katılım'da banka sorgusu yanıt vermezse sipariş **beklemede** kalır ve elle kontrol ister.
- Kart numarası ve CVV sipariş metasına, nota veya kayda yazılmaz.

## Yeni ödeme yöntemi eklerken

1. Dönüşte sırayla `settings_or_die`, `find`, `already_paid`, imza denetimi ve `complete` kullanın.
2. Sahte dönüşle deneyin: boş imza, yanlış imza, düşük tutar, başka siparişin numarası.

## Bilinen kısıtlar

- Canlı banka hesaplarıyla uçtan uca deneme yapılmadı. Her banka kendi test ortamında denenmelidir.
- Vakıf Katılım protokolünde şifre özeti tarayıcıda görünür. Bu nedenle sonuç ayrıca banka sorgusuyla doğrulanır.
- Shopier POS dönüşünde `status` alanı imza kapsamında değildir.
