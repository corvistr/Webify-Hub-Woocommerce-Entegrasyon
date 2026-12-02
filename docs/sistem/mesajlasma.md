# Mesajlaşma

## Amaç ve kapsam

SMS, Telegram, işlemsel e-posta ve toplu gönderim.

## Akış

```mermaid
flowchart LR
  O[Sipariş olayı] --> S[Hub_Sms] --> G[SMS servisi]
  O --> T[Telegram]
  M[wp_mail] --> K[Hub_Mail_Kit] --> E[E-posta servisi]
```

## İlgili dosyalar

- [class-hub-sms.php](../../includes/class-hub-sms.php)
- [class-hub-api-telegram.php](../../includes/api/class-hub-api-telegram.php)
- [class-hub-mail-kit.php](../../includes/class-hub-mail-kit.php): Content-Type, Cc ve Bcc
- [class-hub-api-smtp.php](../../includes/api/class-hub-api-smtp.php)

## API uçları

- `POST hub/v1/telegram/webhook`: `x-telegram-bot-api-secret-token` başlığı doğrulanır.
- `hub/v1/marketing/mail` ve `hub/v1/marketing/sms`: yalnızca yetkili kullanıcı.

## İş kuralları

- Telegram grubu, `group_command()` tarafından üretilen ve mağaza yöneticisine bağlı imzalı `/grup` komutuyla kaydedilir.
- Cc ve Bcc alıcıları ayrı kopya alır; gizli alıcı görünmez.
- SMS doğrulama kodu sipariş notuna yazılmaz.

## Bilinen kısıtlar

- Toplu gönderimde izin ve İYS süzgeci yoktur, gönderim eşzamanlı çalışır.
- Mailjet konu değişkenleri ve yedek gönderimi, Mutlucell HTTP durumu, Verimor karakter kodlaması, boş SMS iş numarası ve SES gönderen adı tırnaklaması açık işlerdir.
