# API reference

The package registers API routes under `authentication.routes.api.prefix`, which defaults to `api/v1/auth`. The routes are defined in `routes/api.php` and the feature files under `routes/api/`. The effective full path is the host application's route registration path plus this package prefix.

## Authentication

| Method | Path suffix | Controller action |
|---|---|---|
| `POST` | `/login` | `LoginController::apiLogin` |
| `POST` | `/logout` | `LogoutController::apiLogout` |
| `POST` | `/register` | `RegisterController::apiRegister` |
| `POST` | `/forgot-password` | `PasswordResetController::apiSendResetLink` |
| `POST` | `/reset-password` | `PasswordResetController::apiResetPassword` |

## OTP and two-factor authentication

| Method | Path suffix | Controller action |
|---|---|---|
| `POST` | `/otp/send` | `OtpController::apiSendOtp` |
| `POST` | `/otp/verify` | `OtpController::apiVerifyOtp` |
| `POST` | `/two-factor/verify` | `TwoFactorChallengeController::verify` |
| `GET` | `/two-factor/setup` | `TwoFactorSetupController::show` |
| `POST` | `/two-factor/confirm` | `TwoFactorSetupController::confirm` |
| `DELETE` | `/two-factor/disable` | `TwoFactorSetupController::destroy` |

The exact middleware for each route is defined in `routes/api/otp.php` and `routes/api/two_factor.php`.

## Passkeys

| Method | Path suffix | Controller action |
|---|---|---|
| `POST` | `/passkey/login-options` | `PasskeyController::loginOptions` |
| `POST` | `/passkey/login` | `PasskeyController::login` |
| `POST` | `/passkey/register-options` | `PasskeyController::registerOptions` |
| `POST` | `/passkey/register` | `PasskeyController::register` |
| `DELETE` | `/passkey/{id}` | `PasskeyController::destroy` |

See [Passkeys](passkeys.md) for the ceremony requirements and replay behavior.

## Sessions and password confirmation

| Method | Path suffix | Controller action |
|---|---|---|
| `GET` | `/sessions` | `SessionController::index` |
| `DELETE` | `/sessions/{id}` | `SessionController::destroy` |
| `POST` | `/sessions/revoke-others` | `SessionController::destroyOthers` |
| `POST` | `/confirm-password` | `ConfirmPasswordController::confirm` |

## Social login

| Method | Path suffix | Controller action |
|---|---|---|
| `POST` | `/social/{provider}` | `SocialAuthController::apiCallback` |

The provider must be enabled and configured in the host application. Optional Socialite integration is not installed by this package's required dependencies.

## Request and response contract

Use the controller request classes and tests in the repository as the authority for validation fields and response shapes. Do not copy a response example from an older release without checking the installed package version. API routes are protected by the configured API middleware and package throttle middleware; feature-specific middleware is declared in each route file.

---

[Documentation index](index.md) · [README](../README.md) · [Security policy](../SECURITY.md)
