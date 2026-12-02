# Mağaza modülleri

## Amaç ve kapsam

Çiçekçi teslimatı, havale indirimi, indirim kuralları, ek ürün satışı, toplu fiyat ayarlama ve analitik kodları.

## İlgili dosyalar

- [class-hub-cicekci.php](../../includes/class-hub-cicekci.php)
- [class-hub-havale.php](../../includes/class-hub-havale.php)
- [class-hub-discount.php](../../includes/class-hub-discount.php)
- [class-hub-addon.php](../../includes/class-hub-addon.php)
- [class-hub-price-adjust.php](../../includes/class-hub-price-adjust.php)
- [class-hub-analytics.php](../../includes/class-hub-analytics.php)

## Veri modeli

- `_hub_addons` (ürün metası): ek ürün, etiket, özel fiyat
- `_hub_cicek_date`, `_hub_cicek_slot` (sipariş kalemi metası): teslimat günü ve saati
- `hub_price_adjust_log` (option): geri alınabilir fiyat işlemleri

## İş kuralları

- Ek ürünün özel fiyatı sepette ana ürün varken, ana ürün başına bir adet için geçerlidir. Tarayıcıdan gelen fiyata güvenilmez.
- İndirim ve fiyat ayarlama ürünü sıfır veya eksi fiyata düşürmez. Bir işlem iki kez geri alınmaz.
- Kapalı gün, hazırlık süresi, son saat ve kapasite sunucuda denetlenir.
- Özel baş ve alt bölüm kodu yalnızca `unfiltered_html` yetkisiyle ham kaydedilir.

## Bilinen kısıtlar

Çok büyük kategorilerde toplu fiyat ayarlama PHP süre sınırına takılabilir.
