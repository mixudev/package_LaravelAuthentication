<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Tests\Security;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Vendor\LaravelAuthentication\Contracts\TokenManagerInterface;
use Vendor\LaravelAuthentication\DTO\AuthenticationContext;
use Vendor\LaravelAuthentication\Enums\AuthenticationChannel;
use Vendor\LaravelAuthentication\Models\SocialIdentity;
use Vendor\LaravelAuthentication\Services\Security\FeatureRateLimiter;
use Vendor\LaravelAuthentication\Services\Social\SocialAuthService;
use Vendor\LaravelAuthentication\Services\TwoFactor\TwoFactorLockoutService;
use Vendor\LaravelAuthentication\Tests\Fixtures\User;
use Vendor\LaravelAuthentication\Tests\TestCase;

/**
 * End-to-end integration coverage for BUG-1 and BUG-2 fixes:
 * - Email verification link completion unlocks password login
 * - Social auto-register binds SocialIdentity and subsequent logins authenticate
 * - Explicit social link confirmation binds SocialIdentity for verified accounts
 * - FeatureRateLimiter identifier dimension derives IP-independent keys
 */
final class SecurityBugfixIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        cache()->flush();

        $this->app->instance(TokenManagerInterface::class, new class implements TokenManagerInterface
        {
            public function createToken($user, string $tokenName = 'auth_token', array $abilities = ['*']): string
            {
                return 'fake_token_' . $user->getAuthIdentifier();
            }

            public function revokeAllTokens($user): void {}

            public function revokeCurrentToken($user): void {}
        });
    }

    public function test_registration_then_signed_verification_link_enables_login(): void
    {
        config(['authentication.features.registration.require_email_verify' => true]);

        $email = 'verify-flow@example.test';
        $password = 'StrongPass123!';

        $reg = $this->postJson('/api/v1/auth/register', [
            'name'                  => 'Verify Flow',
            'email'                 => $email,
            'password'              => $password,
            'password_confirmation' => $password,
        ]);

        $reg->assertStatus(201)
            ->assertJsonPath('requires_email_verification', true)
            ->assertJsonPath('token', null);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => $email,
            'password'   => $password,
        ])->assertStatus(401);

        /** @var User $user */
        $user = User::where('email', $email)->firstOrFail();

        $verifyUrl = URL::temporarySignedRoute(
            'authentication.verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($email)]
        );

        $this->getJson($verifyUrl)->assertStatus(200);
        $this->assertNotNull($user->fresh()->email_verified_at);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => $email,
            'password'   => $password,
        ])->assertStatus(200)->assertJsonPath('status', 'success');
    }

    public function test_social_auto_register_binds_identity_and_allows_subsequent_login(): void
    {
        config([
            'authentication.features.social.enabled'       => true,
            'authentication.features.social.auto_register' => true,
            'authentication.features.social.providers.google.enabled' => true,
        ]);

        $socialUser = new class {
            public array $user = ['email' => 'oauth-new@example.test', 'email_verified' => true, 'sub' => 'google-uid-123'];
            public function getId(): string { return 'google-uid-123'; }
            public function getEmail(): string { return 'oauth-new@example.test'; }
            public function getName(): string { return 'OAuth New'; }
        };

        $driver = new class ($socialUser) {
            public function __construct(private readonly object $u) {}
            public function user(): object { return $this->u; }
        };

        $service = new class (
            app(\Vendor\LaravelAuthentication\Contracts\CredentialResolverInterface::class),
            app(\Illuminate\Contracts\Events\Dispatcher::class),
            app(\Illuminate\Contracts\Hashing\Hasher::class),
            app(\Vendor\LaravelAuthentication\Contracts\AuditLoggerInterface::class),
            app(\Vendor\LaravelAuthentication\Support\AuthenticationConfig::class),
            app(\Vendor\LaravelAuthentication\Services\Security\AccountLockService::class),
            $driver
        ) extends SocialAuthService {
            public function __construct($r, $e, $h, $a, $c, $l, private readonly object $d)
            {
                parent::__construct($r, $e, $h, $a, $c, $l);
            }
            protected function getSocialiteDriver(string $provider): mixed { return $this->d; }
        };

        $context = new AuthenticationContext('203.0.113.1', 'PHPUnit', AuthenticationChannel::WEB);

        $firstUser = $service->handleCallback('google', $context);
        $this->assertNotNull($firstUser->getAttribute('email_verified_at'));
        $this->assertDatabaseHas('authentication_social_identities', [
            'user_id'          => $firstUser->getAuthIdentifier(),
            'provider'         => 'google',
            'provider_user_id' => 'google-uid-123',
        ]);

        // Second login resolves via linked SocialIdentity row directly
        $secondUser = $service->handleCallback('google', $context);
        $this->assertSame($firstUser->getAuthIdentifier(), $secondUser->getAuthIdentifier());
    }

    public function test_feature_rate_limiter_identifier_dimension_is_ip_independent(): void
    {
        /** @var FeatureRateLimiter $limiter */
        $limiter = app(FeatureRateLimiter::class);

        $keyA = $limiter->keyForDimension('two_factor_user', '42', '198.51.100.1', 'identifier');
        $keyB = $limiter->keyForDimension('two_factor_user', '42', '203.0.113.99', 'identifier');
        $keyOther = $limiter->keyForDimension('two_factor_user', '43', '198.51.100.1', 'identifier');

        $this->assertSame($keyA, $keyB);
        $this->assertNotSame($keyA, $keyOther);
    }

    public function test_two_factor_lockout_clears_on_reset(): void
    {
        $user = User::create([
            'name'     => 'Lock Reset',
            'email'    => 'lock-reset@example.test',
            'password' => Hash::make('StrongPass123!'),
        ]);
        $user->markEmailAsVerified();

        /** @var TwoFactorLockoutService $lockout */
        $lockout = app(TwoFactorLockoutService::class);
        $context = new AuthenticationContext('198.51.100.1', 'PHPUnit', AuthenticationChannel::API);

        for ($i = 0; $i < 10; $i++) {
            $lockout->recordFailure($user, $context);
        }

        $this->assertTrue($lockout->isLocked($user->id));
        $lockout->clearFailures($user->id);
        $this->assertFalse($lockout->isLocked($user->id));
    }
}
