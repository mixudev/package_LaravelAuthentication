<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Vendor\LaravelAuthentication\Contracts\AuditLoggerInterface;
use Vendor\LaravelAuthentication\Contracts\AuthenticationAbusePolicyInterface;
use Vendor\LaravelAuthentication\Contracts\AuthenticationServiceInterface;
use Vendor\LaravelAuthentication\Contracts\CredentialResolverInterface;
use Vendor\LaravelAuthentication\Contracts\CredentialValidatorInterface;
use Vendor\LaravelAuthentication\Contracts\FeatureRateLimiterInterface;
use Vendor\LaravelAuthentication\Contracts\LoginAttemptManagerInterface;
use Vendor\LaravelAuthentication\Contracts\OtpServiceInterface;
use Vendor\LaravelAuthentication\Contracts\PasswordHistoryRepositoryInterface;
use Vendor\LaravelAuthentication\Contracts\RegistrationServiceInterface;
use Vendor\LaravelAuthentication\Contracts\SocialAuthServiceInterface;
use Vendor\LaravelAuthentication\Contracts\TokenManagerInterface;
use Vendor\LaravelAuthentication\Repositories\PasswordHistoryRepository;
use Vendor\LaravelAuthentication\Services\Core\AuthenticationService;
use Vendor\LaravelAuthentication\Services\Core\CredentialResolver;
use Vendor\LaravelAuthentication\Services\Core\CredentialValidator;
use Vendor\LaravelAuthentication\Services\Core\RegistrationService;
use Vendor\LaravelAuthentication\Services\Core\TokenService;
use Vendor\LaravelAuthentication\Services\Otp\OtpService;
use Vendor\LaravelAuthentication\Services\Passkey\PasskeyService;
use Vendor\LaravelAuthentication\Services\Password\PasswordService;
use Vendor\LaravelAuthentication\Services\Security\AccountLockService;
use Vendor\LaravelAuthentication\Services\Security\AuthenticationAbusePolicy;
use Vendor\LaravelAuthentication\Services\Security\AuthenticationAuditService;
use Vendor\LaravelAuthentication\Services\Security\CaptchaService;
use Vendor\LaravelAuthentication\Services\Security\FeatureRateLimiter;
use Vendor\LaravelAuthentication\Services\Security\LoginAttemptManager;
use Vendor\LaravelAuthentication\Services\Session\DeviceDetector;
use Vendor\LaravelAuthentication\Services\Session\DeviceTrustService;
use Vendor\LaravelAuthentication\Services\Session\NewDeviceDetectionService;
use Vendor\LaravelAuthentication\Services\Session\SessionManagerService;
use Vendor\LaravelAuthentication\Services\Session\SessionSecurityService;
use Vendor\LaravelAuthentication\Services\Social\SocialAuthService;
use Vendor\LaravelAuthentication\Services\TwoFactor\TotpService;
use Vendor\LaravelAuthentication\Services\TwoFactor\TwoFactorLockoutService;
use Vendor\LaravelAuthentication\Services\TwoFactor\TwoFactorService;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;
use Vendor\LaravelAuthentication\Support\AuthenticationStrategyRegistry;
use Vendor\LaravelAuthentication\Support\RouteConfig;
use Vendor\LaravelAuthentication\Support\TwoFactorPendingToken;

/**
 * Main package Service Provider responsible for DI registrations,
 * config publishing, migration registration, and strategy bootstrapping.
 */
class AuthenticationServiceProvider extends ServiceProvider
{
    /**
     * Register any package services.
     */
    public function register(): void
    {
        // 1. Merge package configuration
        $this->mergeConfigFrom(
            __DIR__ . '/../../config/authentication.php',
            'authentication'
        );

        // 2. Register Singleton Config Helper
        $this->app->singleton(AuthenticationConfig::class, function ($app) {
            return new AuthenticationConfig($app['config']);
        });

        // 3. Register Strategy Registry & Default Strategies
        $this->app->singleton(AuthenticationStrategyRegistry::class, function ($app) {
            $registry = new AuthenticationStrategyRegistry($app);
            $strategies = $app['config']->get('authentication.login.strategies', []);

            foreach ($strategies as $name => $strategyClass) {
                $registry->register($name, $strategyClass);
            }

            return $registry;
        });

        // 4. Rate Limiting & Abuse Prevention
        $this->app->singleton(FeatureRateLimiterInterface::class, FeatureRateLimiter::class);
        $this->app->singleton(FeatureRateLimiter::class);
        $this->app->singleton(CaptchaService::class);
        $this->app->singleton(AccountLockService::class);
        $this->app->singleton(LoginAttemptManager::class);
        $this->app->singleton(\Vendor\LaravelAuthentication\Services\Security\DistributedAttackDetector::class, function ($app) {
            $rateConfig = $app['config']->get('authentication.security.rate_limit', []);

            return new \Vendor\LaravelAuthentication\Services\Security\DistributedAttackDetector(
                $app->make(\Illuminate\Cache\RateLimiter::class),
                $app->make(\Illuminate\Contracts\Cache\Repository::class),
                (int) ($rateConfig['decay_minutes'] ?? 5) * 60,
                100,
                100
            );
        });
        $this->app->singleton(\Vendor\LaravelAuthentication\Services\Security\AuthenticationAbusePolicy::class);

        // 5. Device, Session & Security Services
        $this->app->singleton(DeviceDetector::class);
        $this->app->singleton(DeviceTrustService::class);
        $this->app->singleton(NewDeviceDetectionService::class);
        $this->app->singleton(SessionManagerService::class);
        $this->app->singleton(SessionSecurityService::class);
        $this->app->singleton(TwoFactorPendingToken::class);

        // 6. Two-Factor Authentication, Passkeys & Password Services
        $this->app->singleton(TotpService::class);
        $this->app->singleton(TwoFactorLockoutService::class);
        $this->app->singleton(TwoFactorService::class);
        $this->app->singleton(PasskeyService::class);
        $this->app->singleton(PasswordService::class);

        // 7. Bind Core Interfaces to Concrete Implementations
        $this->app->bind(CredentialResolverInterface::class, CredentialResolver::class);
        $this->app->bind(CredentialValidatorInterface::class, CredentialValidator::class);
        $this->app->bind(LoginAttemptManagerInterface::class, LoginAttemptManager::class);
        $this->app->bind(TokenManagerInterface::class, TokenService::class);
        $this->app->bind(AuditLoggerInterface::class, AuthenticationAuditService::class);
        $this->app->bind(AuthenticationAbusePolicyInterface::class, AuthenticationAbusePolicy::class);
        $this->app->bind(PasswordHistoryRepositoryInterface::class, PasswordHistoryRepository::class);
        $this->app->bind(RegistrationServiceInterface::class, RegistrationService::class);
        $this->app->bind(OtpServiceInterface::class, OtpService::class);
        $this->app->bind(SocialAuthServiceInterface::class, SocialAuthService::class);
        $this->app->bind(AuthenticationServiceInterface::class, AuthenticationService::class);

        // Alias main package entrypoint
        $this->app->alias(AuthenticationServiceInterface::class, 'laravel-authentication');
    }

    /**
     * Bootstrap any package services.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            // 1. Publish Configuration
            $this->publishes([
                __DIR__ . '/../../config/authentication.php' => config_path('authentication.php'),
            ], 'authentication-config');

            // 2. Publish Migrations
            $this->publishes(
                $this->buildPublishMap(
                    __DIR__ . '/../../database/migrations',
                    database_path('migrations')
                ),
                'authentication-migrations'
            );

            // 3. Publish Views
            $this->publishes(
                $this->buildPublishMap(
                    __DIR__ . '/../../resources/views',
                    resource_path('views/vendor/authentication')
                ),
                'authentication-views'
            );

            // 4. Publish Translations
            if (is_dir(__DIR__ . '/../../resources/lang')) {
                $this->publishes(
                    $this->buildPublishMap(
                        __DIR__ . '/../../resources/lang',
                        $this->app->langPath('vendor/authentication')
                    ),
                    'authentication-lang'
                );
            }

            // 5. Publish Full Unified Module in one directory
            $modulePublishMap = [
                __DIR__ . '/../../config/authentication.php' => base_path('modules/Authentication/Config/authentication.php'),
                __DIR__ . '/../../routes/web.php'            => base_path('modules/Authentication/Routes/web.php'),
                __DIR__ . '/../../routes/api.php'            => base_path('modules/Authentication/Routes/api.php'),
            ];
            $modulePublishMap = array_merge(
                $modulePublishMap,
                $this->buildPublishMap(
                    __DIR__ . '/../../routes/web',
                    base_path('modules/Authentication/Routes/web')
                ),
                $this->buildPublishMap(
                    __DIR__ . '/../../routes/api',
                    base_path('modules/Authentication/Routes/api')
                ),
                $this->buildPublishMap(
                    __DIR__ . '/../../database/migrations',
                    base_path('modules/Authentication/Database/Migrations')
                ),
                $this->buildPublishMap(
                    __DIR__ . '/../../resources/views',
                    base_path('modules/Authentication/Resources/Views')
                )
            );
            $this->publishes($modulePublishMap, 'authentication-module');

            // Register CLI Commands
            $this->commands([
                \Vendor\LaravelAuthentication\Console\InstallCommand::class,
                \Vendor\LaravelAuthentication\Console\InstallModuleCommand::class,
                \Vendor\LaravelAuthentication\Console\Commands\PruneAuditLogsCommand::class,
                \Vendor\LaravelAuthentication\Console\Commands\PruneSessionsCommand::class,
                \Vendor\LaravelAuthentication\Console\Commands\HealthCheckCommand::class,
            ]);
        }

        // Load Migrations automatically if package and migrations are enabled in config
        if (
            (bool) $this->app['config']->get('authentication.enabled', true)
            && $this->app['config']->get('authentication.database.load_migrations', true)
        ) {
            $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
        }

        // Load Views & Translations namespace
        $this->loadViewsFrom(__DIR__ . '/../../resources/views', 'authentication');
        $this->loadTranslationsFrom(__DIR__ . '/../../resources/lang', 'authentication');

        // Register middleware aliases so host apps can attach package guards
        // (e.g. ->middleware(['auth:authentication.web']) or in routes config).
        $router = $this->app->make('router');
        $router->aliasMiddleware('authentication.enabled', \Vendor\LaravelAuthentication\Http\Middleware\EnsureAuthenticationEnabled::class);
        $router->aliasMiddleware('authentication.lockout', \Vendor\LaravelAuthentication\Http\Middleware\CheckAccountLockout::class);
        $router->aliasMiddleware('authentication.session-security', \Vendor\LaravelAuthentication\Http\Middleware\EnsureSessionSecurity::class);
        $router->aliasMiddleware('authentication.guard', \Vendor\LaravelAuthentication\Http\Middleware\AuthenticateWithCustomGuard::class);
        // NOTE: alias package-specific (bukan 'password.confirm') agar tidak meng-override
        // alias bawaan Laravel yang dipakai host app lain.
        $router->aliasMiddleware('authentication.password-confirm', \Vendor\LaravelAuthentication\Http\Middleware\RequirePasswordConfirmation::class);
        $router->aliasMiddleware('authentication.throttle', \Vendor\LaravelAuthentication\Http\Middleware\ThrottleAuthenticationRoutes::class);

        // Master switch pure shutdown: when disabled, do not mutate session config,
        // attach event listeners, register routes, or hook notification URLs.
        if (! (bool) $this->app['config']->get('authentication.enabled', true)) {
            return;
        }

        // SEC-12 FIX: Enforce secure session cookie defaults (only when not already configured
        // by the host app — these are safe defaults, never override explicit host choices).
        foreach ([
            'session.cookie_secure'   => true,
            'session.cookie_http_only' => true,
            'session.cookie_samesite' => 'lax',
        ] as $key => $value) {
            if ($this->app['config']->get($key) === null) {
                $this->app['config']->set($key, $value);
            }
        }

        // Register default security audit listener when enabled in config.
        // Host applications can disable it and register their own listeners instead.
        if ((bool) $this->app['config']->get('authentication.listeners.default_audit_enabled', false)) {
            /** @var \Illuminate\Contracts\Events\Dispatcher $events */
            $events = $this->app->make('events');

            $events->listen(
                \Vendor\LaravelAuthentication\Events\LoginSucceeded::class,
                \Vendor\LaravelAuthentication\Listeners\SecurityAuditEventListener::class . '@handleLoginSucceeded'
            );
            $events->listen(
                \Vendor\LaravelAuthentication\Events\LoginFailed::class,
                \Vendor\LaravelAuthentication\Listeners\SecurityAuditEventListener::class . '@handleLoginFailed'
            );
            $events->listen(
                \Vendor\LaravelAuthentication\Events\AccountLocked::class,
                \Vendor\LaravelAuthentication\Listeners\SecurityAuditEventListener::class . '@handleAccountLocked'
            );
            $events->listen(
                \Vendor\LaravelAuthentication\Events\NewDeviceLoginDetected::class,
                \Vendor\LaravelAuthentication\Listeners\SecurityAuditEventListener::class . '@handleNewDeviceLogin'
            );
        }

        // Register package routes
        $this->registerRoutes();

        // Point Laravel's built-in notifications at the package route names
        $this->registerNotificationUrls();
    }

    /**
     * Register package routes based on configuration.
     */
    protected function registerRoutes(): void
    {
        if (! (bool) config('authentication.enabled', true)) {
            return;
        }

        if (config('authentication.routes.web.enabled', true)) {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/web.php');
        }

        if (config('authentication.routes.api.enabled', false)) {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/api.php');
        }
    }

    /**
     * Route Laravel's default auth notifications to the namespaced package routes.
     *
     * `Illuminate\Auth\Notifications\ResetPassword` hardcodes `route('password.reset')`
     * and `VerifyEmail` hardcodes `verification.verify`. Package route names live under
     * `authentication.`, so without this callback sending a reset link throws
     * "Route [password.reset] not defined" — the notification is built lazily, so the
     * failure surfaces only when a user requests a reset, not at boot.
     *
     * A host application that already registered its own callback keeps it: package
     * providers boot after the application's own providers.
     */
    protected function registerNotificationUrls(): void
    {
        if (! (bool) config('authentication.enabled', true) || ! config('authentication.routes.web.enabled', true)) {
            return;
        }

        $router = $this->app->make('router');

        $resetRoute = RouteConfig::name('password.reset');

        if (ResetPassword::$createUrlCallback === null) {
            ResetPassword::createUrlUsing(
                static function (CanResetPassword $notifiable, string $token) use ($router, $resetRoute): string {
                    $targetRoute = $router->has($resetRoute) ? $resetRoute : 'password.reset';

                    return route($targetRoute, [
                        'token' => $token,
                    ]);
                }
            );
        }

        $verifyRoute = RouteConfig::name('verification.verify');

        if (VerifyEmail::$createUrlCallback === null) {
            VerifyEmail::createUrlUsing(
                static function (MustVerifyEmail $notifiable) use ($router, $verifyRoute): string {
                    $targetRoute = $router->has($verifyRoute) ? $verifyRoute : 'verification.verify';

                    return URL::temporarySignedRoute(
                        $targetRoute,
                        Carbon::now()->addMinutes((int) config('auth.verification.expire', 60)),
                        [
                            'id'   => $notifiable instanceof Model ? $notifiable->getKey() : throw new \LogicException('Email verification notifiable must be an Eloquent model.'),
                            'hash' => sha1($notifiable->getEmailForVerification()),
                        ]
                    );
                }
            );
        }
    }

    /**
     * Recursively enumerate all files in a source directory and map them
     * to corresponding paths in the destination directory.
     *
     * @return array<string, string>
     */
    protected function buildPublishMap(string $sourceDir, string $destDir): array
    {
        /** @var array<string, string> $map */
        $map = [];

        $resolvedSource = realpath($sourceDir);

        if ($resolvedSource === false || !is_dir($resolvedSource)) {
            return $map;
        }

        /** @var \SplFileInfo $file */
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($resolvedSource, \RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }

            $absoluteSource = $file->getPathname();

            $relativePath = ltrim(
                str_replace(
                    [DIRECTORY_SEPARATOR, '\\'],
                    '/',
                    substr($absoluteSource, strlen($resolvedSource))
                ),
                '/'
            );

            $absoluteDest = rtrim(str_replace('/', DIRECTORY_SEPARATOR, $destDir), DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR
                . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

            $map[$absoluteSource] = $absoluteDest;
        }

        return $map;
    }
}
