<?php

declare(strict_types=1);

/**
 * Konfigurasi Package Autentikasi Laravel.
 *
 * Semua opsi didefinisikan langsung di sini (tidak lewat env) supaya
 * konfigurasi mudah dibaca, di-review, dan konsisten di semua environment.
 * env() hanya dipakai untuk kredensial rahasia yang memang wajib berbeda
 * per environment (OAuth client id/secret, CAPTCHA keys).
 */

return [

    // Saklar utama package. Kalau false, semua route & guard auth ditolak.
    'enabled' => true,

    // Guard default Laravel yang dipakai (web, api, sanctum, dst).
    'guard' => 'web',

    // Model user yang dipakai untuk autentikasi.
    'user_model' => \App\Models\User::class,

    /*
    |--------------------------------------------------------------------------
    | Konfigurasi Database & Tabel Migrasi
    |--------------------------------------------------------------------------
    | Pengguna package dapat mengkustomisasi nama tabel tanpa perlu mem-fork
    | repository. load_migrations dapat diset false jika migrasi dikelola manual.
    */
    'database' => [
        'load_migrations' => true,

        // Must match the host users table primary key: bigint, uuid, or ulid.
        'user_id_type' => 'bigint',

        'table_names' => [
            'attempts'           => 'authentication_attempts',
            'login_histories'    => 'authentication_login_histories',
            'password_histories' => 'authentication_password_histories',
            'two_factor'         => 'authentication_two_factors',
            'devices'            => 'authentication_devices',
            'sessions'           => 'authentication_sessions',
            'passkeys'           => 'authentication_passkeys',
            'lockouts'           => 'authentication_account_lockouts',
            'social_identities'  => 'authentication_social_identities',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Pengiriman Email Asinkron (Queue)
    |--------------------------------------------------------------------------
    | Kontrol apakah email OTP/new-device dikirim via queue worker (async)
    | atau langsung/synchronous.
    |
    | DEFAULT: false (synchronous) - Email dikirim langsung tanpa queue worker.
    |          Cocok untuk aplikasi kecil-menengah dan development.
    |
    | PRODUCTION HIGH-TRAFFIC: Set true + jalankan queue worker untuk performa:
    |   php artisan queue:work
    |
    | NOTE: Jika diset true, WAJIB ada queue worker yang jalan. Tanpa worker,
    |       email tidak akan terkirim sama sekali.
    */
    'mail' => [
        'queue'            => true,  // true = queue (default background worker untuk stabilitas), false = sync (instant)
        'queue_connection' => null,  // null = ikuti default queue connection
        'queue_name'       => 'default',
    ],

    /*
    |--------------------------------------------------------------------------
    | Strategi Login
    |--------------------------------------------------------------------------
    | Pilihan strategi yang tersedia:
    | - username_or_email : deteksi otomatis, login pakai username ATAU email
    | - email_password    : wajib format email
    | - username_password : hanya cocokkan kolom username
    | - custom_identifier : cocokkan kolom custom (mis. employee_id)
    */
    'login' => [
        // Strategi yang aktif secara default
        'default_strategy' => 'username_or_email',

        'strategies' => [
            'username_or_email' => \Vendor\LaravelAuthentication\Strategies\UsernameOrEmailStrategy::class,
            'email_password'    => \Vendor\LaravelAuthentication\Strategies\EmailPasswordStrategy::class,
            'username_password' => \Vendor\LaravelAuthentication\Strategies\UsernamePasswordStrategy::class,
            'custom_identifier' => \Vendor\LaravelAuthentication\Strategies\CustomIdentifierStrategy::class,
            'passkey'           => \Vendor\LaravelAuthentication\Strategies\PasskeyAuthenticationStrategy::class,
        ],

        // Mapping nama kolom di database
        'identifiers' => [
            'username_column' => 'username',
            'email_column'    => 'email',
            'custom_column'   => 'employee_id',
            'password_column' => 'password',
        ],

        // Normalisasi huruf besar/kecil & spasi pada identifier saat login
        'normalize_identifiers' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Kebijakan Password
    |--------------------------------------------------------------------------
    | Aturan kekuatan password, rehash otomatis, dan pencegahan pemakaian
    | ulang password lama.
    */
    'password' => [
        // Rehash otomatis ke algoritma terbaru (Argon2id/Bcrypt) saat login
        'rehash' => true,

        'validation_rules' => [
            'min_length'         => 12,    // Minimal jumlah karakter
            'require_uppercase'  => true,   // Wajib ada huruf besar
            'require_lowercase'  => true,   // Wajib ada huruf kecil
            'require_mixed_case' => true,   // @deprecated gunakan require_uppercase + require_lowercase terpisah
            'require_numbers'    => true,   // Wajib ada angka
            'require_symbols'    => true,   // Wajib ada karakter spesial
            'symbols_charset'    => '@$!%*#?&_-+=[]{}|;:,.<>', // Karakter spesial yang diizinkan
         ],

        'history' => [
            'enabled'  => true, // Aktifkan pengecekan riwayat password
            'remember' => 5,     // Jumlah password lama yang tidak boleh dipakai ulang
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Keamanan & Proteksi Abuse
    |--------------------------------------------------------------------------
    | Rate limiting granular per fitur, lockout akun, proteksi enumerasi,
    | CAPTCHA adaptif, dan notifikasi device baru.
    */
    'security' => [
        // Selalu balas pesan & waktu error yang sama agar user/email tidak bisa ditebak
        'user_enumeration_protection' => true,

        // Rate limiting terpisah dan granular per fitur auth
        'rate_limits' => [
            'login' => [
                'enabled'              => true,
                'max_attempts'         => 5,
                'decay_minutes'        => 1,
                'strategy'             => 'composite', // 'ip', 'identifier', atau 'composite'
                'challenge_threshold'  => 3,           // Soft limit: require challenge after this (0 = disabled)
                'challenge_token_ttl'  => 300,         // Challenge token TTL in seconds (5 minutes)
            ],
            'registration' => [
                'enabled'       => true,
                'max_attempts'  => 5,
                'decay_minutes' => 60,
                'strategy'      => 'ip',
            ],
            'otp_request' => [
                'enabled'       => true,
                'max_attempts'  => 10,
                'decay_minutes' => 5,
                'strategy'      => 'ip', // IP-only: per-identifier cooldown (auth_otp_throttle) handles same-identifier reuse;
                                         // this bucket defends against rotating-identifier flood from one IP.
            ],
            'otp_verify' => [
                'enabled'       => true,
                'max_attempts'  => 5,
                'decay_minutes' => 10,
                'strategy'      => 'composite',
            ],
            'forgot_password' => [
                'enabled'       => true,
                'max_attempts'  => 3,
                'decay_minutes' => 60,
                'strategy'      => 'composite',
            ],
            'two_factor' => [
                'enabled'       => true,
                'max_attempts'  => 5,
                'decay_minutes' => 5,
                // Composite (user+IP): mencegah attacker dengan pending token
                // dari user tertentu membanjiri percobaan dari banyak IP — tetap
                // mengunci per-user, sementara user valid di IP baru tidak diblokir total.
                'strategy'      => 'composite',
            ],
            'two_factor_user' => [
                'enabled'       => true,
                'max_attempts'  => 5,
                'decay_minutes' => 15,
                'strategy'      => 'identifier',
            ],
            'passkeys' => [
                'enabled'       => true,
                'max_attempts'  => 60,
                'decay_minutes' => 1,
                // Anti cache-flooding pada passkey loginOptions
                // (challenge disimpan di cache 5 menit per request).
                'strategy'      => 'ip',
            ],
            'passkey_login' => [
                'enabled'       => true,
                'max_attempts'  => 10,
                'decay_minutes' => 5,
                // Assertion verification lakukan crypto WebAuthn mahal per request — batas ketat.
                'strategy'      => 'ip',
            ],
            'passkey_manage' => [
                'enabled'       => true,
                'max_attempts'  => 20,
                'decay_minutes' => 5,
                // Per-user pendaftaran passkey baru.
                'strategy'      => 'composite',
            ],
            'social' => [
                'enabled'       => true,
                'max_attempts'  => 20,
                'decay_minutes' => 5,
                // IP-only: protect provider OAuth redirect flood dan circuit-breaker exhaustion.
                'strategy'      => 'ip',
            ],
            'session_manage' => [
                'enabled'       => true,
                'max_attempts'  => 20,
                'decay_minutes' => 5,
                'strategy'      => 'composite',
            ],
            'two_factor_setup' => [
                'enabled'       => true,
                'max_attempts'  => 20,
                'decay_minutes' => 5,
                'strategy'      => 'composite',
            ],
            'confirm_password' => [
                'enabled'       => true,
                'max_attempts'  => 5,
                'decay_minutes' => 1,
                'strategy'      => 'composite',
            ],
            'password_reset' => [
                'enabled'       => true,
                'max_attempts'  => 5,
                'decay_minutes' => 10,
                // Composite (email+IP): membatasi brute force submit password baru.
                // Token tunggal tidak bisa direplay karena token broker sekali pakai,
                // tapi bucket ini menghentikan attacker yang mencoba banyak token.
                'strategy'      => 'composite',
            ],
        ],

        // Enterprise abuse policy uses independent budgets for every login request.
        // Each dimension is an independent budget; never combine them into one key.
        'abuse_policy' => [
            'enabled' => true,
            'dimensions' => [
                'account' => [
                    'max_attempts' => 20,
                    'decay_minutes' => 5,
                ],
                'account_ip' => [
                    'max_attempts' => 5,
                    'decay_minutes' => 1,
                ],
                'network' => [
                    'max_attempts' => 100,
                    'decay_minutes' => 1,
                ],
                'global' => [
                    'max_attempts' => 1000,
                    'decay_minutes' => 1,
                ],
            ],
        ],

        // CAPTCHA / Bot Protection Adaptif
        /*
        | Safety net per-IP untuk SEMUA route package. Batas atas (floor), bukan
        | pengganti bucket per fitur yang lebih ketat dan per-identifier.
        | Set max_attempts = 0 untuk menonaktifkan global throttle.
        */
        'global_throttle' => [
            'max_attempts'  => 120,
            'decay_minutes' => 1,
        ],

        /*
        | Trusted proxies (opsional, default kosong = forwarded headers diabaikan).
        |
        | Package membaca alamat klien untuk rate limit, lockout, device trust,
        | dan 2FA. Alamat diambil dari TCP peer (REMOTE_ADDR) KECUALI peer terdaftar
        | di daftar ini. X-Forwarded-For / X-Real-IP / Client-IP adalah header yang
        | dikendalikan penyerang, jadi jangan isi dengan '0.0.0.0/0' atau '*'.
        |
        | Contoh: ['10.0.0.10', '172.16.0.0/12', '2001:db8::/32']
        */
        'trusted_proxies' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AUTH_TRUSTED_PROXIES', ''))
        ))),

        'captcha' => [
            'enabled'                       => true,
            'driver'                        => 'turnstile', // 'turnstile', 'recaptcha_v2', 'recaptcha_v3', 'hcaptcha'
            'trigger_after_failed_attempts' => 3,           // 0 = selalu minta, >0 = baru minta setelah N kali gagal
            'site_key'                      => env('AUTH_CAPTCHA_SITE_KEY', ''),
            'secret_key'                    => env('AUTH_CAPTCHA_SECRET_KEY', ''),
        ],

        // Notifikasi login dari perangkat/lokasi baru
        'new_device_notification' => [
            'enabled'          => true,
            'mail_subject'     => null, // null = default: '{AppName} — Deteksi Masuk dari Perangkat Baru'
            'include_location' => true,
        ],

        'account_lockout' => [
            'enabled'               => true, // Kunci akun setelah gagal berkali-kali
            'max_failed_attempts'   => 5,
            'lockout_duration_mins' => 15,
            'auto_unlock'           => true,  // Buka kunci otomatis setelah durasi habis
        ],

        'session' => [
            'regenerate_on_login'         => true, // Ganti session ID tiap login (cegah fixation)
            'invalidate_on_logout'        => true, // Hapus session saat logout
            'session_fixation_protection' => true,
        ],

        /*
        | Security headers yang dikirim EnsureSessionSecurity ke route auth.
        | Nilai null atau string kosong berarti header tidak dikirim.
        | HSTS hanya dikirim pada request HTTPS.
        */
        'headers' => [
            'enabled'              => true,
            'content_type_options' => 'nosniff',
            'frame_options'        => 'SAMEORIGIN',
            'referrer_policy'      => 'no-referrer',

            'hsts' => [
                'enabled'            => false, // aktifkan hanya jika seluruh trafik sudah HTTPS
                'max_age'            => 31536000,
                'include_subdomains' => true,
                'preload'            => false,
            ],

            // Contoh ketat: "default-src 'self'; frame-ancestors 'none'".
            // Hati-hati: CSP ketat dapat memblokir inline style/script pada view bawaan.
            'content_security_policy' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fitur Autentikasi
    |--------------------------------------------------------------------------
    | Nyala/matikan fitur besar dengan satu flag. Route & controller yang
    | tidak dipakai otomatis ditolak saat fiturnya nonaktif.
    */
    'features' => [

        // Registrasi user baru (Web & API)
        'registration' => [
            'enabled'                  => true,
            'auto_login_on_register'   => false, // Langsung login setelah daftar
            'require_email_verify'     => true,  // Wajib verifikasi email dulu
            'verification_email'       => true,  // Kirim tautan verifikasi saat registrasi
            'verification_ttl_minutes' => 60,    // Masa berlaku tautan verifikasi (menit)
        ],

        // Lupa & reset password (Web & API)
        'forgot_password' => [
            'enabled' => true,
        ],

        // Login via OTP / tanpa password (Web & API)
        'otp' => [
            'enabled'          => true,
            'length'           => 6,        // Jumlah digit/karakter OTP
            'expiry_minutes'   => 10,       // Masa berlaku OTP
            'max_attempts'     => 3,        // Maksimal percobaan verifikasi
            'throttle_seconds' => 60,       // Jeda minimal sebelum kirim ulang OTP
            'type'             => 'numeric', // 'numeric' atau 'alphanumeric'

            // Pengiriman email OTP otomatis
            'send_email'    => true,
            'email_subject' => null, // null = pakai default: '{Nama App} — Kode Verifikasi Masuk (OTP)'
            'email_view'    => 'authentication::emails.otp',

            // Batas agregat pengiriman email OTP (anti open-relay saat rotasi IP/identifier)
            'send_budgets' => [
                'domain' => [
                    'max'            => 50,
                    'window_minutes' => 5,
                ],
                'global' => [
                    'max'            => 500,
                    'window_minutes' => 5,
                ],
                'cache_store' => null, // null = ikuti default cache store
            ],
        ],

        // Multi-Factor Authentication (MFA / 2FA TOTP RFC 6238 & Backup Codes)
        'two_factor' => [
            'enabled'             => true,
            'digits'              => 6,
            'period'              => 30,
            'window'              => 1, // Clock drift tolerance (+-1 step = +-30s)
            'backup_codes_count'  => 8,
            'issuer'              => env('APP_NAME', 'Laravel'),

            // Budget kegagalan 2FA per-user lintas IP & eskalasi lockout
            'identifier_global_rate_limit' => true,
            'user_failure_max_attempts'    => 5,
            'user_failure_decay_minutes'   => 15,
            'lockout_threshold'            => 10,
            'lockout_minutes'              => 15,
            'lockout_escalation_factor'    => 2,
            'lockout_max_minutes'          => 1440,

            // Fitur Remember This Device untuk bypass 2FA pada perangkat terpercaya
            'trust_device' => [
                'enabled'          => true,
                'duration_days'    => 30,
                'cookie_name'      => 'auth_trusted_device',
                // false = device tetap dipercayai selama durasi 30 hari meskipun user logout.
                // true = device trust dicabut saat user logout (harus 2FA lagi di login berikutnya).
                'revoke_on_logout' => false,
            ],

            // TTL token pending 2FA untuk alur API stateless (menit).
            // Token ini single-use; TTL pendek membatasi window serangan.
            'pending_token_ttl_minutes' => 10,
        ],

        // Konfirmasi Password untuk Aksi Sensitif (Re-authentication)
        'confirm_password' => [
            'enabled'         => true,
            'timeout_seconds' => 900, // 15 menit
        ],

        // Manajemen Sesi & Perangkat Aktif
        'session_management' => [
            'enabled'             => true,
            'max_active_sessions' => 5, // 0 = tidak dibatasi
        ],

        // Login sosial / OAuth via Laravel Socialite (Web & API)
        'social' => [
            'enabled'                           => true,
            'auto_register'                     => false, // Buat user baru otomatis jika belum terdaftar
            'strict_email_verification'         => true,  // Tolak pengaitan akun lokal jika OAuth provider tidak mengonfirmasi email_verified
            'link_requires_verified_local_email' => true, // Wajib email lokal terverifikasi sebelum menautkan provider
            'explicit_link_flow'                => true,  // Wajib alur konfirmasi penautan eksplisit untuk akun lokal yang belum tertaut
            'link_token_ttl_minutes'            => 30,    // Masa berlaku token konfirmasi penautan (menit)

            'providers' => [
                'google' => [
                    'enabled' => true,
                    // Kredensial rahasia — WAJIB lewat env, jangan hardcode
                    'client_id'     => env('GOOGLE_CLIENT_ID'),
                    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
                    'redirect'      => env('APP_URL') . '/auth/google/callback',
                    'scopes'        => ['openid', 'profile', 'email'],
                ],
                'github' => [
                    'enabled' => true,
                    // Kredensial rahasia — WAJIB lewat env, jangan hardcode
                    'client_id'     => env('GITHUB_CLIENT_ID'),
                    'client_secret' => env('GITHUB_CLIENT_SECRET'),
                    'redirect'      => env('APP_URL') . '/auth/github/callback',
                    'scopes'        => ['user:email', 'read:user'],
                ],
            ],
        ],

        // Passkey / WebAuthn FIDO2 Passwordless Authentication (Web & API)
        'passkey' => [
            'enabled'           => true,
            'rp_name'           => env('APP_NAME', 'Laravel'),
            'rp_id'             => null, // null = auto detect host
            'user_verification' => 'preferred', // 'required', 'preferred', 'discouraged'
            'attestation'       => 'none', // 'none', 'indirect', 'direct', 'enterprise'
            'timeout'           => 60000, // 60 detik
        ],
    ],

    // Tujuan redirect setelah aksi autentikasi berhasil
    'redirects' => [
        'login'          => '/dashboard',
        'register'       => '/dashboard',
        'logout'         => '/login',
        'password_reset' => '/login',
        'two_factor'     => '/dashboard',
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Log
    |--------------------------------------------------------------------------
    | Mencatat event autentikasi (sukses, gagal, lockout). Field sensitif
    | seperti password/token otomatis disamarkan.
    */
    'audit' => [
        'enabled'          => true,
        'driver'           => 'database', // 'database', 'log', atau 'null'
        'log_channel'      => 'stack',
        'queue'            => true, // true = persist audit asynchronously via queue
        'queue_connection' => null, // null = default queue connection
        'queue_name'       => 'auth-audit',
        'queue_fallback'   => 'sync', // 'sync' = write inline if dispatch fails; 'log' = log only
        'retention_days'   => 90, // Konsumen: php artisan authentication:prune (hapus attempts/login_histories/password_histories lebih tua dari N hari)
    ],

    // Listener bawaan package untuk menulis audit trail ke log (opsional).
    // Host application bisa set false dan daftarkan listener kustomnya sendiri.
    'listeners' => [
        'default_audit_enabled' => false,
    ],

    /*
    |---------------------------------------------------------------------------
    | Integrasi Security Defense (mixudev/security-defense)
    |---------------------------------------------------------------------------
    | Auto-detect package mixudev/security-defense dan tampilkan perintah
    | setup integrasi jika package terdeteksi namun bridge subscriber
    | belum terpasang.
    */
    'security_defense' => [
        'auto_detect' => true, // Set false untuk disable detection hint
        'bridge_hint' => 'php artisan auth:sync',
    ],

    // Route bawaan package untuk Web (session) dan API (token)
    'routes' => [
        'web' => [
            'enabled' => true,
            // URL prefix untuk seluruh route web package, mis. 'account' -> /account/login
            'prefix'  => '',
            /*
            | Prefix nama route web package. Kosong berarti nama Laravel standar
            | seperti 'login' dan 'password.reset'. Isi misalnya 'authentication.'
            | bila host ingin mengisolasi route package dari route aplikasinya.
            */
            'route_name_prefix' => '',
            // EnsureSessionSecurity menambahkan security headers (nosniff,
            // X-Frame-Options, Referrer-Policy) ke semua halaman auth package.
            'middleware' => ['web', 'authentication.session-security', 'authentication.throttle'],
        ],
        'api' => [
            'enabled'    => true,
            'prefix'     => 'api/v1/auth',
            /*
            | Middleware autentikasi untuk route API yang butuh user login.
            |
            | WAJIB berisi minimal satu middleware yang benar-benar mengautentikasi
            | (auth, auth:sanctum, auth.basic, auth.session). Nilai kosong membuat
            | route logout, sessions, passkey management, confirm-password, dan 2FA
            | management terbuka untuk anonymous. Package melempar
            | AuthenticationConfigurationException saat boot bila daftar ini kosong
            | atau tidak mengautentikasi.
            */
            'auth_middleware' => ['auth:sanctum'],
            'middleware'     => ['api', 'authentication.session-security', 'authentication.throttle'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | View Kustom (Bring-Your-Own-UI)
    |--------------------------------------------------------------------------
    | Arahkan ke view Blade sendiri jika tidak mau pakai tampilan bawaan
    | package, mis. 'login' => 'auth.login'.
    */
    'views' => [
        'login'                => 'authentication::pages.auth.login',
        'register'             => 'authentication::pages.auth.register',
        'confirm_password'     => 'authentication::pages.auth.confirm-password',
        'forgot_password'      => 'authentication::pages.password.forgot-password',
        'reset_password'       => 'authentication::pages.password.reset-password',
        'otp_request'          => 'authentication::pages.otp.request',
        'otp_verify'           => 'authentication::pages.otp.verify',
        'otp_email'            => 'authentication::emails.otp', // @deprecated gunakan features.otp.email_view
        'two_factor_challenge' => 'authentication::pages.two-factor.challenge',
        'two_factor_setup'     => 'authentication::pages.two-factor.setup',
        'sessions'             => 'authentication::pages.sessions.index',
        'verify_email'        => 'authentication::pages.auth.verify-email',
        'new_device_email'     => 'authentication::emails.new-device',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tampilan & Layout
    |--------------------------------------------------------------------------
    | layout : 'card' (kartu tengah minimalis) atau 'split' (2-kolom)
    | theme  : 'light', 'dark', atau 'auto'
    | brand  : nama, tagline, dan logo yang tampil di halaman auth
    */
    'ui' => [
        'layout' => 'card',
        'theme'  => 'auto',

        'brand_name'    => env('APP_NAME', 'Laravel'), // Ikut nama aplikasi host
        'brand_tagline' => 'Portal Autentikasi & Masuk Akun',
        'brand_badge'   => null, // @deprecated key belum dipakai — brand pakai brand_name/logo_url/tagline
        'logo_url'      => null,

        // Pakai aset Vite dari aplikasi host (false = pakai CDN fallback)
        'use_vite' => true,
    ],

];