# Customization and extension

The package is designed to be extended from the host application through configuration, contracts, strategies, events, controllers, and published views.

## Custom controllers and routes

Use the package services and DTOs from a host controller instead of copying package internals. Keep host routes and authorization middleware in the host application. The package route entry points are `routes/web.php` and `routes/api.php`, with feature routes under their respective directories.

For endpoint details, use [API reference](api.md).

## Authentication strategies

Custom strategies implement the package authentication strategy contract and are registered through the application service-provider/configuration path described in the existing strategy examples. Preserve the package invariant that an unknown strategy fails closed rather than silently selecting another strategy.

Before adding a strategy:

1. Identify the identifier column and normalization rule.
2. Implement the contract used by the existing strategies in `src/Strategies/`.
3. Register the strategy in the host application.
4. Add unit and feature tests for valid, invalid, missing-user, and throttled requests.

## Events and listeners

The package dispatches authentication-domain events for flows such as login, lockout, two-factor authentication, OTP, passkey, session, password, and device activity. Register host listeners using Laravel's normal event registration. Do not place passwords, raw OTPs, reset tokens, passkey challenges, or provider secrets in event payloads or logs.

Use queued listeners only when the host has a configured queue worker. Queue failures must not be mistaken for successful authentication.

## Views and UI

The package supports configurable authentication layouts and themes. The supported source configuration is under the `ui` section of `config/authentication.php`. To customize Blade markup:

```bash
php artisan vendor:publish --tag=authentication-views
```

Confirm the publish tag in the installed package version before using it in automation. If the host owns the complete UI, keep the package services and routes while rendering host views around the documented request contracts.

## Safe extension rules

- Do not import host application namespaces into package source.
- Use package contracts and dependency injection.
- Keep secrets in environment-backed host configuration.
- Add a regression test before changing a public route, event, DTO, or constructor.
- Preserve fail-closed behavior for invalid strategies, channels, and security configuration.

---

[Documentation index](index.md) · [README](../README.md) · [Security policy](../SECURITY.md)
