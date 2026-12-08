<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Http\Controllers;

use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Vendor\LaravelAuthentication\Contracts\AuditLoggerInterface;
use Vendor\LaravelAuthentication\DTO\AuthenticationContext;
use Vendor\LaravelAuthentication\Enums\SecurityEventType;
use Vendor\LaravelAuthentication\Events\EmailVerified;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;
use Vendor\LaravelAuthentication\Support\AuthenticationView;
use Vendor\LaravelAuthentication\Support\RouteConfig;

class EmailVerificationController extends Controller
{
    public function __construct(
        private readonly AuditLoggerInterface $auditService,
        private readonly ?AuthenticationConfig $config = null
    ) {}

    public function notice(): View|JsonResponse
    {
        // This view never shipped, so the old `view()->exists()` guard always failed
        // and GET /email/verify answered with a JSON "verify your email" message
        // instead of a page. The view now exists and the guard is gone.
        $viewName = AuthenticationView::resolve('verify_email', 'authentication::pages.auth.verify-email');

        return view($viewName);
    }

    /**
     * BP-05 FIX: Validasi bahwa {id} dan {hash} dari URL cocok dengan user yang sedang login.
     * Tanpa validasi ini, signed URL milik orang lain bisa memverifikasi email user yang berbeda.
     *
     * Catatan: Route sudah dilindungi `signed` middleware, tapi controller harus tetap memvalidasi
     * bahwa URL tersebut memang ditujukan untuk user yang sedang terautentikasi (bukan user lain).
     */
    public function verify(Request $request, string $id, string $hash): RedirectResponse|JsonResponse
    {
        $authUser = $request->user();

        if ($authUser !== null && (string) $authUser->getKey() !== $id) {
            abort(403, (string) __('authentication::messages.email_verification_forbidden'));
        }

        $user = $authUser;
        if ($user === null) {
            $config = $this->config ?? app(AuthenticationConfig::class);
            $userModelClass = $config->getUserModel();
            $user = $userModelClass::find($id);
        }

        if (!$user instanceof Model || !$user instanceof Authenticatable) {
            abort(403, (string) __('authentication::messages.email_verification_invalid'));
        }

        $email = $user instanceof MustVerifyEmail
            ? (string) ($user->getEmailForVerification() ?? '')
            : (string) ($user->getAttribute('email') ?? '');

        if ($email === '' || !hash_equals(sha1($email), $hash)) {
            abort(403, (string) __('authentication::messages.email_verification_invalid'));
        }

        $alreadyVerified = $user instanceof MustVerifyEmail
            ? $user->hasVerifiedEmail()
            : $user->getAttribute('email_verified_at') !== null;

        if ($alreadyVerified) {
            return $request->expectsJson()
                ? response()->json(['message' => (string) __('authentication::messages.email_already_verified')])
                : redirect()->intended($authUser ? '/dashboard?verified=1' : route(RouteConfig::name('login')));
        }

        $marked = $user instanceof MustVerifyEmail
            ? $user->markEmailAsVerified()
            : $user->forceFill(['email_verified_at' => now()])->save();

        if ($marked) {
            if ($user instanceof MustVerifyEmail) {
                event(new Verified($user));
            }
            event(new EmailVerified($user, AuthenticationContext::fromRequest($request)));

            $this->auditService->logEvent(
                SecurityEventType::EMAIL_VERIFIED,
                (string) $user->getAuthIdentifier(),
                AuthenticationContext::fromRequest($request)
            );
        }

        return $request->expectsJson()
            ? response()->json(['message' => (string) __('authentication::messages.email_verified')])
            : redirect()->intended($authUser ? '/dashboard?verified=1' : route(RouteConfig::name('login')))
                ->with('status', (string) __('authentication::messages.email_verified'));
    }

    public function resend(Request $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();

        if ($user !== null && $user->hasVerifiedEmail()) {
            return $request->expectsJson()
                ? response()->json(['message' => (string) __('authentication::messages.email_already_verified')])
                : redirect()->intended('/dashboard');
        }

        if ($user !== null) {
            $user->sendEmailVerificationNotification();
        }

        return $request->expectsJson()
            ? response()->json(['message' => (string) __('authentication::messages.verification_link_sent')])
            : back()->with('status', (string) __('authentication::messages.verification_link_sent'));
    }
}
