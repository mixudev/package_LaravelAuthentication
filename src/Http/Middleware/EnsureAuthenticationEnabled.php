<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;

/**
 * Rejects package route requests when the master `authentication.enabled` switch is false.
 */
final class EnsureAuthenticationEnabled
{
    public function __construct(
        private readonly AuthenticationConfig $config
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->config->isEnabled()) {
            $message = (string) __('authentication::messages.auth_disabled_runtime');

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                ], 403);
            }

            abort(404, $message);
        }

        return $next($request);
    }
}
