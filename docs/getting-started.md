# Getting started

This guide installs `mixudev/laravel-authentication` in a Laravel application.

## Requirements

The package manifest currently allows PHP `^8.2 || ^8.3 || ^8.4 || ^8.5` and Laravel components `^11.0 || ^12.0 || ^13.0`. The repository CI matrix verifies Laravel 12 and 13 on supported PHP lanes. Use the Laravel version and PHP version required by the host application.

The default package configuration uses a database, cache, session, mail, and queue-capable Laravel application. Optional integrations are not required for every installation:

- `laravel/sanctum` for bearer-token API authentication.
- `laravel/socialite` for social login.
- A CAPTCHA provider only when CAPTCHA is enabled.
- Redis or another shared cache when the deployment requires it.
- A running queue worker when queued mail or audit jobs are enabled.

## Install

```bash
composer require mixudev/laravel-authentication
```

Publish the package configuration and migrations:

```bash
php artisan vendor:publish --tag=authentication-config
php artisan vendor:publish --tag=authentication-migrations
php artisan migrate
```

The package also provides an installer:

```bash
php artisan authentication:install
# Optional: run migrations during installation
php artisan authentication:install --migrate
```

Use `--force` only when intentionally replacing published files. Use `--migrate` when the installer should run migrations.

## Configure the user model

Review `config/authentication.php` and set `authentication.user_model` to the host application's authenticatable user model. The default source configuration is:

```php
'user_model' => \App\Models\User::class,
'guard' => 'web',
```

The published configuration belongs to the host application and should be reviewed before deployment.

## Verify the installation

```bash
php artisan route:list
php artisan authentication:health
vendor/bin/phpunit
vendor/bin/phpstan analyse
```

The health command checks package components and returns a non-zero status when a required check fails. The repository test suite and static analysis commands are also used by CI.

## Optional single-folder export

For applications that explicitly need a copied module, the package provides:

```bash
php artisan authentication:install-module
```

The default target is `modules/Authentication`. This is an export workflow, not a requirement for normal Composer installation. Use `--path=...` to choose another application-relative target and `--force` only when replacing existing files.

## Next steps

- [Configuration](configuration.md)
- [Features](features.md)
- [Passkeys](passkeys.md)
- [Operations](operations.md)

---

[Documentation index](index.md) · [README](../README.md) · [Security policy](../SECURITY.md)
