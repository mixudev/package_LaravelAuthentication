<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Http\Controllers;

use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;
use Vendor\LaravelAuthentication\Contracts\FeatureRateLimiterInterface;
use Vendor\LaravelAuthentication\Contracts\TokenManagerInterface;
use Vendor\LaravelAuthentication\DTO\AuthenticationContext;
use Vendor\LaravelAuthentication\Events\LoginSucceeded;
use Vendor\LaravelAuthentication\Services\Session\DeviceTrustService;
use Vendor\LaravelAuthentication\Services\Session\NewDeviceDetectionService;
use Vendor\LaravelAuthentication\Services\Session\SessionSecurityService;
use Vendor\LaravelAuthentication\Services\TwoFactor\TwoFactorLockoutService;
use Vendor\LaravelAuthentication\Services\TwoFactor\TwoFactorService;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;
use Vendor\LaravelAuthentication\Support\RouteConfig;
use Vendor\LaravelAuthentication\Support\SafeUserPresenter;
use Vendor\LaravelAuthentication\Support\ThrottleMessage;
use Vendor\LaravelAuthentication\Support\TwoFactorPendingToken;

class TwoFactorChallengeController extends Controller
{
    private readonly TwoFactorLockoutService $twoFactorLockout;

    public function __construct(
        private readonly TwoFactorService $twoFactorService,
        private readonly DeviceTrustService $deviceTrustService,
        private readonly NewDeviceDetectionService $newDeviceService,
        private readonly FeatureRateLimiterInterface $rateLimiter,
        private readonly SessionSecurityService $sessionSecurity,
        private readonly TokenManagerInterface $tokenService,
        private readonly AuthenticationConfig $config,
        ?TwoFactorLockoutService $twoFactorLockout = null
    ) {
        $this->twoFactorLockout = $twoFactorLockout ?? app(TwoFactorLockoutService::class);
    }

    public function show(Request $request): HttpResponse|JsonResponse|RedirectResponse
    {
        if (!$request->session()->has('auth.2fa.user_id')) {
            return redirect()->route(RouteConfig::name('login'));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message'             => (string) __('authentication::messages.two_factor_challenge_required'),
                'two_factor_required' => true,
            ]);
        }

        $viewName = $this->config->getView('two_factor_challenge', 'authentication::pages.two-factor.challenge');

        // Retrieve and remove flash mode marker
        $inputMode = (string) session()->pull('auth.2fa.input_mode', 'totp');
        if (!in_array($inputMode, ['totp', 'recovery'], true)) {
            $inputMode = 'totp';
        }

        return response()->view($viewName, [
            'brandName'    => config('authentication.ui.brand_name', config('app.name', 'Laravel')),
            'brandTagline' => config('authentication.ui.brand_tagline', 'Verifikasi 2 Langkah'),
            'allowTrust'   => $this->config->isDeviceTrustEnabled(),
            'inputMode'    => $inputMode,
        ]);
    }

    public function verify(Request $request): RedirectResponse|JsonResponse
    {
        // BP-01 FIX: user_id HANYA boleh berasal dari:
        //   - Web: session yang diset oleh AuthenticationService (server-side, tidak dapat dimanipulasi user)
        //   - API: pending_token yang merupakan opaque cache key ber-TTL pendek (diset oleh LoginController)
        $userId = null;
        $usedPendingToken = null;

        if ($request->hasSession()) {
            $userId = $request->session()->get('auth.2fa.user_id');
        }

        if ($userId === null && $request->expectsJson()) {
            // Resolusi via pending_token untuk API stateless (opaque, single-use, ber-TTL)
            $pendingToken = (string) $request->input('pending_token', '');
            if ($pendingToken !== '') {
                $userId = app(TwoFactorPendingToken::class)->resolve($pendingToken);
                $usedPendingToken = $pendingToken;
            }
        }

        if (!$userId) {
            return $request->expectsJson()
                ? response()->json(['message' => (string) __('authentication::messages.two_factor_session_invalid')], 401)
                : redirect()->route(RouteConfig::name('login'));
        }

        if ($request->has('trust_device')) {
            $request->merge(['trust_device' => $request->boolean('trust_device')]);
        }
        if ($request->has('remember')) {
            $request->merge(['remember' => $request->boolean('remember')]);
        }

        // Accept exactly one code type; keep validation strict at the trust boundary.
        $totpDigits = max(1, min(12, $this->config->getTwoFactorDigits()));
        $request->validate([
            'code'          => ['nullable', 'string', 'regex:/^\d{' . $totpDigits . '}$/'],
            'recovery_code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9 -]{4,30}[A-Za-z0-9]$/'],
            'trust_device'  => ['nullable', 'boolean'],
            'remember'      => ['nullable', 'boolean'],
        ]);

        // SECURITY: Never flash sensitive code values to old input.
        if ($request->hasSession()) {
            $request->flashExcept(['code', 'recovery_code']);
        }

        $hasTotp = $request->filled('code');
        $hasRecovery = $request->filled('recovery_code');
        if ($hasTotp === $hasRecovery) {
            throw ValidationException::withMessages([
                'code' => [(string) __('authentication::messages.invalid_two_factor_code')],
            ]);
        }

        // Determine mode from field presence
        $isRecoveryMode = $hasRecovery;
        $fieldName = $isRecoveryMode ? 'recovery_code' : 'code';
        $code = trim((string) ($request->input($fieldName, '')));

        if ($code === '') {
            $request->request->remove('code');
            $request->request->remove('recovery_code');

            throw ValidationException::withMessages([
                $fieldName => [(string) __('authentication::messages.invalid_two_factor_code')],
            ]);
        }

        $userModel = $this->config->getUserModel();
        $user      = $userModel::find($userId);

        if (!$user) {
            return $request->expectsJson()
                ? response()->json(['message' => (string) __('authentication::messages.two_factor_session_invalid')], 401)
                : redirect()->route(RouteConfig::name('login'));
        }

        $ip = \Vendor\LaravelAuthentication\Support\ClientIpResolver::resolve($request);
        $context = AuthenticationContext::fromRequest($request, $this->config->getGuard());
        $resolvedUserId = is_int($userId) || is_string($userId) ? $userId : (string) $user->getAuthIdentifier();

        if ($this->twoFactorLockout->isLocked($resolvedUserId)) {
            if ($usedPendingToken !== null) {
                app(TwoFactorPendingToken::class)->invalidateAllForUser($resolvedUserId);
            }
            if ($request->hasSession()) {
                $request->session()->forget('auth.2fa.user_id');
            }
            $request->request->remove('code');
            $request->request->remove('recovery_code');

            $seconds = $this->twoFactorLockout->availableIn($resolvedUserId, $context->clientId);
            throw ValidationException::withMessages([
                $fieldName => [ThrottleMessage::forSeconds($seconds)],
            ]);
        }

        $compositeThrottled = $this->rateLimiter->tooManyAttempts('two_factor', (string) $resolvedUserId, $ip, $context->clientId);
        $userThrottled = $this->twoFactorLockout->isRateLimited($resolvedUserId, $context->clientId);

        if ($compositeThrottled || $userThrottled) {
            $lockedNow = $this->twoFactorLockout->recordThrottledAttempt($user, $context);
            if ($lockedNow && $request->hasSession()) {
                $request->session()->forget('auth.2fa.user_id');
            } elseif ($usedPendingToken !== null && !$lockedNow) {
                app(TwoFactorPendingToken::class)->release($usedPendingToken);
            }
            $request->request->remove('code');
            $request->request->remove('recovery_code');

            $seconds = max(
                $compositeThrottled ? $this->rateLimiter->availableIn('two_factor', (string) $resolvedUserId, $ip, $context->clientId) : 0,
                $userThrottled ? $this->twoFactorLockout->availableIn($resolvedUserId, $context->clientId) : 0
            );
            throw ValidationException::withMessages([
                $fieldName => [ThrottleMessage::forSeconds(max(1, $seconds))],
            ]);
        }

        if (!$this->twoFactorService->verifyChallenge($user, $code)) {
            if ($usedPendingToken !== null) {
                app(TwoFactorPendingToken::class)->release($usedPendingToken);
            }

            $this->rateLimiter->hit('two_factor', (string) $resolvedUserId, $ip, $context->clientId);
            $lockedNow = $this->twoFactorLockout->recordFailure($user, $context);
            if ($lockedNow && $request->hasSession()) {
                $request->session()->forget('auth.2fa.user_id');
            }

            // Flash mode marker so failed attempt returns to the same input mode.
            // Remove secret fields before Laravel's exception handler flashes input.
            if ($request->hasSession()) {
                $request->session()->flash('auth.2fa.input_mode', $isRecoveryMode ? 'recovery' : 'totp');
            }
            $request->request->remove('code');
            $request->request->remove('recovery_code');

            throw ValidationException::withMessages([
                $fieldName => [(string) __('authentication::messages.invalid_two_factor_code')],
            ]);
        }

        $this->rateLimiter->clear('two_factor', (string) $resolvedUserId, $ip, $context->clientId);
        $this->twoFactorLockout->clearFailures($resolvedUserId, $context->clientId);

        // Invalidate session slot
        if ($request->hasSession()) {
            $request->session()->forget('auth.2fa.user_id');
        }

        // Invalidate API pending token immediately (single-use, anti-replay)
        if ($request->expectsJson() && !empty($usedPendingToken)) {
            app(TwoFactorPendingToken::class)->consume($usedPendingToken);
        }

        $context = AuthenticationContext::fromRequest(
            $request,
            $this->config->getGuard()
        );

        // Record device / detect new device
        $this->newDeviceService->handleLogin($user, $context);

        // Web session login
        $token = null;
        if (!$request->expectsJson() && $request->hasSession()) {
            $guard = Auth::guard($this->config->getGuard());
            if ($guard instanceof StatefulGuard) {
                $remember = (bool) ($request->session()->get('auth.2fa.remember') ?? $request->input('remember', false));
                $this->sessionSecurity->loginUser($guard, $user, $remember, $request);
            }
        } else {
            $token = $this->tokenService->createToken($user);
        }

        event(new LoginSucceeded($user, $context, 'two_factor'));

        $response = $request->expectsJson()
            ? response()->json([
                'message' => (string) __('authentication::messages.two_factor_success'),
                'token'   => $token,
                // SEC-03: Jangan kembalikan Eloquent model mentah — bocorkan hash password & kolom internal.
                'user'    => SafeUserPresenter::present($user),
            ])
            : redirect()->intended($this->config->getRedirect('two_factor', '/dashboard'));

        // BP-04 FIX: assign return value karena withCookie() bersifat immutable (mengembalikan instance baru)
        if ($request->boolean('trust_device') && $this->config->isDeviceTrustEnabled()) {
            $cookie = $this->deviceTrustService->createTrustCookie($user, $request);
            Cookie::queue($cookie);
            if (method_exists($response, 'withCookie')) {
                $response = $response->withCookie($cookie);
            }
        }

        return $response;
    }
}
