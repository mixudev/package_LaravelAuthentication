<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Vendor\LaravelAuthentication\Support\RouteConfig;

/**
 * Middleware dynamically enforcing a package-configured or passed guard parameter.
 */
class AuthenticateWithCustomGuard
{
    public function __construct(
        private readonly AuthFactory $auth
    ) {}

    public function handle(Request $request, Closure $next, ?string $guard = null): Response
    {
        if (! (bool) config('authentication.enabled', true)) {
            $message = (string) __('authentication::messages.auth_disabled_runtime');

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            abort(403, $message);
        }

        $resolvedGuard = $guard ?? (string) config('authentication.guard', 'web');

        if (!$this->auth->guard($resolvedGuard)->check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => (string) __('authentication::messages.unauthenticated')], 401);
            }

            return redirect()->guest(route(RouteConfig::name('login')));
        }

        return $next($request);
    }
}
