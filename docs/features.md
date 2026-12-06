# Features

This page is a factual map of the package features exposed by the current source and configuration. Enable only the features the host application has configured.

## Authentication flows

- Web login and logout through the package web routes.
- API login and logout under the configured API prefix.
- User registration.
- Password reset.
- Email verification.
- Passwordless OTP.
- Social login routes for configured providers.
- Passkey/WebAuthn login and credential management.

## Account protection

- Configurable rate limits per authentication flow.
- Account lockout with database-backed state.
- Adaptive CAPTCHA integration when enabled and configured.
- Password confirmation for sensitive actions.
- Session and device management.
- Audit attempts, login history, password history, devices, sessions, passkeys, and lockouts through the package models and migrations.
- Security response headers through `EnsureSessionSecurity`.

## Two-factor authentication

The package includes TOTP setup and verification, recovery codes, trusted-device handling, and web/API challenge routes. The exact route middleware and options are defined in `routes/web/two_factor.php`, `routes/api/two_factor.php`, and `config/authentication.php`.

## Extensibility

The source provides contracts, DTOs, events, listeners, authentication strategies, middleware, and service classes so a host application can extend behavior without changing package source. Start with [Customization](customization.md).

## UI

The package ships authentication views with configurable layout and theme options. For custom Blade views or a host-owned UI, use [Customization](customization.md).

## Feature boundaries

The package does not automatically install optional host integrations such as Sanctum, Socialite, Redis, CAPTCHA services, or a queue worker. Follow [Getting started](getting-started.md) and [Configuration](configuration.md) before enabling those paths.

---

[Documentation index](index.md) · [README](../README.md) · [Security policy](../SECURITY.md)
