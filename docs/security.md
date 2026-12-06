# Security

This page describes security controls that are present in the package source and the responsibilities that remain with the host application. It is not a certification or a guarantee that every deployment is secure.

## Implemented controls

- Form and API validation at authentication boundaries.
- Configurable per-flow throttling and account lockout.
- User-enumeration defenses in credential failure paths.
- Session regeneration and logout invalidation settings.
- Password history and password confirmation flows.
- OTP and two-factor verification with expiry and attempt limits.
- Passkey challenge storage, consumed markers, signature verification, and retry handling for malformed registration payloads.
- Security response headers with configurable CSP and HTTPS-only HSTS behavior.
- Audit models and pruning commands.
- Strict tests for passkey cryptography; unavailable EC key generation must fail tests rather than silently skip them.

## Host deployment responsibilities

The host application must configure HTTPS, trusted proxies, secure session cookies, a supported cache store, queue workers when queueing is enabled, mail delivery, database backups, log access controls, and third-party provider credentials. Redis, Sanctum, Socialite, CAPTCHA services, and queues are optional integrations, not universal package dependencies.

## Passkey security

Passkey ceremonies depend on the browser origin, relying-party ID, HTTPS, and shared cache behavior. Read [Passkeys](passkeys.md) before enabling the feature.

## Rate limiting and abuse resistance

Rate limits are configured per feature in `config/authentication.php`. Deployments with multiple workers or nodes must use a shared cache with atomic operations and must configure trusted client IP handling at the host boundary. Never use an untrusted forwarded IP header as the sole identity of a client.

## Security headers

`EnsureSessionSecurity` can emit `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, CSP, and HSTS. HSTS is opt-in and emitted only for secure requests. The host should choose CSP directives based on its actual scripts, styles, frames, and asset origins.

## Reporting a vulnerability

Do not open a public issue for a suspected vulnerability. Follow the contact and disclosure process in the root [SECURITY.md](../SECURITY.md). Do not include credentials, raw tokens, private keys, or production personal data in a report.

## Verification

Package maintainers should run:

```bash
vendor/bin/phpunit
vendor/bin/phpstan analyse
composer validate --strict
composer audit
```

Review the current CI workflow in `.github/workflows/ci.yml` for the supported test matrix.

---

[Documentation index](index.md) · [README](../README.md) · [Security policy](../SECURITY.md)
