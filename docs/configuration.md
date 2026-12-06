# Configuration

The package configuration is published to `config/authentication.php`. Review the published file in the host application; this page documents the options exposed by the package source.

## Core settings

```php
'enabled' => true,
'guard' => 'web',
'user_model' => \App\Models\User::class,
```

`user_model` must point to the host application's authenticatable model. `guard` selects the Laravel guard used by the package. Set `enabled` to `false` only when the package routes and guard integration should be disabled.

## Database

The `database` section controls whether package migrations are loaded, the configured user ID type, and package table names. The source defaults are:

```php
'database' => [
    'load_migrations' => true,
    'user_id_type' => 'bigint',
    'table_names' => [
        'attempts' => 'authentication_attempts',
        'login_histories' => 'authentication_login_histories',
        'password_histories' => 'authentication_password_histories',
        'two_factor' => 'authentication_two_factors',
        'devices' => 'authentication_devices',
        'sessions' => 'authentication_sessions',
        'passkeys' => 'authentication_passkeys',
        'lockouts' => 'authentication_account_lockouts',
    ],
],
```

Change table names before publishing or before running package migrations in a new application. If the host manages migrations manually, review `load_migrations` and the migration files together.

## Feature switches

The configuration exposes switches for registration, password reset, OTP, two-factor authentication, social login, passkeys, CAPTCHA, session management, account lockout, audit logging, and rate limiting. Do not enable an integration only because its switch exists: configure its provider and host dependencies first.

Inspect the exact current keys before changing them:

```bash
php artisan config:show authentication
```

If the host Laravel version does not provide `config:show`, inspect the published `config/authentication.php` directly.

## Queue and mail

The source configuration includes mail queue settings:

```php
'mail' => [
    'queue' => true,
    'queue_connection' => null,
    'queue_name' => 'default',
],
```

When queueing is enabled, the host application must run a worker for the configured connection and queue. A typical worker command is:

```bash
php artisan queue:work --queue=default
```

Use the host application's queue configuration and deployment process as the authority for worker supervision.

## Security headers

The package exposes configurable response headers under `authentication.security.headers`:

```php
'headers' => [
    'enabled' => true,
    'content_type_options' => 'nosniff',
    'frame_options' => 'SAMEORIGIN',
    'referrer_policy' => 'no-referrer',
    'hsts' => [
        'enabled' => false,
        'max_age' => 31536000,
        'include_subdomains' => true,
        'preload' => false,
    ],
    'content_security_policy' => null,
],
```

HSTS is emitted only for secure requests and is disabled by default. Enable it only after confirming that the complete host domain and its subdomains are HTTPS-ready. CSP is disabled by default because the host's views and assets determine a safe policy.

## Secrets

OAuth client credentials and CAPTCHA keys are configured through environment-backed values in the published configuration. Do not commit real credentials, put secrets in route parameters, or include them in logs and issue reports.

## Configuration verification

After changing configuration:

```bash
php artisan config:clear
php artisan authentication:health
php artisan route:list
```

For package development, run the repository checks:

```bash
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

---

[Documentation index](index.md) · [README](../README.md) · [Security policy](../SECURITY.md)
