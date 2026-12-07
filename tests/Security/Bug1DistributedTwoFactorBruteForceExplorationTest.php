<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Tests\Security;

use Illuminate\Support\Facades\Hash;
use Vendor\LaravelAuthentication\Models\TwoFactorAuthentication;
use Vendor\LaravelAuthentication\Services\TwoFactor\TotpService;
use Vendor\LaravelAuthentication\Support\TwoFactorPendingToken;
use Vendor\LaravelAuthentication\Tests\Fixtures\User;
use Vendor\LaravelAuthentication\Tests\TestCase;

/**
 * EXPLORATION TEST — runs on UNFIXED code BEFORE the fix.
 *
 * **Property 1: Bug Condition - Per-User 2FA Failure Budget and Escalating Lockout**
 *
 * For any 2FA verification attempt where the code is wrong, the fixed system
 * SHALL count the failure in a single per-identifier (user) budget shared
 * across all source IPs; when that budget is exceeded within its window, the
 * system SHALL invalidate all pending tokens and web-session challenges for
 * that user, reject new challenges for the escalation cooldown, and emit a
 * per-user 2FA failure audit event, in addition to (not instead of) the
 * existing composite user+IP bucket.
 *
 * **Validates: Requirements 2.1, 2.2 (bug condition 1.1, 1.2)**
 *
 * These tests are EXPECTED TO FAIL on unfixed code — the failure is the
 * counterexample that confirms BUG-1 (distributed 2FA brute force via IP
 * rotation) exists. The one composite-bucket guard test is expected to PASS
 * (it pins preservation requirement 3.7 while the bug is present).
 */
final class Bug1DistributedTwoFactorBruteForceExplorationTest extends TestCase
{
    private const API_VERIFY = '/api/v1/auth/two-factor/verify';

    protected function setUp(): void
    {
        parent::setUp();
        cache()->flush();
    }

    /**
     * BUG-1 core: after 5 wrong codes from IP A, the 6th wrong code from a
     * NEW IP B must still be throttled — the per-user budget is shared
     * across all IPs.
     *
     * On UNFIXED code: the composite (user+IP) bucket for IP B is fresh, so
     * the IP-B attempt is accepted for processing (422 invalid-code, not a
     * throttle) — an attacker rotating IPs gets a fresh 5-attempt budget per
     * IP against the same user.
     */
    public function test_property_1_ip_rotation_grants_fresh_attempt_budget_per_ip(): void
    {
        $user = $this->userWithConfirmedTwoFactor($secret);
        $token = app(TwoFactorPendingToken::class)->issue($user->id);
        $wrong = $this->wrongCodeFor($secret);
        $ipA = '198.51.100.10';
        $ipB = '198.51.100.99';

        // 5 wrong codes from IP A — the composite budget for (user, IP A).
        for ($i = 1; $i <= 5; $i++) {
            $outcome = $this->attempt($token, $ipA, $wrong);
            $this->assertSame('processed_invalid_code', $outcome, "attempt {$i} from IP A should be processed");
        }

        // EXPECTED (fixed): the 6th attempt for this user — from ANY IP — is
        // throttled by the per-identifier budget shared across IPs.
        $outcomeB = $this->attempt($token, $ipB, $wrong);

        $this->assertNotSame(
            'processed_invalid_code',
            $outcomeB,
            'COUNTEREXAMPLE (BUG-1): the attempt from the rotated IP B was accepted for processing. '
            . "Outcome: '{$outcomeB}'. A per-user 2FA failure budget shared across IPs does not exist; "
            . 'each rotated IP grants a fresh 5-attempt composite budget against the same user, '
            . 'so distributed TOTP guessing is bounded only per-IP (requirement 2.1 violated).'
        );
        $this->assertSame(
            'throttled',
            $outcomeB,
            "Expected the IP-B attempt to be throttled by the per-user budget; got '{$outcomeB}'."
        );
    }

    /**
     * BUG-1 escalation: 50 wrong codes across 10 IPs (5 per IP, within each
     * composite budget) must trigger a per-user lockout — all pending tokens
     * for the user invalidated and new challenges rejected during cooldown.
     *
     * On UNFIXED code: no escalation, no lockout, the original pending token
     * still resolves, and a fresh challenge (new pending token, fresh IP) is
     * still processed — 50+ aggregate guesses per user are allowed.
     */
    public function test_property_1_no_escalation_after_50_wrong_codes_across_10_ips(): void
    {
        $user = $this->userWithConfirmedTwoFactor($secret);
        $pending = app(TwoFactorPendingToken::class);
        $token = $pending->issue($user->id);
        $wrong = $this->wrongCodeFor($secret);

        $processed = 0;
        $throttled = 0;
        for ($i = 0; $i < 50; $i++) {
            $ip = '203.0.113.' . (($i % 10) + 1); // 10 rotating IPs, 5 attempts each
            $outcome = $this->attempt($token, $ip, $wrong);
            if ($outcome === 'processed_invalid_code') {
                $processed++;
            } elseif ($outcome === 'throttled') {
                $throttled++;
            }
        }

        // EXPECTED (fixed): a per-user budget of 5/15min means only 5 of the 50
        // attempts are processed, then every further attempt (any IP) is locked.
        $this->assertLessThanOrEqual(
            5,
            $processed,
            'COUNTEREXAMPLE (BUG-1): ' . $processed . ' of 50 wrong-code attempts for user '
            . $user->id . ' across 10 IPs were processed for verification (' . $throttled . ' throttled). '
            . 'There is no per-user aggregate failure budget and no escalating lockout; the 1,000,000-code '
            . 'TOTP space can be exhausted in days with a modest botnet (requirement 2.2 violated).'
        );

        // EXPECTED (fixed): the pending token is invalidated on lockout.
        $stillResolves = $pending->resolve($token);
        $this->assertNull(
            $stillResolves,
            "COUNTEREXAMPLE (BUG-1): the original pending token still resolves to user id "
            . var_export($stillResolves, true)
            . ' after 50 wrong codes — no invalidation of pending challenges on repeated 2FA failure.'
        );

        // EXPECTED (fixed): a fresh challenge for the same user (simulating a
        // new login with the attacker-known password) is rejected during the
        // cooldown lockout, from a fresh IP.
        $freshToken = $pending->issue($user->id);
        $freshOutcome = $this->attempt($freshToken, '203.0.113.200', $wrong);
        $this->assertNotSame(
            'processed_invalid_code',
            $freshOutcome,
            "COUNTEREXAMPLE (BUG-1): a NEW pending token issued after 50 wrong codes was still "
            . "processed for verification (outcome: '{$freshOutcome}') from a fresh IP — new challenges "
            . 'are not rejected during an escalation cooldown because no lockout engages.'
        );
    }

    /**
     * Preservation guard (requirement 3.7): the existing composite bucket
     * still throttles the 6th wrong code from the same user+IP. This is
     * expected to PASS on unfixed code — it pins the behavior the fix must
     * keep while adding the per-user budget.
     */
    public function test_property_1_composite_bucket_still_throttles_sixth_attempt_same_user_and_ip(): void
    {
        $user = $this->userWithConfirmedTwoFactor($secret);
        $token = app(TwoFactorPendingToken::class)->issue($user->id);
        $wrong = $this->wrongCodeFor($secret);
        $ip = '192.0.2.55';

        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame('processed_invalid_code', $this->attempt($token, $ip, $wrong));
        }

        $sixth = $this->attempt($token, $ip, $wrong);
        $this->assertSame(
            'throttled',
            $sixth,
            "Existing composite 5/5min user+IP bucket no longer throttles the 6th attempt (regression against 3.7)."
        );
    }

    /**
     * **Property 1: Bug Condition** — randomized sequence check.
     *
     * For a random sequence of (IP, wrong-code) attempts for one user, every
     * attempt after the per-user budget (5) is exhausted — regardless of
     * which IP it comes from — must NOT be processed for verification.
     * Each IP appears at most 4 times so the composite bucket alone can
     * never throttle; any "processed" attempt after the 5th failure is
     * attributable to the missing per-user budget.
     */
    public function test_property_1_random_attempt_sequences_per_user_budget_independent_of_ip(): void
    {
        mt_srand(1337); // deterministic seed — reproducible counterexamples

        for ($round = 0; $round < 5; $round++) {
            $user = $this->userWithConfirmedTwoFactor($secret);
            $pending = app(TwoFactorPendingToken::class);
            $token = $pending->issue($user->id);
            $wrong = $this->wrongCodeFor($secret);

            // Build a sequence of 15 attempts across 4 IPs, max 4 per IP.
            $ips = ['203.0.113.30', '203.0.113.31', '203.0.113.32', '203.0.113.33'];
            $perIp = array_fill_keys($ips, 0);
            $sequence = [];
            for ($i = 0; $i < 15; $i++) {
                do {
                    $ip = $ips[mt_rand(0, count($ips) - 1)];
                } while ($perIp[$ip] >= 4);
                $perIp[$ip]++;
                $sequence[] = $ip;
            }

            $failuresBefore = 0;
            foreach ($sequence as $i => $ip) {
                $outcome = $this->attempt($token, $ip, $wrong);
                $expectedProcessed = $failuresBefore < 5; // per-user budget: 5 failures

                if ($expectedProcessed) {
                    $this->assertSame(
                        'processed_invalid_code',
                        $outcome,
                        "round {$round}, attempt " . ($i + 1) . " (failure #" . ($failuresBefore + 1)
                        . ", IP {$ip}) should be processed while within the per-user budget."
                    );
                    $failuresBefore++;
                } else {
                    $this->assertNotSame(
                        'processed_invalid_code',
                        $outcome,
                        "COUNTEREXAMPLE (BUG-1, round {$round}): attempt " . ($i + 1) . " from IP {$ip} "
                        . 'was processed for verification even though the user already accumulated '
                        . $failuresBefore . ' wrong-code failures across multiple IPs. '
                        . 'The failure budget is per-IP (composite), not per-user (requirement 2.1 violated).'
                    );
                }
            }
        }
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function userWithConfirmedTwoFactor(?string &$secret): User
    {
        $user = User::create([
            'name'     => 'Bug1 Victim ' . uniqid(),
            'username' => 'bug1victim' . uniqid(),
            'email'    => 'bug1victim' . uniqid() . '@example.test',
            'password' => Hash::make('CorrectPass123!'),
            'email_verified_at' => now(),
        ]);

        $secret = app(TotpService::class)->generateSecret(32);

        TwoFactorAuthentication::create([
            'user_id'        => $user->id,
            'secret'         => $secret,
            'recovery_codes' => [],
            'confirmed_at'   => now(),
            'last_used_timestep' => null,
        ]);

        return $user;
    }

    /**
     * A 6-digit code that is NOT valid for the secret in the current
     * timestep or its drift window (window = 1).
     */
    private function wrongCodeFor(string $secret): string
    {
        $totp = app(TotpService::class);
        $counter = intdiv(time(), 30);

        $valid = [];
        for ($drift = -1; $drift <= 1; $drift++) {
            $valid[$totp->calculateCode($secret, ($counter + $drift) * 30)] = true;
        }

        for ($i = 0; $i < 10; $i++) {
            $candidate = str_pad((string) $i, 6, '0', STR_PAD_LEFT);
            if (!isset($valid[$candidate])) {
                return $candidate;
            }
        }

        return '999999';
    }

    /**
     * Submit a 2FA verify attempt via the stateless API with a forged
     * source IP, and classify the outcome.
     *
     * Classification is robust for the fixed code too: after a lockout the
     * token may be invalidated (401) or throttled (422) — both are
     * "rejected", only "processed_invalid_code" means the attempt was
     * accepted for TOTP verification.
     */
    private function attempt(string $token, string $ip, string $code): string
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson(self::API_VERIFY, [
                'pending_token' => $token,
                'code'          => $code,
            ]);

        $status = $response->status();
        $content = (string) $response->getContent();

        if ($status === 401) {
            return 'rejected_401';
        }
        if ($status === 429 || str_contains($content, 'Too many attempts')) {
            return 'throttled';
        }
        if ($status === 422 && str_contains($content, 'two-factor authentication or recovery code is invalid')) {
            return 'processed_invalid_code';
        }

        return 'other:' . $status . ':' . substr($content, 0, 200);
    }
}
