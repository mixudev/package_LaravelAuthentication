<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Services\TwoFactor;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Vendor\LaravelAuthentication\Contracts\AuditLoggerInterface;
use Vendor\LaravelAuthentication\DTO\AuthenticationContext;
use Vendor\LaravelAuthentication\Enums\SecurityEventType;
use Vendor\LaravelAuthentication\Models\AccountLockout;
use Vendor\LaravelAuthentication\Services\Security\FeatureRateLimiter;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;
use Vendor\LaravelAuthentication\Support\TwoFactorPendingToken;

/**
 * Enforces a per-user (IP-independent) 2FA failure budget and escalating
 * durable lockout so distributed brute-force across rotating IPs cannot bypass
 * the per-IP/composite challenge limits.
 */
class TwoFactorLockoutService
{
    private const SCOPE = 'two_factor';

    public function __construct(
        private readonly CacheRepository $cache,
        private readonly FeatureRateLimiter $rateLimiter,
        private readonly AuthenticationConfig $config,
        private readonly AuditLoggerInterface $auditService,
        private readonly TwoFactorPendingToken $pendingTokens
    ) {}

    public function isLocked(int|string $userId): bool
    {
        $shadowKey = $this->shadowKey($userId);
        $lockedUntil = $this->cache->get($shadowKey);

        if ($lockedUntil !== null) {
            $carbon = $lockedUntil instanceof \DateTimeInterface
                ? Carbon::instance($lockedUntil)
                : Carbon::parse((string) $lockedUntil);
            if ($carbon->isFuture()) {
                return true;
            }

            $this->cache->forget($shadowKey);
        }

        $record = AccountLockout::query()
            ->where('user_identifier', (string) $userId)
            ->where('scope', self::SCOPE)
            ->first();

        if ($record instanceof AccountLockout && $record->isLocked()) {
            $remainingSeconds = max(1, (int) Carbon::now()->diffInSeconds($record->locked_until, false));
            $this->cache->put($shadowKey, $record->locked_until, $remainingSeconds);

            return true;
        }

        return false;
    }

    public function isRateLimited(int|string $userId, string $clientId = 'default'): bool
    {
        if (!$this->config->isTwoFactorIdentifierRateLimitEnabled()) {
            return false;
        }

        return $this->rateLimiter->tooManyAttemptsForDimension(
            'two_factor_user',
            (string) $userId,
            '0.0.0.0',
            'identifier',
            $this->config->getTwoFactorUserFailureMaxAttempts(),
            $clientId
        );
    }

    public function availableIn(int|string $userId, string $clientId = 'default'): int
    {
        $lockSeconds = 0;
        $shadowKey = $this->shadowKey($userId);
        $lockedUntil = $this->cache->get($shadowKey);

        if ($lockedUntil !== null) {
            $carbon = $lockedUntil instanceof \DateTimeInterface
                ? Carbon::instance($lockedUntil)
                : Carbon::parse((string) $lockedUntil);
            $lockSeconds = max(0, (int) Carbon::now()->diffInSeconds($carbon, false));
        } else {
            $record = AccountLockout::query()
                ->where('user_identifier', (string) $userId)
                ->where('scope', self::SCOPE)
                ->first();

            if ($record instanceof AccountLockout && $record->isLocked()) {
                $lockSeconds = max(1, (int) Carbon::now()->diffInSeconds($record->locked_until, false));
            }
        }

        $rateSeconds = $this->config->isTwoFactorIdentifierRateLimitEnabled()
            ? $this->rateLimiter->availableInForDimension(
                'two_factor_user',
                (string) $userId,
                '0.0.0.0',
                'identifier',
                $clientId
            )
            : 0;

        return max(1, $lockSeconds, $rateSeconds);
    }

    /**
     * Record a wrong 2FA code submission against the user's global budget.
     *
     * @return bool True if an escalating lockout was engaged.
     */
    public function recordFailure(Authenticatable $user, AuthenticationContext $context): bool
    {
        $userId = $user->getAuthIdentifier();
        $decayMinutes = $this->config->getTwoFactorUserFailureDecayMinutes();

        if ($this->config->isTwoFactorIdentifierRateLimitEnabled()) {
            $this->rateLimiter->hitForDimension(
                'two_factor_user',
                (string) $userId,
                $context->ipAddress,
                'identifier',
                $decayMinutes,
                $context->clientId
            );
        }

        $failures = $this->incrementAtomicCounter($userId, $decayMinutes);

        $this->auditService->logEvent(
            SecurityEventType::LOGIN_FAILURE,
            (string) $userId,
            $context,
            null,
            ['action' => 'two_factor_failure', 'failures' => $failures, 'scope' => self::SCOPE]
        );

        if ($failures >= $this->config->getTwoFactorLockoutThreshold()) {
            return $this->engageLockout($user, $context, $failures);
        }

        return false;
    }

    /**
     * Track throttled attempts so sustained distributed guessing still escalates
     * to a durable lockout and revokes outstanding pending challenges.
     */
    public function recordThrottledAttempt(Authenticatable $user, AuthenticationContext $context): bool
    {
        $userId = $user->getAuthIdentifier();
        $decayMinutes = $this->config->getTwoFactorUserFailureDecayMinutes();
        $failures = $this->incrementAtomicCounter($userId, $decayMinutes);

        if ($failures >= $this->config->getTwoFactorLockoutThreshold() && !$this->isLocked($userId)) {
            return $this->engageLockout($user, $context, $failures);
        }

        return false;
    }

    public function clearFailures(int|string $userId, string $clientId = 'default'): void
    {
        $this->cache->forget($this->failureCounterKey($userId));
        $this->cache->forget($this->shadowKey($userId));

        if ($this->config->isTwoFactorIdentifierRateLimitEnabled()) {
            $this->rateLimiter->clearForDimension(
                'two_factor_user',
                (string) $userId,
                '0.0.0.0',
                'identifier',
                $clientId
            );
        }

        AccountLockout::query()
            ->where('user_identifier', (string) $userId)
            ->where('scope', self::SCOPE)
            ->delete();
    }

    public function failureCount(int|string $userId): int
    {
        return (int) $this->cache->get($this->failureCounterKey($userId), 0);
    }

    private function incrementAtomicCounter(int|string $userId, int $decayMinutes): int
    {
        $key = $this->failureCounterKey($userId);
        $this->cache->add($key, 0, now()->addMinutes($decayMinutes));

        return (int) $this->cache->increment($key);
    }

    private function engageLockout(Authenticatable $user, AuthenticationContext $context, int $failures): bool
    {
        $userId = $user->getAuthIdentifier();
        $userIdentifier = (string) $userId;
        $baseMinutes = $this->config->getTwoFactorLockoutMinutes();
        $factor = $this->config->getTwoFactorLockoutEscalationFactor();
        $maxMinutes = $this->config->getTwoFactorLockoutMaxMinutes();

        $attempt = 0;
        while (true) {
            try {
                $durationMinutes = DB::transaction(function () use ($userIdentifier, $failures, $baseMinutes, $factor, $maxMinutes): int {
                    /** @var AccountLockout|null $record */
                    $record = AccountLockout::query()
                        ->where('user_identifier', $userIdentifier)
                        ->where('scope', self::SCOPE)
                        ->lockForUpdate()
                        ->first();

                    $escalationCount = 1;

                    if ($record === null) {
                        $duration = min($maxMinutes, $baseMinutes);
                        $record = new AccountLockout([
                            'user_identifier'  => $userIdentifier,
                            'scope'            => self::SCOPE,
                            'failed_attempts'  => $failures,
                            'locked_until'     => Carbon::now()->addMinutes($duration),
                            'last_failure_at'  => Carbon::now(),
                            'reason'           => 'two_factor_brute_force',
                            'escalation_count' => $escalationCount,
                        ]);
                        $record->save();

                        return $duration;
                    }

                    if ($record->isLocked()) {
                        return max(1, (int) Carbon::now()->diffInMinutes($record->locked_until, false));
                    }

                    // Reset escalation if previous lockout expired long ago (> 2x maxMinutes)
                    if ($record->last_failure_at === null || !$record->last_failure_at->copy()->addMinutes($maxMinutes * 2)->isPast()) {
                        $escalationCount = max(1, (int) $record->escalation_count + 1);
                    }

                    $multiplier = $factor > 1 ? (int) ($factor ** ($escalationCount - 1)) : 1;
                    $duration = min($maxMinutes, $baseMinutes * max(1, $multiplier));

                    $record->failed_attempts = $failures;
                    $record->locked_until = Carbon::now()->addMinutes($duration);
                    $record->last_failure_at = Carbon::now();
                    $record->reason = 'two_factor_brute_force';
                    $record->escalation_count = $escalationCount;
                    $record->save();

                    return $duration;
                });

                break;
            } catch (UniqueConstraintViolationException $e) {
                if (++$attempt >= 2) {
                    throw $e;
                }
            }
        }

        $lockedUntil = Carbon::now()->addMinutes($durationMinutes);
        $this->cache->put($this->shadowKey($userId), $lockedUntil, max(1, $durationMinutes * 60));

        $this->pendingTokens->invalidateAllForUser($userId);

        $this->auditService->logEvent(
            SecurityEventType::TWO_FACTOR_LOCKED,
            $userIdentifier,
            $context,
            null,
            [
                'scope'            => self::SCOPE,
                'failures'         => $failures,
                'duration_minutes' => $durationMinutes,
            ]
        );

        return true;
    }

    private function failureCounterKey(int|string $userId): string
    {
        return 'auth_2fa_fail|' . hash('sha256', (string) $userId);
    }

    private function shadowKey(int|string $userId): string
    {
        return 'auth:lockout:shadow:' . self::SCOPE . ':' . hash('sha256', (string) $userId);
    }
}
