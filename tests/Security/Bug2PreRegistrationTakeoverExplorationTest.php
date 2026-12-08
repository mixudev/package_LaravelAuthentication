<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Tests\Security;

use Illuminate\Contracts\Events\Dispatcher as EventDispatcher;
use Illuminate\Contracts\Hashing\Hasher;
use Vendor\LaravelAuthentication\Contracts\AuditLoggerInterface;
use Vendor\LaravelAuthentication\Contracts\CredentialResolverInterface;
use Vendor\LaravelAuthentication\Contracts\OtpServiceInterface;
use Vendor\LaravelAuthentication\Contracts\TokenManagerInterface;
use Vendor\LaravelAuthentication\DTO\AuthenticationContext;
use Vendor\LaravelAuthentication\Enums\AuthenticationChannel;
use Vendor\LaravelAuthentication\Exceptions\AccountLockedException;
use Vendor\LaravelAuthentication\Exceptions\AuthenticationException;
use Vendor\LaravelAuthentication\Exceptions\InvalidCredentialsException;
use Vendor\LaravelAuthentication\Services\Security\AccountLockService;
use Vendor\LaravelAuthentication\Services\Social\SocialAuthService;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;
use Vendor\LaravelAuthentication\Tests\Fixtures\User;
use Vendor\LaravelAuthentication\Tests\TestCase;

/**
 * EXPLORATION TEST — runs on UNFIXED code BEFORE the fix.
 *
 * **Property 2: Bug Condition - Email Verification Gate on Registration and Login**
 * For any registration performed while `features.registration.require_email_verify = true`,
 * the fixed system SHALL send a verification link at registration time and SHALL reject
 * password and OTP login for that account until `email_verified_at` is set, with the
 * rejection message indistinguishable from a generic invalid-credentials response.
 *
 * **Property 3: Bug Condition - Social Login Binding Confirmation**
 * For any social callback where a local account matches the provider email but that
 * account's email is not locally verified and/or is not already linked to that
 * provider, the fixed system SHALL NOT authenticate into the existing account
 * directly; it SHALL require verified local email plus an explicit linking/
 * confirmation flow before linking, so pre-registered accounts cannot be shared
 * with or taken over by the email's true owner.
 *
 * **Validates: Requirements 2.3, 2.4 (bug conditions 1.3, 1.4)**
 *
 * These tests are EXPECTED TO FAIL on unfixed code — each failure is the
 * counterexample that confirms BUG-2 (pre-registration account takeover via
 * unverified email + bare-email social linking) exists.
 *
 * Confirmed counterexample scenario they encode:
 *   1. Attacker registers `victim@corp.com` — account is created ACTIVE, no
 *      verification email is dispatched (the `require_email_verify` config key is
 *      dead: no code path reads it).
 *   2. Attacker (and anyone with the password) can password-login and OTP-login
 *      into that unverified account.
 *   3. The legitimate owner of `victim@corp.com` later clicks "Login with
 *      Google"; Google returns `email_verified = true`; `handleCallback`
 *      resolves the local user purely by email match and authenticates the
 *      VICTIM directly into the attacker's pre-registered account — shared
 *      access / account takeover, with no provider-identity binding step.
 */
final class Bug2PreRegistrationTakeoverExplorationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        cache()->flush();

        // The fixture User has no HasApiTokens (no Sanctum in the test bench),
        // so API registration/login need a stand-in token manager. This mirrors
        // the existing ApiUserPayloadSanitizationTest pattern.
        $this->app->instance(TokenManagerInterface::class, new class implements TokenManagerInterface
        {
            public function createToken($user, string $tokenName = 'auth_token', array $abilities = ['*']): string
            {
                return 'fake_token_' . $user->getAuthIdentifier();
            }

            public function revokeAllTokens($user): void {}

            public function revokeCurrentToken($user): void {}
        });

        // The dead key under test — set explicitly so the test is self-documenting.
        config(['authentication.features.registration.require_email_verify' => true]);
        config(['authentication.features.social.enabled' => true]);
        config(['authentication.features.social.providers.google.enabled' => true]);
        config(['authentication.features.social.strict_email_verification' => true]);
    }

    /**
     * **Property 2: Bug Condition** — registration under
     * `require_email_verify = true` must dispatch a verification email.
     *
     * On UNFIXED code: RegistrationService::register saves the user and
     * dispatches only the UserRegistered event; no mailable, no
     * sendEmailVerificationNotification. The victim never learns that an
     * account exists under their email address.
     */
    public function test_property_2_registration_dispatches_verification_email_when_required(): void
    {
        $email = 'victim-' . uniqid() . '@corp.com';

        $response = $this->postJson('/api/v1/auth/register', [
            'name'                  => 'Attacker',
            'email'                 => $email,
            'password'              => 'AttackerPass123!',
            'password_confirmation' => 'AttackerPass123!',
        ]);

        $this->assertTrue(
            $response->status() >= 200 && $response->status() < 300,
            'Registration itself must succeed; got status ' . $response->status() . ': '
            . substr((string) $response->getContent(), 0, 300)
        );

        $dispatched = $this->mailDispatchedTo($email);

        $this->assertGreaterThanOrEqual(
            1,
            $dispatched,
            'COUNTEREXAMPLE (BUG-2, condition 1.3): registration of "' . $email . '" with '
            . 'features.registration.require_email_verify = true dispatched 0 verification emails. '
            . 'The key is dead — no code path in src/ reads features.registration.require_email_verify, '
            . 'so anyone can register an email they do not own and the real owner is never notified '
            . '(requirement 2.3 violated).'
        );

        // EXPECTED (fixed): the account is created pending verification.
        $user = User::where('email', $email)->first();
        $this->assertNotNull($user, 'The registered account must exist.');
        $this->assertNull(
            $user->email_verified_at,
            'COUNTEREXAMPLE (BUG-2): the account was created already verified (email_verified_at set) '
            . 'without the owner ever confirming the address.'
        );
    }

    /**
     * **Property 2: Bug Condition** — an unverified account must NOT be able
     * to password-login.
     *
     * On UNFIXED code: login succeeds (200 + token) because no login strategy,
     * AuthenticationService, or controller consults email_verified_at — the
     * attacker's pre-registered account is fully usable.
     */
    public function test_property_2_unverified_account_password_login_is_rejected(): void
    {
        $email = 'victim-' . uniqid() . '@corp.com';
        $password = 'AttackerPass123!';

        $register = $this->postJson('/api/v1/auth/register', [
            'name'                  => 'Attacker',
            'email'                 => $email,
            'password'              => $password,
            'password_confirmation' => $password,
        ]);
        $this->assertTrue(
            $register->status() >= 200 && $register->status() < 300,
            'Registration must succeed; got ' . $register->status()
        );

        $user = User::where('email', $email)->first();
        $this->assertNotNull($user);
        $this->assertNull($user->email_verified_at, 'Account must be unverified after registration.');

        $login = $this->postJson('/api/v1/auth/login', [
            'identifier' => $email,
            'password'   => $password,
        ]);

        $status = $login->status();
        $body = (string) $login->getContent();

        $this->assertSame(
            401,
            $status,
            'COUNTEREXAMPLE (BUG-2, condition 1.3): password login for the UNVERIFIED account '
            . '"' . $email . '" returned status ' . $status . ' with body: ' . substr($body, 0, 300)
            . '. require_email_verify = true is never enforced on the login path, so the pre-registered '
            . 'account is active and fully usable (requirement 2.3 violated).'
        );
        $this->assertSame(
            'invalid_credentials',
            $login->json('status'),
            'The rejection must be a generic invalid-credentials response (anti-enumeration, 3.6).'
        );
    }

    /**
     * **Property 2: Bug Condition** — an unverified account must NOT be able
     * to login via OTP either (the gate covers password AND OTP login).
     *
     * On UNFIXED code: OtpService::verify resolves the user and returns it
     * (dispatching OtpVerified / LOGIN_SUCCESS) without ever consulting
     * email_verified_at.
     */
    public function test_property_2_unverified_account_otp_login_is_rejected(): void
    {
        config(['authentication.features.otp.enabled' => true]);
        config(['authentication.features.otp.send_email' => false]);

        $email = 'victim-' . uniqid() . '@corp.com';
        User::create([
            'name'              => 'Attacker',
            'email'             => $email,
            'password'          => \Illuminate\Support\Facades\Hash::make('AttackerPass123!'),
            'email_verified_at' => null,
        ]);

        $context = new AuthenticationContext('198.51.100.10', 'PHPUnit', AuthenticationChannel::API);

        /** @var OtpServiceInterface $otp */
        $otp = app(OtpServiceInterface::class);
        $code = $otp->generate($email, $context);
        $this->assertNotSame('', (string) $code, 'OTP code generation must produce a code.');

        $resolved = null;
        $rejected = false;
        try {
            $resolved = $otp->verify($email, $code, $context);
        } catch (InvalidCredentialsException|AuthenticationException) {
            $rejected = true;
        }

        $this->assertTrue(
            $rejected || $resolved === null,
            'COUNTEREXAMPLE (BUG-2, condition 1.3): OTP login for the UNVERIFIED account "' . $email
            . '" resolved to a user (id ' . var_export($resolved?->getAuthIdentifier(), true)
            . ') — OtpService::verify never checks email_verified_at, so the OTP login gate is absent '
            . 'for unverified accounts (requirement 2.3 violated).'
        );
    }

    /**
     * **Property 3: Bug Condition** — a social callback whose provider email
     * matches a pre-existing local account that is NOT linked to the provider
     * must NOT authenticate into that account.
     *
     * On UNFIXED code: SocialAuthService::handleCallback resolves the user by
     * the email column alone; with email_verified = true returned by the
     * provider, the strict_email_verification guard passes (it only rejects
     * when the provider does NOT confirm) and the victim is logged directly
     * into the attacker-created account.
     */
    public function test_property_3_social_bare_email_match_must_not_authenticate_into_existing_account(): void
    {
        // Step 1 — attacker pre-registers the victim's email (condition 1.3).
        $attacker = User::create([
            'name'              => 'Attacker',
            'email'             => 'victim@corp.com',
            'password'          => \Illuminate\Support\Facades\Hash::make('AttackerPass123!'),
            'email_verified_at' => null, // never verified by the true owner
        ]);

        // Step 2 — the legitimate owner logs in with Google; the provider
        // confirms email_verified = true for victim@corp.com.
        $service = $this->socialServiceReturning(
            email: 'victim@corp.com',
            providerEmailVerified: true,
        );

        $context = new AuthenticationContext('203.0.113.50', 'GoogleOAuth/1.0', AuthenticationChannel::WEB);

        $returnedId = null;
        $rejected = false;
        try {
            $user = $service->handleCallback('google', $context);
            $returnedId = $user->getAuthIdentifier();
        } catch (AuthenticationException|AccountLockedException) {
            $rejected = true; // explicit SOCIAL_LINK_REJECTED / confirmation-flow routing
        }

        $this->assertTrue(
            $rejected || $returnedId !== $attacker->id,
            'COUNTEREXAMPLE (BUG-2, condition 1.4): the Google callback for victim@corp.com '
            . '(email_verified = true) resolved the local user by BARE EMAIL MATCH and '
            . ($returnedId === null ? 'authenticated' : 'returned user id ' . $returnedId)
            . ' — the victim was logged directly into the attacker\'s pre-registered account '
            . '(attacker id ' . $attacker->id . ') with no provider-identity binding and no '
            . 'locally verified email. The attacker keeps password access to the same account: '
            . 'persistent shared access / account takeover (requirement 2.4 violated).'
        );

        if (!$rejected) {
            $this->assertNotInstanceOf(
                \get_class($attacker),
                User::find($returnedId)->first() ?? null,
                'Sanity: returned id must not reference the pre-registered account.'
            );
        }
    }

    /**
     * **Property 3: Bug Condition** — randomized check across local
     * verification states.
     *
     * For every pre-existing local account holding the provider email —
     * whether its local email is unverified OR verified — that is not
     * explicitly linked to the provider, a callback with provider
     * email_verified = true must never authenticate into it. (Even a
     * locally-verified account must go through explicit link confirmation;
     * on unfixed code there is no link state at all, only the email match.)
     *
     * Deterministic seed so counterexamples are reproducible.
     */
    public function test_property_3_random_local_states_never_authenticate_unlinked_account(): void
    {
        mt_srand(2024);

        for ($round = 0; $round < 4; $round++) {
            $locallyVerified = mt_rand(0, 1) === 1;
            $email = 'victim' . $round . '@corp.com';

            $attacker = User::create([
                'name'              => 'Attacker Round ' . $round,
                'email'             => $email,
                'password'          => \Illuminate\Support\Facades\Hash::make('AttackerPass123!'),
                'email_verified_at' => $locallyVerified ? now() : null,
            ]);

            $service = $this->socialServiceReturning(
                email: $email,
                providerEmailVerified: true,
            );

            $context = new AuthenticationContext('203.0.113.' . (60 + $round), 'GoogleOAuth/1.0', AuthenticationChannel::WEB);

            $returnedId = null;
            $rejected = false;
            try {
                $user = $service->handleCallback('google', $context);
                $returnedId = $user->getAuthIdentifier();
            } catch (AuthenticationException|AccountLockedException) {
                $rejected = true;
            }

            $this->assertTrue(
                $rejected || $returnedId !== $attacker->id,
                'COUNTEREXAMPLE (BUG-2, round ' . $round . ', local email_verified_at = '
                . var_export($locallyVerified, true) . '): the provider-verified callback for '
                . '"' . $email . '" authenticated directly into the pre-registered account (id '
                . $attacker->id . ') — resolution is by email alone, with no provider-identity '
                . 'binding and no explicit link flow (requirement 2.4 violated).'
            );
        }
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Count emails dispatched to an address through the array mailer
     * (the TestCase wires mail.default = 'array'; the sync queue delivers
     * queued mailables inline, so both send() and queue() are captured).
     */
    private function mailDispatchedTo(string $email): int
    {
        $count = 0;

        $mailer = app('mail.manager')->mailer('array');
        $transport = $mailer->getSymfonyTransport();

        if (!method_exists($transport, 'messages')) {
            return 0;
        }

        foreach ($transport->messages() as $message) {
            foreach ($message->getEnvelope()->getRecipients() as $address) {
                if ((string) $address->getAddress() === $email) {
                    $count++;
                    continue 2;
                }
            }
        }

        return $count;
    }

    /**
     * Build a SocialAuthService whose Socialite driver is replaced by a fake
     * returning the given provider identity — bypassing the real Socialite
     * package (not installed in the test bench) while exercising the actual
     * handleCallback() code under test.
     */
    private function socialServiceReturning(string $email, bool $providerEmailVerified): SocialAuthService
    {
        $socialUser = new class ($email, $providerEmailVerified) {
            public array $user;

            public function __construct(private readonly string $address, private readonly bool $verified)
            {
                $this->user = [
                    'email'          => $address,
                    'email_verified' => $verified,
                ];
            }

            public function getEmail(): string
            {
                return $this->address;
            }

            public function getName(): string
            {
                return 'Legitimate Owner';
            }
        };

        $driver = new class ($socialUser) {
            public function __construct(private readonly object $socialUser) {}

            public function user(): object
            {
                return $this->socialUser;
            }
        };

        $deps = [
            app(CredentialResolverInterface::class),
            app(EventDispatcher::class),
            app(Hasher::class),
            app(AuditLoggerInterface::class),
            app(AuthenticationConfig::class),
            app(AccountLockService::class),
        ];

        return new class (...[...$deps, $driver]) extends SocialAuthService {
            public function __construct(
                \Vendor\LaravelAuthentication\Contracts\CredentialResolverInterface $resolver,
                \Illuminate\Contracts\Events\Dispatcher $events,
                \Illuminate\Contracts\Hashing\Hasher $hasher,
                \Vendor\LaravelAuthentication\Contracts\AuditLoggerInterface $audit,
                \Vendor\LaravelAuthentication\Support\AuthenticationConfig $config,
                \Vendor\LaravelAuthentication\Services\Security\AccountLockService $lock,
                private readonly object $fakeDriver
            ) {
                parent::__construct($resolver, $events, $hasher, $audit, $config, $lock);
            }

            protected function getSocialiteDriver(string $provider): mixed
            {
                return $this->fakeDriver;
            }
        };
    }
}
