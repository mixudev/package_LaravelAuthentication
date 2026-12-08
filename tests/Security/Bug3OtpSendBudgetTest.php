<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Tests\Security;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Vendor\LaravelAuthentication\Contracts\OtpServiceInterface;
use Vendor\LaravelAuthentication\DTO\AuthenticationContext;
use Vendor\LaravelAuthentication\Enums\AuthenticationChannel;
use Vendor\LaravelAuthentication\Mail\OtpMail;
use Vendor\LaravelAuthentication\Tests\Fixtures\User;
use Vendor\LaravelAuthentication\Tests\TestCase;

/**
 * Verifies BUG-3 remediation: OTP endpoint cannot be abused as an open email
 * relay under IP + identifier rotation, while preserving generic anti-enumeration
 * responses and in-budget delivery for real accounts.
 */
final class Bug3OtpSendBudgetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        cache()->flush();

        config([
            'authentication.features.otp.enabled'    => true,
            'authentication.features.otp.send_email' => true,
            'authentication.mail.queue'              => false,
        ]);
    }

    public function test_domain_and_global_budgets_cap_dispatched_otp_emails_under_ip_rotation(): void
    {
        Mail::fake();

        config([
            'authentication.features.otp.send_budgets.domain.max'            => 3,
            'authentication.features.otp.send_budgets.domain.window_minutes' => 5,
            'authentication.features.otp.send_budgets.global.max'            => 5,
            'authentication.features.otp.send_budgets.global.window_minutes' => 5,
        ]);

        /** @var OtpServiceInterface $otp */
        $otp = app(OtpServiceInterface::class);

        // 10 distinct unregistered emails on the same domain across 10 rotating IPs
        for ($i = 0; $i < 10; $i++) {
            $ip = '198.51.100.' . ($i + 1);
            $context = new AuthenticationContext($ip, 'BotNet/1.0', AuthenticationChannel::API);
            $code = $otp->generate("target{$i}@example.org", $context);
            $this->assertSame(6, strlen($code));
        }

        Mail::assertSent(OtpMail::class, 3);

        // Sending to a second domain still respects the remaining global budget (5 - 3 = 2)
        for ($i = 0; $i < 5; $i++) {
            $ip = '203.0.113.' . ($i + 1);
            $context = new AuthenticationContext($ip, 'BotNet/1.0', AuthenticationChannel::API);
            $otp->generate("other{$i}@second-domain.test", $context);
        }

        Mail::assertSent(OtpMail::class, 5);
    }

    public function test_http_response_is_identical_when_budget_is_exhausted(): void
    {
        Mail::fake();

        config([
            'authentication.features.otp.send_budgets.domain.max'            => 1,
            'authentication.features.otp.send_budgets.domain.window_minutes' => 5,
            'authentication.features.otp.send_budgets.global.max'            => 10,
            'authentication.features.otp.send_budgets.global.window_minutes' => 5,
        ]);

        $first = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->postJson('/api/v1/auth/otp/send', ['identifier' => 'a@flood.test']);

        $second = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])
            ->postJson('/api/v1/auth/otp/send', ['identifier' => 'b@flood.test']);

        $first->assertStatus(200);
        $second->assertStatus(200);
        $this->assertSame($first->getContent(), $second->getContent());
        Mail::assertSent(OtpMail::class, 1);
    }

    public function test_existing_verified_user_within_budget_receives_exactly_one_email(): void
    {
        Mail::fake();

        $user = User::create([
            'name'     => 'Real User',
            'email'    => 'real@trusted.test',
            'password' => Hash::make('StrongPass123!'),
        ]);
        $user->markEmailAsVerified();

        $response = $this->postJson('/api/v1/auth/otp/send', ['identifier' => 'real@trusted.test']);
        $response->assertStatus(200);

        Mail::assertSent(OtpMail::class, 1);
    }
}
