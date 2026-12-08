<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Services\Core;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Vendor\LaravelAuthentication\Contracts\AuditLoggerInterface;
use Vendor\LaravelAuthentication\Contracts\FeatureRateLimiterInterface;
use Vendor\LaravelAuthentication\Contracts\PasswordHistoryRepositoryInterface;
use Vendor\LaravelAuthentication\Contracts\RegistrationServiceInterface;
use Vendor\LaravelAuthentication\DTO\AuthenticationContext;
use Vendor\LaravelAuthentication\DTO\RegisterData;
use Vendor\LaravelAuthentication\Enums\SecurityEventType;
use Vendor\LaravelAuthentication\Events\UserRegistered;
use Vendor\LaravelAuthentication\Exceptions\AuthenticationException;
use Vendor\LaravelAuthentication\Exceptions\AuthenticationThrottledException;
use Vendor\LaravelAuthentication\Mail\EmailVerificationMail;
use Vendor\LaravelAuthentication\Services\Password\PasswordService;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;
use Vendor\LaravelAuthentication\Support\RouteConfig;

/**
 * Service managing user registration, data persistence, hashing, and event dispatching.
 */
class RegistrationService implements RegistrationServiceInterface
{
    public function __construct(
        private readonly Hasher $hasher,
        private readonly Dispatcher $events,
        private readonly AuthenticationConfig $config,
        private readonly AuditLoggerInterface $auditService,
        private readonly PasswordHistoryRepositoryInterface $passwordHistoryRepo,
        private readonly FeatureRateLimiterInterface $rateLimiter,
        private readonly PasswordService $passwordService,
    ) {}

    public function isEnabled(): bool
    {
        return $this->config->isEnabled() && $this->config->isRegistrationEnabled();
    }

    public function register(RegisterData $data, AuthenticationContext $context): Authenticatable
    {
        if (!$this->isEnabled()) {
            throw new AuthenticationException((string) __('authentication::messages.registration_disabled_runtime'));
        }

        $ip = $context->ipAddress;

        if ($this->rateLimiter->tooManyAttempts('registration', null, $ip, $context->clientId)) {
            throw new AuthenticationThrottledException(
                max(1, $this->rateLimiter->availableIn('registration', null, $ip, $context->clientId))
            );
        }

        $this->rateLimiter->hit('registration', null, $ip, $context->clientId);

        // Validate password complexity at service layer (defense in depth)
        $this->passwordService->validate($data->password);

        $userModelClass = $this->config->getUserModel();

        /** @var Model&Authenticatable $user */
        $user = new $userModelClass();

        $emailColumn = $this->config->getIdentifierColumn('email');
        $passwordColumn = $this->config->getIdentifierColumn('password');

        $user->forceFill([
            'name'           => $data->name,
            $emailColumn     => $data->email,
            $passwordColumn  => $this->hasher->make($data->password),
        ]);

        DB::transaction(function () use ($user): void {
            $user->save();

            if ($this->config->isPasswordHistoryEnabled()) {
                $this->passwordHistoryRepo->recordPassword($user, $user->getAuthPassword());
            }
        });

        if ($this->config->isEmailVerificationRequired() && $this->config->isRegistrationVerificationEmailEnabled()) {
            $this->dispatchVerificationEmail($user, $data->email);
        }

        $this->events->dispatch(new UserRegistered($user, $context));

        $this->auditService->logEvent(
            SecurityEventType::USER_REGISTERED,
            $data->email,
            $context,
            null,
            ['action' => 'user_registered', 'user_id' => $user->getAuthIdentifier()]
        );

        return $user;
    }

    protected function dispatchVerificationEmail(Model&Authenticatable $user, string $email): void
    {
        $ttlMinutes = $this->config->getEmailVerificationTtlMinutes();
        $router = app('router');
        $routeName = RouteConfig::name('verification.verify');
        $targetRoute = $router->has($routeName)
            ? $routeName
            : ($router->has('verification.verify') ? 'verification.verify' : null);

        $verificationUrl = $targetRoute !== null
            ? URL::temporarySignedRoute(
                $targetRoute,
                now()->addMinutes($ttlMinutes),
                [
                    'id'   => $user->getKey(),
                    'hash' => sha1($email),
                ]
            )
            : url('/email/verify/' . $user->getKey() . '/' . sha1($email));

        $mailable = new EmailVerificationMail($verificationUrl, $ttlMinutes, $user);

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
