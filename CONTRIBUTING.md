# Contributing

Terima kasih sudah berkontribusi pada `mixudev/laravel-authentication`.

## Sebelum membuka issue

- Cari issue yang sudah ada.
- Sertakan versi package, PHP, Laravel, database, cache driver, dan OS.
- Untuk bug keamanan, gunakan [Security Policy](SECURITY.md), bukan issue publik.
- Jangan sertakan password, token, API key, atau data pengguna.

## Development setup

```bash
git clone https://github.com/mixudev/package_LaravelAuthentication.git
cd package_LaravelAuthentication
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse --no-progress
```

## Pull request

1. Buat branch dari `main`.
2. Gunakan Conventional Commits, misalnya `fix: preserve passkey challenge after malformed payload`.
3. Tambahkan atau perbarui test untuk perubahan perilaku.
4. Jalankan `composer validate --strict`, PHPUnit, PHPStan, `composer audit`, dan `git diff --check`.
5. Jelaskan perubahan, risiko kompatibilitas, dan langkah migrasi jika ada.

Pull request harus tetap fokus. Jangan memasukkan rahasia, dependency yang tidak perlu, atau perubahan pada aplikasi host.

## Standar keamanan

- Validasi input di trust boundary.
- Jangan log password, token, secret, atau payload autentikasi mentah.
- Pertahankan fail-closed behavior, rate limiting, atomic claim, dan proteksi replay.
- Perubahan authentication, session, OTP, 2FA, OAuth, atau passkey memerlukan regression test.
