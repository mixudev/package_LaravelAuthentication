<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Services\Social;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Vendor\LaravelAuthentication\Contracts\CredentialResolverInterface;
use Vendor\LaravelAuthentication\Contracts\SocialAuthServiceInterface;
use Vendor\LaravelAuthentication\DTO\AuthenticationContext;
use Vendor\LaravelAuthentication\Enums\SecurityEventType;
use Vendor\LaravelAuthentication\Events\LoginSucceeded;
use Vendor\LaravelAuthentication\Exceptions\AccountLockedException;
use Vendor\LaravelAuthentication\Exceptions\AuthenticationConfigurationException;
use Vendor\LaravelAuthentication\Exceptions\AuthenticationException;
use Vendor\LaravelAuthentication\Mail\SocialLinkConfirmationMail;
use Vendor\LaravelAuthentication\Models\SocialIdentity;
use Vendor\LaravelAuthentication\Services\Security\AccountLockService;
use Vendor\LaravelAuthentication\Contracts\AuditLoggerInterface;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;
use Vendor\LaravelAuthentication\Support\CircuitBreaker;
use Vendor\LaravelAuthentication\Support\CircuitBreakerOpenException;
use Vendor\LaravelAuthentication\Support\RouteConfig;

/**
 * Service managing OAuth 2.0 / Social authentication flows via Laravel Socialite.
 */
class SocialAuthService implements SocialAuthServiceInterface
{
    private const LINK_CACHE_PREFIX = 'social.link.';

    private readonly CacheRepository $cache;

    public function __construct(
        private readonly CredentialResolverInterface $resolver,
        private readonly Dispatcher $events,
        private readonly Hasher $hasher,
        private readonly AuditLoggerInterface $auditService,
        private readonly AuthenticationConfig $config,
        private readonly AccountLockService $lockService,
        ?CacheRepository $cache = null
    ) {
        $this->cache = $cache ?? app(CacheRepository::class);
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabled() && $this->config->isSocialEnabled();
    }

    public function isProviderEnabled(string $provider): bool
    {
        return $this->isEnabled() && $this->config->isSocialProviderEnabled($provider);
    }

    protected function getSocialiteDriver(string $provider): mixed
    {
        if (!class_exists('\Laravel\Socialite\Facades\Socialite')) {
            throw new AuthenticationConfigurationException(
                'Social authentication requires the [laravel/socialite] package. Please install it with: composer require laravel/socialite'
            );
        }

        if (!$this->isProviderEnabled($provider)) {
            throw new AuthenticationException("Social provider [{$provider}] is disabled or not configured.");
        }

        // Dynamically bridge credentials from config/authentication.php into Socialite
        $providerConfig = $this->config->getSocialProviderConfig($provider);
        if (!empty($providerConfig['client_id'])) {
            config([
                "services.{$provider}" => array_merge(
                    (array) config("services.{$provider}", []),
                    [
                        'client_id'     => $providerConfig['client_id'],
                        'client_secret' => $providerConfig['client_secret'] ?? '',
                        'redirect'      => $providerConfig['redirect'] ?? url("/auth/{$provider}/callback"),
                    ]
                ),
            ]);
        }

        /** @var \Laravel\Socialite\Contracts\Factory $factory */
        $factory = app(\Laravel\Socialite\Contracts\Factory::class);
        $driver = $factory->driver($provider);

        $scopes = (array) ($providerConfig['scopes'] ?? []);
        if (!empty($scopes) && method_exists($driver, 'scopes')) {
            $driver->scopes($scopes);
        }

        return $driver;
    }

    public function getRedirectResponse(string $provider): RedirectResponse
    {
        $driver = $this->getSocialiteDriver($provider);
        return $driver->redirect();
    }

    public function handleCallback(string $provider, AuthenticationContext $context, bool $stateless = false): Authenticatable
    {
        $driver = $this->getSocialiteDriver($provider);

        if ($stateless && method_exists($driver, 'stateless')) {
            $driver = $driver->stateless();
        }

        // PERF-08: Circuit breaker protects against cascading failure when OAuth provider is down.
        // After 5 consecutive failures, fail fast for 60 seconds before retry.
        $breaker = new CircuitBreaker("oauth.{$provider}", failureThreshold: 5, timeout: 60);

        try {
            /** @var object $socialUser */
            $socialUser = $breaker->call(fn() => $driver->user());
        } catch (CircuitBreakerOpenException $e) {
            throw new AuthenticationException(
                "OAuth provider [{$provider}] is temporarily unavailable. Please try again later.",
                previous: $e
            );
        }

        $email = method_exists($socialUser, 'getEmail') ? $socialUser->getEmail() : ($socialUser->email ?? null);
        $name = method_exists($socialUser, 'getName') ? $socialUser->getName() : ($socialUser->name ?? ($socialUser->nickname ?? 'OAuth User'));

        if (empty($email)) {
            throw new AuthenticationException("Unable to retrieve verified email address from [{$provider}].");
        }

        // SEC-06/14/15 HARDENING: Strict email verification check
        // Prevents account takeover where an attacker uses an unverified social email
        // colliding with an existing local account or creating an unverified account.
        $emailVerified = null;
        if (property_exists($socialUser, 'user') || (is_object($socialUser) && isset($socialUser->user))) {
            $raw = (array) $socialUser->user;
            if (array_key_exists('email_verified', $raw)) {
                $emailVerified = (bool) $raw['email_verified'];
            } elseif (array_key_exists('verified', $raw)) {
                $emailVerified = (bool) $raw['verified'];
            }
        }

        // GitHub-specific: GitHub does not return email_verified field in API response.
        // Treat GitHub provider as implicitly verified when email is present in the response,
        // because GitHub only returns verified primary email by default.
        if ($provider === 'github' && $emailVerified === null) {
            $emailVerified = true;
        }

        // Strict verification: if provider explicitly says unverified, always reject.
        if ($emailVerified === false) {
            throw new AuthenticationException("Unable to confirm the verified status of the email address from [{$provider}].");
        }

        $providerUserId = $this->extractProviderUserId($socialUser, $raw ?? []);
        $emailCol = $this->config->getIdentifierColumn('email');

        // 1. Prefer explicit provider-identity binding over bare email matching.
        $user = null;
        $linkedIdentity = false;
        if ($providerUserId !== null) {
            /** @var SocialIdentity|null $identity */
            $identity = SocialIdentity::query()
                ->where('provider', $provider)
                ->where('provider_user_id', $providerUserId)
                ->first();

            if ($identity !== null) {
                $userModelClass = $this->config->getUserModel();
                $resolved = $userModelClass::find($identity->user_id);
                if (!$resolved instanceof Authenticatable) {
                    throw new AuthenticationException("Linked account for [{$provider}] could not be resolved.");
                }
                $user = $resolved;
                $linkedIdentity = true;
            }
        }

        if (!$linkedIdentity) {
            $user = $this->resolver->resolveByColumn($emailCol, $email);
        }

        // SEC-CRITICAL: If linking to an existing account, fail-closed if email verification is not confirmed
        // Unless explicitly relaxed via config, linking existing accounts requires confirmed email verification.
        $requireStrictLink = (bool) config('authentication.features.social.strict_email_verification', true);
        if ($user !== null && $emailVerified !== true && $requireStrictLink) {
            throw new AuthenticationException("Cannot link existing account with unverified email from [{$provider}]. Verified email required.");
        }

        // BUG-2 HARDENING: Never auto-login into an existing unlinked local account by bare email match.
        // Require locally verified email plus explicit owner confirmation before linking a provider.
        if ($user !== null && !$linkedIdentity) {
            $localVerified = $this->isUserEmailVerified($user);
            $requiresVerifiedLocal = $this->config->doesSocialLinkRequireVerifiedLocalEmail();
            $explicitLinkFlow = $this->config->isSocialExplicitLinkFlowEnabled();

            if ($explicitLinkFlow || ($requiresVerifiedLocal && !$localVerified)) {
                $this->auditService->logEvent(
                    SecurityEventType::SOCIAL_LINK_REJECTED,
                    $email,
                    $context,
                    null,
                    [
                        'provider'             => $provider,
                        'user_id'              => $user->getAuthIdentifier(),
                        'local_email_verified' => $localVerified,
                    ]
                );

                if ($localVerified && $emailVerified === true && $providerUserId !== null) {
                    $this->dispatchLinkConfirmation($user, $email, $provider, $providerUserId);
                }

                throw new AuthenticationException(
                    (string) __('authentication::messages.social_link_confirmation_required', ['provider' => ucfirst($provider)])
                );
            }
        }

        if ($user === null) {
            if (!$this->config->isSocialAutoRegisterEnabled()) {
                throw new AuthenticationException("No account linked to email [{$email}]. Registration is required.");
            }

            // Automatically create local user record and social identity link atomically.
            $userModelClass = $this->config->getUserModel();
            $passwordCol = $this->config->getIdentifierColumn('password');

            $payload = [
                'name'       => $name ?: 'OAuth User',
                $passwordCol => $this->hasher->make(Str::random(32)),
            ];

            /** @var Model&Authenticatable $user */
            $user = DB::transaction(function () use ($userModelClass, $emailCol, $email, $payload, $emailVerified, $provider, $providerUserId) {
                /** @var Model&Authenticatable $created */
                $created = $userModelClass::query()->createOrFirst([$emailCol => $email], $payload);

                // If a concurrent non-social registration won the race, refuse implicit takeover.
                if (!$created->wasRecentlyCreated) {
                    return $created;
                }

                if ($emailVerified === true && $created->getAttribute('email_verified_at') === null) {
                    if ($created instanceof MustVerifyEmail) {
                        $created->markEmailAsVerified();
                    } else {
                        $created->forceFill(['email_verified_at' => now()])->save();
                    }
                }

                if ($providerUserId !== null) {
                    SocialIdentity::query()->firstOrCreate(
                        [
                            'provider'         => $provider,
                            'provider_user_id' => $providerUserId,
                        ],
                        [
                            'user_id' => $created->getAuthIdentifier(),
                        ]
                    );
                }

                return $created;
            });

            if (!$user->wasRecentlyCreated && ($this->config->isSocialExplicitLinkFlowEnabled() || ($this->config->doesSocialLinkRequireVerifiedLocalEmail() && !$this->isUserEmailVerified($user)))) {
                $this->auditService->logEvent(
                    SecurityEventType::SOCIAL_LINK_REJECTED,
                    $email,
                    $context,
                    null,
                    ['provider' => $provider, 'user_id' => $user->getAuthIdentifier(), 'reason' => 'create_race_unlinked']
                );

                throw new AuthenticationException(
                    (string) __('authentication::messages.social_link_confirmation_required', ['provider' => ucfirst($provider)])
                );
            }
        }

        // BP-03 FIX: Social login tidak boleh membypass account lockout.
        // Cek setelah user resolve (baik existing maupun auto-registered).
        if ($this->lockService->isLocked($user)) {
            throw new AccountLockedException($this->config->getLockoutDurationMinutes());
        }

        $this->events->dispatch(new LoginSucceeded($user, $context, "social_{$provider}"));

        // HIGH-07 MITIGATION: Log provider for cross-provider account link detection
        $metadata = [
            'provider'       => $provider,
            'action'         => 'social_login',
            'user_id'        => $user->getAuthIdentifier(),
            'email_verified' => $emailVerified === true ? 'true' : 'unverified_or_null',
        ];

        $this->auditService->logEvent(
            SecurityEventType::LOGIN_SUCCESS,
            $email,
            $context,
            null,
            $metadata
        );

        return $user;
    }

    /**
     * Complete explicit owner-confirmed social identity linking using a single-use token.
     */
    public function confirmLink(#[SensitiveParameter] string $token, AuthenticationContext $context): Authenticatable
    {
        $key = self::LINK_CACHE_PREFIX . hash('sha256', $token);
        $ttlMinutes = $this->config->getSocialLinkTokenTtlMinutes();

        if (!$this->cache->add($key . ':consumed', true, now()->addMinutes($ttlMinutes))) {
            throw new AuthenticationException((string) __('authentication::messages.social_link_invalid'));
        }

        /** @var array{user_id: int|string, provider: string, provider_user_id: string}|null $payload */
        $payload = $this->cache->get($key);
        $this->cache->forget($key);

        if (!is_array($payload) || empty($payload['user_id']) || empty($payload['provider']) || empty($payload['provider_user_id'])) {
            throw new AuthenticationException((string) __('authentication::messages.social_link_invalid'));
        }

        $userModelClass = $this->config->getUserModel();
        $user = $userModelClass::find($payload['user_id']);

        if (!$user instanceof Authenticatable || ($this->config->doesSocialLinkRequireVerifiedLocalEmail() && !$this->isUserEmailVerified($user))) {
            throw new AuthenticationException((string) __('authentication::messages.social_link_invalid'));
        }

        if ($this->lockService->isLocked($user)) {
            throw new AccountLockedException($this->config->getLockoutDurationMinutes());
        }

        SocialIdentity::query()->firstOrCreate(
            [
                'provider'         => (string) $payload['provider'],
                'provider_user_id' => (string) $payload['provider_user_id'],
            ],
            [
                'user_id' => $user->getAuthIdentifier(),
            ]
        );

        $this->auditService->logEvent(
            SecurityEventType::SOCIAL_LOGIN,
            (string) $user->getAuthIdentifier(),
            $context,
            null,
            ['action' => 'social_link_confirmed', 'provider' => (string) $payload['provider']]
        );

        return $user;
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function extractProviderUserId(object $socialUser, array $raw): ?string
    {
        $candidate = null;

        if (method_exists($socialUser, 'getId')) {
            $candidate = $socialUser->getId();
        } elseif (isset($socialUser->id)) {
            $candidate = $socialUser->id;
        } elseif (isset($raw['sub'])) {
            $candidate = $raw['sub'];
        } elseif (isset($raw['id'])) {
            $candidate = $raw['id'];
        }

        if (is_scalar($candidate) && (string) $candidate !== '') {
            return (string) $candidate;
        }

        return null;
    }

    private function isUserEmailVerified(Authenticatable $user): bool
    {
        if ($user instanceof MustVerifyEmail) {
            return $user->hasVerifiedEmail();
        }

        if ($user instanceof Model) {
            return $user->getAttribute('email_verified_at') !== null;
        }

        return true;
    }

    private function dispatchLinkConfirmation(Authenticatable $user, string $email, string $provider, string $providerUserId): void
    {
        $ttlMinutes = $this->config->getSocialLinkTokenTtlMinutes();
        $token = Str::random(64);
        $key = self::LINK_CACHE_PREFIX . hash('sha256', $token);

        $this->cache->put($key, [
            'user_id'          => $user->getAuthIdentifier(),
            'provider'         => $provider,
            'provider_user_id' => $providerUserId,
        ], now()->addMinutes($ttlMinutes));

        $router = app('router');
        $routeName = RouteConfig::name('social.link.confirm');
        $confirmationUrl = $router->has($routeName)
            ? URL::temporarySignedRoute($routeName, now()->addMinutes($ttlMinutes), ['token' => $token])
            : url('/auth/social/link/confirm?token=' . urlencode($token));

        $mailable = new SocialLinkConfirmationMail($provider, $confirmationUrl, $ttlMinutes, $user);

        if ($this->config->isMailQueueEnabled()) {
            if ($queueConnection = $this->config->getMailQueueConnection()) {
                $mailable->onConnection($queueConnection);
            }
            if ($queueName = $this->config->getMailQueueName()) {
                $mailable->onQueue($queueName);
            }
            Mail::to($email)->queue($mailable);
        } else {
            Mail::to($email)->send($mailable);
        }
    }
}
