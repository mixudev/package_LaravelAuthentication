# Operations

This page covers commands and deployment responsibilities visible in the package source.

## Install and health checks

```bash
php artisan authentication:install
php artisan authentication:health
```

`authentication:install` publishes configuration and migrations, can configure host frontend assets, and accepts `--force` and `--migrate`. Review the command output before using `--force` in an existing application.

`authentication:health` checks configured package components. Use its exit code in monitoring rather than parsing human-readable output.

## Audit and session pruning

The package provides pruning commands:

```bash
php artisan authentication:prune
php artisan authentication:prune-sessions
```

Review `php artisan help authentication:prune` and `php artisan help authentication:prune-sessions` in the installed host application for the current options. Schedule pruning according to the application's retention policy and database backup requirements.

## Queue workers

If `authentication.mail.queue` or queued audit persistence is enabled, run a supervised Laravel queue worker for the configured connection and queue. The package does not supervise workers.

```bash
php artisan queue:work --queue=default
```

Use the queue name and connection configured by the host application. Test failed jobs and retry behavior before enabling asynchronous authentication notifications in production.

## Cache and multiple workers

Authentication throttles, OTP state, and passkey challenge state use Laravel cache primitives. Multi-worker or multi-instance deployments require a shared cache with atomic operations suitable for the configured flows. The host is responsible for configuring the cache store, trusted proxies, session store, and queue backend.

## Deployment checks

Before deployment:

```bash
php artisan config:clear
php artisan migrate --force
php artisan authentication:health
php artisan route:list
```

Also verify HTTPS/origin settings for passkeys, mail delivery, queue workers, cache connectivity, session cookie policy, and application logging redaction.

## Release workflow

For package maintainers:

1. Run the repository test and static-analysis commands.
2. Run `composer validate --strict` and `composer audit`.
3. Update `CHANGELOG.md` with factual changes.
4. Create a SemVer tag only after the intended commit is reviewed.
5. Verify the tagged source and Packagist metadata separately.

---

[Documentation index](index.md) · [README](../README.md) · [Security policy](../SECURITY.md)
