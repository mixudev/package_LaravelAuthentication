<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Services\Security;

use Illuminate\Cache\RateLimiter;
use Vendor\LaravelAuthentication\Contracts\FeatureRateLimiterInterface;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;
use Vendor\LaravelAuthentication\Support\Normalizers\EmailNormalizer;

/**
 * Manages granular rate limiting per feature (login, otp_request, otp_verify, registration, 2fa, etc.)
 */
class FeatureRateLimiter implements FeatureRateLimiterInterface
{
    public function __construct(
        private readonly RateLimiter $rateLimiter,
        private readonly AuthenticationConfig $config,
        private readonly RateLimitKeyFactory $keyFactory
    ) {}

    public function tooManyAttempts(string $feature, ?string $identifier, string $ipAddress, string $clientId = 'default'): bool
    {
        $rateConfig = $this->config->getRateLimitConfig($feature);

        if (!$rateConfig['enabled']) {
            return false;
        }

        $key = $this->resolveKey($feature, $identifier, $ipAddress, $rateConfig['strategy'], $clientId);

        return $this->rateLimiter->tooManyAttempts($key, $rateConfig['max_attempts']);
    }

    public function hit(string $feature, ?string $identifier, string $ipAddress, string $clientId = 'default'): int
    {
        $rateConfig = $this->config->getRateLimitConfig($feature);

        if (!$rateConfig['enabled']) {
            return 0;
        }

        $key = $this->resolveKey($feature, $identifier, $ipAddress, $rateConfig['strategy'], $clientId);
        $decaySeconds = $rateConfig['decay_minutes'] * 60;

        return $this->rateLimiter->hit($key, $decaySeconds);
    }

    public function clear(string $feature, ?string $identifier, string $ipAddress, string $clientId = 'default'): void
    {
        $rateConfig = $this->config->getRateLimitConfig($feature);
        $key = $this->resolveKey($feature, $identifier, $ipAddress, $rateConfig['strategy'], $clientId);

        $this->rateLimiter->clear($key);
    }

    public function availableIn(string $feature, ?string $identifier, string $ipAddress, string $clientId = 'default'): int
    {
        $rateConfig = $this->config->getRateLimitConfig($feature);
        $key = $this->resolveKey($feature, $identifier, $ipAddress, $rateConfig['strategy'], $clientId);

        return $this->rateLimiter->availableIn($key);
    }

    public function remaining(string $feature, ?string $identifier, string $ipAddress, string $clientId = 'default'): int
    {
        $rateConfig = $this->config->getRateLimitConfig($feature);
        $key = $this->resolveKey($feature, $identifier, $ipAddress, $rateConfig['strategy'], $clientId);

        return $this->rateLimiter->retriesLeft($key, $rateConfig['max_attempts']);
    }

    public function attempts(string $feature, ?string $identifier, string $ipAddress, string $clientId = 'default'): int
    {
        $rateConfig = $this->config->getRateLimitConfig($feature);
        $key = $this->resolveKey($feature, $identifier, $ipAddress, $rateConfig['strategy'], $clientId);

        return $this->rateLimiter->attempts($key);
    }

    public function tooManyAttemptsForDimension(
        string $feature,
        ?string $identifier,
        string $ipAddress,
        string $dimension,
        ?int $maxAttempts = null,
        string $clientId = 'default'
    ): bool {
        $rateConfig = $this->config->getRateLimitConfig($feature);

        if (!$rateConfig['enabled']) {
            return false;
        }

        $key = $this->keyFactory->make($feature, $ipAddress, $identifier, $dimension, $clientId);

        return $this->rateLimiter->tooManyAttempts($key, $maxAttempts ?? $rateConfig['max_attempts']);
    }

    public function hitForDimension(
        string $feature,
        ?string $identifier,
        string $ipAddress,
        string $dimension,
        ?int $decayMinutes = null,
        string $clientId = 'default'
    ): int {
        $rateConfig = $this->config->getRateLimitConfig($feature);

        if (!$rateConfig['enabled']) {
            return 0;
        }

        $key = $this->keyFactory->make($feature, $ipAddress, $identifier, $dimension, $clientId);
        $decaySeconds = ($decayMinutes ?? $rateConfig['decay_minutes']) * 60;

        return $this->rateLimiter->hit($key, $decaySeconds);
    }

    public function clearForDimension(
        string $feature,
        ?string $identifier,
        string $ipAddress,
        string $dimension,
        string $clientId = 'default'
    ): void {
        $key = $this->keyFactory->make($feature, $ipAddress, $identifier, $dimension, $clientId);

        $this->rateLimiter->clear($key);
    }

    public function availableInForDimension(
        string $feature,
        ?string $identifier,
        string $ipAddress,
        string $dimension,
        string $clientId = 'default'
    ): int {
        $key = $this->keyFactory->make($feature, $ipAddress, $identifier, $dimension, $clientId);

        return $this->rateLimiter->availableIn($key);
    }

    public function keyForDimension(
        string $feature,
        ?string $identifier,
        string $ipAddress,
        string $dimension,
        string $clientId = 'default'
    ): string {
        return $this->keyFactory->make($feature, $ipAddress, $identifier, $dimension, $clientId);
    }

    protected function resolveKey(string $feature, ?string $identifier, string $ipAddress, string $strategy, string $clientId = 'default'): string
    {
        $abusePolicy = $this->config->getAbusePolicyConfig();
        if ($feature === 'login' && $abusePolicy['enabled'] && isset($abusePolicy['dimensions']['account'])) {
            $strategy = 'identifier';
        }

        return $this->keyFactory->make($feature, $ipAddress, $identifier, $strategy, $clientId);
    }
}
