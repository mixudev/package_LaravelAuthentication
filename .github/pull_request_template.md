## Perubahan

- 

## Alasan

- 

## Verifikasi

- [ ] `composer validate --strict`
- [ ] `vendor/bin/phpunit`
- [ ] `vendor/bin/phpstan analyse --no-progress`
- [ ] `composer audit`
- [ ] `git diff --check`

## Keamanan dan kompatibilitas

- [ ] Tidak ada secret atau data sensitif.
- [ ] Perubahan auth/session/OTP/2FA/OAuth/passkey memiliki regression test.
- [ ] Breaking change dan migration step sudah didokumentasikan.
