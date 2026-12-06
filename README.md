# Laravel Authentication for Laravel

[![CI Tests](https://github.com/mixudev/package_LaravelAuthentication/actions/workflows/ci.yml/badge.svg)](https://github.com/mixudev/package_LaravelAuthentication/actions)
[![Latest Version](https://img.shields.io/github/v/tag/mixudev/package_LaravelAuthentication?label=version&color=blue)](https://github.com/mixudev/package_LaravelAuthentication/releases)
[![PHP Version](https://img.shields.io/badge/php-%5E8.2%20%7C%20%5E8.3%20%7C%20%5E8.4%20%7C%20%5E8.5-8892BF.svg)](https://php.net)
[![Laravel Version](https://img.shields.io/badge/laravel-12.x%20%7C%2013.x-FF2D20.svg)](https://laravel.com)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

Modular authentication package for Laravel applications. Package metadata allows Laravel 11.x–13.x and PHP 8.2–8.5; the current CI workflow verifies Laravel 12.x–13.x.

Dirancang untuk aplikasi web, REST API, SPA, maupun multi-tenant tanpa memodifikasi core code aplikasi host.

---

## Optional integrations

An optional integration can connect package events to `mixudev/security-defense`. It is not a required dependency of this package. See [the integration guide](docs/operations/integration-security-defense.md) before installing it.

---

## Features

| Modul & Fitur | Deskripsi Singkat |
| :--- | :--- |
| **Passkey (FIDO2 / WebAuthn)** | Login tanpa kata sandi via Touch ID, Face ID, Windows Hello, atau Security Key dengan dukungan autofill *Conditional UI*. |
| **Multi-Factor Auth (2FA / TOTP)** | Engine TOTP RFC 6238 mandiri (Google Auth, Authy, 1Password), kode pemulihan cadangan, dan fitur *Trust This Device* (30 hari). |
| **Optimasi Data Besar** | *Smart Fast-Path Credential Resolver* dan indexing komposit untuk menjaga query autentikasi tetap efisien pada dataset besar. |
| **Active Session & Device Manager** | Deteksi platform/browser/IP, pencabutan sesi jarak jauh, dan *Logout All Other Devices* dengan konfirmasi password. |
| **Granular Rate Limiting** | Throttle counter independen per fitur (`login`, `registration`, `otp`, `2fa`, `confirm_password`, `forgot_password`, dan passkey) mencegah cross-feature DoS. |
| **Adaptive CAPTCHA & Bot Protection** | Cloudflare Turnstile, Google reCAPTCHA v2/v3, dan hCaptcha dengan threshold otomatis (muncul setelah $N$ kali gagal). |
| **OAuth Social Login** | Autentikasi instan Google dan GitHub dengan layout modern yang sejajar dan responsif. |
| **Passwordless OTP Email** | Kode verifikasi sekali pakai kriptografis dengan limit percobaan dan auto-expiry. |
| **Dual UI Template & Dark Mode** | Template `split` (2 kolom) & `card` (kartu minimalis) dengan transisi mulus *light*, *dark*, dan *auto* (OS match). |
| **API authentication** | API authentication routes are available when the host configures the required API guard and optional Sanctum integration. |

---

## Panduan Instalasi Cepat

### 1. Instalasi via Composer

```bash
composer require mixudev/laravel-authentication
```

### Dependency matrix

The package's Composer dependencies are installed automatically by the command above. The following integrations are optional and are required only when their feature is enabled:

| Feature | Required package / service | Install or setup |
| :--- | :--- | :--- |
| Web login, registration, password reset, OTP, 2FA, sessions | Laravel application with database, cache, session, mail, and queue configuration | Included in Laravel; run package migrations |
| API bearer tokens | `laravel/sanctum` and `HasApiTokens` on the configured user model | `composer require laravel/sanctum`; configure `auth:sanctum` |
| Social login | `laravel/socialite` | `composer require laravel/socialite`; configure Google/GitHub credentials |
| CAPTCHA | Turnstile, reCAPTCHA, or hCaptcha account | Configure provider keys in `.env` only when CAPTCHA is enabled |
| Passkey / WebAuthn | HTTPS outside localhost and a browser with WebAuthn support | No extra Composer package; configure RP/origin correctly |
| QR code for TOTP setup | `chillerlan/php-qrcode` | Installed as a required Composer dependency |
| Asynchronous email or audit persistence | A configured Laravel queue backend and a running worker | `php artisan queue:work --queue=default,auth-audit` |
| Redis rate limiting / queue / cache | Redis extension or a supported Redis client, depending on the Laravel setup | Optional; use database/file cache for development if suitable |

The package does not require Sanctum, Socialite, CAPTCHA, Redis, or a queue worker for every installation. Install and configure only the integrations used by the enabled features. API token flows fail closed without Sanctum instead of returning unusable tokens; social routes fail closed with an installation message when Socialite is missing.

> [!NOTE]
> Untuk instalasi lokal / path repository (Monorepo), tambahkan repository path pada `composer.json` aplikasi Anda lalu jalankan `composer require mixudev/laravel-authentication:@dev`.

---

### 2. Setup Otomatis Satu Langkah *(Direkomendasikan)*

Jalankan perintah installer interaktif untuk mempublikasikan konfigurasi, migrasi, dan menyuntikkan class Tailwind CSS secara otomatis:

```bash
php artisan authentication:install
```

Atau jalankan manual jika ingin kontrol penuh:

```bash
# Publikasi konfigurasi & migrasi
php artisan vendor:publish --tag=authentication-config
php artisan vendor:publish --tag=authentication-migrations

# Jalankan migrasi database
php artisan migrate
```

---

## Panduan Update Versi Baru

Ketika package merilis pembaruan versi (bugfix, fitur baru, atau peningkatan performa), lakukan langkah berikut pada aplikasi Anda:

```bash
# 1. Tarik pembaruan package terbaru
composer update mixudev/laravel-authentication

# 2. Jalankan migrasi jika ada skema database baru
php artisan migrate

# 3. Bersihkan cache view & konfigurasi
php artisan view:clear
php artisan config:clear
```

> [!TIP]
> Jika Anda menggunakan **Mode Single-Folder Module** (`modules/Authentication/`), Anda dapat memperbarui modul dengan menjalankan `php artisan authentication:install-module --force`.

---

## Konfigurasi

Konfigurasi aktif berada di `config/authentication.php` setelah dipublikasikan. Jangan menyalin default dari README; lihat [Configuration](docs/configuration.md) dan file konfigurasi pada versi package yang terpasang.

---

## Konfigurasi

Konfigurasi aktif berada di `config/authentication.php` setelah dipublikasikan. Jangan menyalin default dari README; lihat [Configuration](docs/configuration.md) dan file konfigurasi pada versi package yang terpasang.

---

## Ringkasan Konfigurasi (`config/authentication.php`)

```php
return [
    // Model user aplikasi host; sesuaikan dengan model aplikasi Anda.
    'user_model' => \App\Models\User::class,
    'guard'      => 'web',

    // Fitur Kunci & Modul
    'features' => [
        // Passkey / WebAuthn FIDO2 Passwordless
        'passkey' => [
            'enabled'           => true,
            'rp_name'           => env('APP_NAME', 'Laravel'),
            'user_verification' => 'preferred',
            'timeout'           => 60000,
        ],

        // Multi-Factor Authentication (2FA TOTP)
        'two_factor' => [
            'enabled'      => true,
            'trust_device' => ['enabled' => true, 'duration_days' => 30],
        ],

        // Socialite OAuth (Google & GitHub)
        'social' => [
            'enabled' => true,
        ],

        // Proteksi Bot Adaptif
        'captcha' => [
            'enabled'                       => false,
            'driver'                        => 'turnstile', // 'turnstile', 'recaptcha_v2', 'hcaptcha'
            'trigger_after_failed_attempts' => 3,
        ],
    ],

    // Antarmuka & Tampilan UI
    'ui' => [
        'layout' => 'card', // 'card' atau 'split'
        'theme'  => 'auto', // 'light', 'dark', atau 'auto'
    ],
];
```

---

## Documentation

- [Getting started](docs/getting-started.md)
- [Configuration](docs/configuration.md)
- [Features](docs/features.md)
- [Passkeys / WebAuthn](docs/passkeys.md)
- [API reference](docs/api.md)
- [Customization](docs/customization.md)
- [Operations](docs/operations.md)
- [Security](docs/security.md)
- [Documentation index](docs/index.md)

Historical reports and planning documents are retained under [`docs/archive/`](docs/archive/README.md). They are not the current API or security contract.

## Development checks

```bash
composer validate --strict
composer audit
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

Passkey tests require working OpenSSL EC key generation. Cryptographic prerequisites must fail tests when unavailable; they are not silently skipped.

## Pusat Dokumentasi Lengkap (`docs/`)

Dokumentasi teknis mendalam telah disusun rapi di dalam direktori [`docs/`](docs/index.md):

* [**Getting started**](docs/getting-started.md)
* [**Configuration**](docs/configuration.md)
* [**Features**](docs/features.md)
* [**Passkeys / WebAuthn**](docs/passkeys.md)
* [**API reference**](docs/api.md)
* [**Customization**](docs/customization.md)
* [**Operations**](docs/operations.md)
* [**Security**](docs/security.md)

Historical reports remain in [`docs/archive/`](docs/archive/README.md); they are not the current contract.

---

## Standar Keamanan & Kode

* **Zero Hardcoded Coupling**: Tidak ada ketergantungan langsung ke `App\Models\User`. Semua integrasi menggunakan dependency injection dan konfigurasi terpusat.
* **Sensitive Parameter Redaction**: Semua argumen password dan secret menggunakan atribut `#[SensitiveParameter]` PHP 8.2+ untuk mencegah kebocoran pada log dan *error stack trace*.
* **Fail-Closed by Design**: Setiap anomali strategi atau channel yang tidak dikenali melempar explicit typed exceptions (`AuthenticationException`).
* **Proteksi User Enumeration**: Timing serangan enumerasi dinormalisasi agar waktu respons kredensial valid dan tidak valid bernilai konsisten.
* **Pengujian Otomatis**: Dilengkapi dengan unit & feature tests PHPUnit serta static analysis PHPStan Level 8.

```bash
# Menjalankan unit & feature tests
vendor/bin/phpunit

# Menjalankan static analysis level 8
vendor/bin/phpstan analyse
```

---

## Kontribusi dan keamanan

- [Panduan kontribusi](CONTRIBUTING.md)
- [Code of Conduct](CODE_OF_CONDUCT.md)
- [Security Policy](SECURITY.md)
- [Dokumentasi lengkap](docs/index.md)

Laporan kerentanan jangan dibuat sebagai issue publik. Gunakan prosedur pada [Security Policy](SECURITY.md).

## Lisensi

Package ini dirilis di bawah lisensi open-source [MIT License](LICENSE).
