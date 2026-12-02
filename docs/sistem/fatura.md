# Fatura

## Amaç ve kapsam

Siparişten e-Fatura veya e-Arşiv oluşturma, PDF saklama ve durum takibi.

## Akış

```mermaid
flowchart TD
  A[Sipariş] --> B[Hub_Invoice_Row::gate]
  B -- Reddedildi --> X[Hata]
  B -- Uygun --> C[Hub_Invoice_Row::items]
  C --> D[Servis istemcisi]
  D --> E[Fatura no ve PDF]
  E --> F[Saatlik durum sorgusu]
```

## İlgili dosyalar

- [class-hub-invoice-row.php](../../includes/invoice/class-hub-invoice-row.php): ortak satırlar, ön denetim, PDF saklama
- [class-hub-invoice-service.php](../../includes/invoice/class-hub-invoice-service.php): QNB eSolutions akışı
- [class-hub-ubl.php](../../includes/invoice/class-hub-ubl.php): UBL-TR XML
- [includes/api/](../../includes/api/): servis istemcileri

## Veri modeli

Her servisin kendi metaları vardır: `_hub_invoice_no`, `_hub_invoice_uuid`, `_hub_parasut_no`, `_hub_bf_no`, `_hub_tyf_no`, `_hub_dia_no`, `_hub_kb_no`, `_hub_uy_no`, `_hub_gib_uuid`, `_hub_gib_signed`.

PDF dosyaları yükleme klasöründe, 32 karakterlik rastgele adlarla durur. PDF olmayan veya PHP kodu içeren içerik kaydedilmez.

## İş kuralları

- `gate`: TRY dışı veya sıfır tutarlı sipariş reddedilir, aynı anda ikinci kesim kilitlenir.
- `items`: ek ücretler satır olur, negatif ücretler satırlara oranla dağıtılır.
- Kupon satır toplamlarında zaten düşülmüştür, ikinci kez düşülmez.
- QNB mükellef sorgusu başarısızsa fatura durur; yanlışlıkla e-Arşiv kesilmez.
- Trendyol E-Faturam yalnızca 400, 404 ve 422 yanıtında e-Arşiv'e geçer.

## Yapılandırma

NGINX `.htaccess` okumaz. Rastgele dosya adı korur, ancak fatura klasörüne doğrudan erişimi sunucuda da kapatmak önerilir.

## Bilinen kısıtlar

- Paraşüt resmîleştirme ve PDF alma yeniden denemeleri eksiktir.
- Hepsiburada e-Faturam yanıt denetimi ve mükellef sorgusu geliştirilmelidir.
- VKN'li her alıcıya varsayılan posta kutusu etiketi gönderilir.
- KolayBi, Trendyol E-Faturam ve GİB birim fiyatı 2 haneye yuvarlar; kuruş farkı oluşabilir.
