# Giriş güvenliği ve formlar

## Amaç ve kapsam

SMS ile giriş, Passkey, Captcha, SSL yönlendirme ve iletişim formları.

## Akış

```mermaid
flowchart LR
  A[Parola] --> B{Ek doğrulama var mı?}
  B -- SMS --> C[5 dakikalık kod]
  B -- Passkey --> D[WebAuthn]
  B -- Yok --> E[Oturum]
  C --> E
  D --> E
```

## İlgili dosyalar

- [class-hub-otp.php](../../includes/class-hub-otp.php)
- [class-hub-passkey.php](../../includes/class-hub-passkey.php) ve [WebAuthn kütüphanesi](../../includes/lib/webauthn/README.md)
- [class-hub-captcha.php](../../includes/class-hub-captcha.php)
- [class-hub-ssl.php](../../includes/class-hub-ssl.php)
- [class-hub-forms.php](../../includes/class-hub-forms.php)

## Veri modeli

| Kayıt | İçerik |
|---|---|
| `hub_passkeys` (kullanıcı metası) | Kayıtlı anahtarlar |
| `hub_forms`, `hub_form_entries` (option) | Formlar ve son 500 gönderim |

## AJAX uçları

`hub_otp_verify`, `hub_otp_resend`, `hub_passkey_create_args`, `hub_passkey_create`, `hub_passkey_login_args`, `hub_passkey_login`, `hub_passkey_verify`, `hub_form_submit`.

## İş kuralları

- SMS kodu 300 saniye geçerlidir. Tekrar gönderim 60 saniye, yanlış deneme 5, kullanıcı başına saatlik kod 8 ile sınırlıdır.
- Passkey HTTPS ister (`localhost` hariç).
- Formlarda gizli tuzak alanı bot gönderimlerini eler. Form `[hub_form id="…"]` kısa koduyla eklenir.

## Bilinen kısıtlar

Form gönderimleri kişisel veri içerebilir. Aydınlatma metni ve saklama süresi site sahibinin sorumluluğundadır.
