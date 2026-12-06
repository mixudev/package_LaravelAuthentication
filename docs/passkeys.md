# Passkeys / WebAuthn

The package provides passkey registration and authentication through the web and API route files:

- `routes/web/passkey.php`
- `routes/api/passkey.php`
- `src/Services/Passkey/PasskeyService.php`
- `src/Http/Controllers/PasskeyController.php`

## Requirements

Passkey ceremonies require a browser with WebAuthn support and a correctly configured relying-party name, relying-party ID, and origin. HTTPS is required outside localhost. The host application must use the same origin values during registration and authentication.

## Flows

1. Request registration options while authenticated.
2. Complete the browser credential-creation ceremony.
3. Submit the registration response.
4. Request authentication options as a guest.
5. Complete the browser assertion ceremony.
6. Submit the assertion response.

Credential management routes are protected by authentication and password confirmation in the web route definition. API route protection is defined separately in `routes/api/passkey.php`.

## Security behavior implemented by the service

The service stores challenges in the configured Laravel cache, uses a consumed marker to prevent replay, validates the stored challenge before completing the ceremony, and removes the challenge after successful use. Malformed registration payloads do not permanently burn a valid challenge; a valid retry can use the same challenge.

Do not treat a successful local ceremony as proof that production origin, proxy, HTTPS, or browser configuration is correct. Verify those host settings in the deployment environment.

## Configuration

Review the `passkey` and `routes` sections of the published `config/authentication.php`. Confirm the effective values with the host application's configuration tooling before testing.

## Tests

The repository includes passkey feature, forgery, and concurrency tests. From the package root:

```bash
OPENSSL_CONF='C:/xampp/apache/conf/openssl.cnf' vendor/bin/phpunit --filter='Passkey'
```

On Linux CI, use the system OpenSSL configuration and do not add a skip for EC key generation. A cryptography environment failure must fail the test suite.

---

[Documentation index](index.md) · [README](../README.md) · [Security policy](../SECURITY.md)
