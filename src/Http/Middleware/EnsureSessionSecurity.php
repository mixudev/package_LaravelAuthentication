<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware ensuring HTTP sessions have secure cookie flags,
 * defense against MIME confusion, and standard security headers.
 *
 * Header values are configurable via `authentication.security.headers`.
 * A null or empty config value suppresses that header, which lets a host
 * send its own value from a global middleware instead.
 */
class EnsureSessionSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $prefix = 'authentication.security.headers';

        if (! (bool) config($prefix . '.enabled', true)) {
            return $response;
        }

        $headers = [
            'X-Content-Type-Options' => config($prefix . '.content_type_options', 'nosniff'),
            'X-Frame-Options'        => config($prefix . '.frame_options', 'SAMEORIGIN'),
            // MEDIUM-10 FIX: 'no-referrer' ensures password reset tokens and other
            // sensitive URL params are never sent to external sites on link click.
            'Referrer-Policy'        => config($prefix . '.referrer_policy', 'no-referrer'),
        ];

        foreach ($headers as $name => $value) {
            if (is_string($value) && trim($value) !== '') {
                $response->headers->set($name, $value);
            }
        }

        // HSTS is only meaningful over HTTPS: sending it on plain HTTP is ignored
        // by browsers and would make local/staging setups impossible to downgrade.
        if ((bool) config($prefix . '.hsts.enabled', false) && $request->isSecure()) {
            $hsts = 'max-age=' . max(0, (int) config($prefix . '.hsts.max_age', 31536000));

            if ((bool) config($prefix . '.hsts.include_subdomains', true)) {
                $hsts .= '; includeSubDomains';
            }

            if ((bool) config($prefix . '.hsts.preload', false)) {
                $hsts .= '; preload';
            }

            $response->headers->set('Strict-Transport-Security', $hsts);
        }

        $csp = config($prefix . '.content_security_policy');

        if (is_string($csp) && trim($csp) !== '') {
            $response->headers->set('Content-Security-Policy', $csp);
        }

        return $response;
    }
}
