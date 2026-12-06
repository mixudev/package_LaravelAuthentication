<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Tests\Security;

use Vendor\LaravelAuthentication\Tests\TestCase;

/**
 * Red-team / hardening test: security headers on package auth routes.
 *
 * Fix motivation: EnsureSessionSecurity middleware existed but was NEVER
 * registered (dead code) — no alias, no route attachment. Header-bypass
 * test: halaman auth harus selalu kirim X-Content-Type-Options/nosniff,
 * X-Frame-Options/SAMEORIGIN, Referrer-Policy.
 */
class SecurityHeadersTest extends TestCase
{
    public function test_login_page_sends_security_headers(): void
    {
        $response = $this->get(route('authentication.login'));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_register_page_sends_security_headers(): void
    {
        $response = $this->get(route('authentication.register'));

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_api_login_route_sends_security_headers(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'identifier' => 'nonexistent@example.com',
            'password'   => 'wrong',
        ]);

        // 422 (validation) atau 401 (credentials) — yang penting headers tetap ada.
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_header_values_come_from_config(): void
    {
        config([
            'authentication.security.headers.frame_options'    => 'DENY',
            'authentication.security.headers.referrer_policy'  => 'same-origin',
            'authentication.security.headers.content_security_policy' => "default-src 'self'; frame-ancestors 'none'",
        ]);

        $response = $this->get(route('authentication.login'));

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'same-origin');
        $response->assertHeader('Content-Security-Policy', "default-src 'self'; frame-ancestors 'none'");
    }

    public function test_null_header_value_suppresses_the_header(): void
    {
        config([
            'authentication.security.headers.frame_options' => null,
            'authentication.security.headers.referrer_policy' => '',
        ]);

        $response = $this->get(route('authentication.login'));

        $response->assertOk();
        $response->assertHeaderMissing('X-Frame-Options');
        $response->assertHeaderMissing('Referrer-Policy');
        // Other headers must still be sent.
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_all_headers_can_be_disabled(): void
    {
        config(['authentication.security.headers.enabled' => false]);

        $response = $this->get(route('authentication.login'));

        $response->assertOk();
        $response->assertHeaderMissing('X-Content-Type-Options');
        $response->assertHeaderMissing('X-Frame-Options');
        $response->assertHeaderMissing('Referrer-Policy');
    }

    public function test_hsts_is_sent_only_over_https_when_enabled(): void
    {
        config([
            'authentication.security.headers.hsts.enabled'            => true,
            'authentication.security.headers.hsts.max_age'            => 600,
            'authentication.security.headers.hsts.include_subdomains' => true,
            'authentication.security.headers.hsts.preload'            => true,
        ]);

        $this->get(route('authentication.login'))->assertHeaderMissing('Strict-Transport-Security');

        $secure = $this->get('https://localhost/login');

        $secure->assertOk();
        $secure->assertHeader('Strict-Transport-Security', 'max-age=600; includeSubDomains; preload');
    }

    public function test_hsts_is_absent_by_default(): void
    {
        $secure = $this->get('https://localhost/login');

        $secure->assertOk();
        $secure->assertHeaderMissing('Strict-Transport-Security');
    }
}