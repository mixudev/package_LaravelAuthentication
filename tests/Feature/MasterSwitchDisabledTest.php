<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Tests\Feature;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Vendor\LaravelAuthentication\Providers\AuthenticationServiceProvider;
use Vendor\LaravelAuthentication\Tests\Fixtures\User;
use Vendor\LaravelAuthentication\Tests\TestCase;

class MasterSwitchDisabledTest extends TestCase
{
    public function test_route_files_register_zero_routes_and_allow_host_auth_without_conflict_when_disabled(): void
    {
        config(['authentication.enabled' => false]);

        $freshRouter = new \Illuminate\Routing\Router(app('events'), app());
        app()->instance('router', $freshRouter);
        Route::swap($freshRouter);

        require __DIR__ . '/../../routes/web.php';
        require __DIR__ . '/../../routes/api.php';

        $this->assertCount(0, $freshRouter->getRoutes());

        // Host application defines its own auth routes with identical paths & names without conflict
        Route::get('/login', fn () => response('host login', 200))->name('login');
        Route::get('/register', fn () => response('host register', 200))->name('register');
        Route::post('/api/v1/auth/login', fn () => response()->json(['source' => 'host'], 200));

        $this->get('/login')->assertStatus(200)->assertSee('host login');
        $this->get('/register')->assertStatus(200)->assertSee('host register');
        $this->postJson('/api/v1/auth/login')->assertStatus(200)->assertJson(['source' => 'host']);
    }

    public function test_provider_boot_performs_pure_shutdown_when_disabled(): void
    {
        config([
            'authentication.enabled'                  => false,
            'authentication.listeners.default_audit_enabled' => true,
            'session.cookie_secure'                   => null,
            'session.cookie_http_only'                => null,
            'session.cookie_samesite'                 => null,
        ]);

        ResetPassword::$createUrlCallback = null;
        VerifyEmail::$createUrlCallback = null;

        $freshRouter = new \Illuminate\Routing\Router(app('events'), app());
        app()->instance('router', $freshRouter);
        Route::swap($freshRouter);

        (new AuthenticationServiceProvider(app()))->boot();

        $this->assertCount(0, $freshRouter->getRoutes());
        $this->assertNull(config('session.cookie_secure'));
        $this->assertNull(config('session.cookie_http_only'));
        $this->assertNull(config('session.cookie_samesite'));
        $this->assertNull(ResetPassword::$createUrlCallback);
        $this->assertNull(VerifyEmail::$createUrlCallback);
    }

    public function test_cached_or_runtime_disabled_routes_fail_closed(): void
    {
        config(['authentication.enabled' => false]);

        $this->get('/login')->assertStatus(404);
        $this->post('/login', [
            'identifier' => 'nobody@example.com',
            'password'   => 'Secret123!',
        ])->assertStatus(404);

        $this->postJson('/api/v1/auth/login', [
            'identifier' => 'nobody@example.com',
            'password'   => 'Secret123!',
        ])->assertStatus(403);
    }

    public function test_custom_guard_middleware_rejects_requests_even_for_authenticated_users_when_disabled(): void
    {
        $user = User::create([
            'name'     => 'Active User',
            'username' => 'activeuser',
            'email'    => 'active@example.com',
            'password' => Hash::make('ValidPassword1!'),
        ]);

        Route::middleware(['web', 'authentication.guard'])
            ->get('/_test/guarded', fn () => response('allowed'));

        $this->actingAs($user)->get('/_test/guarded')->assertStatus(200);

        config(['authentication.enabled' => false]);

        $this->actingAs($user)->get('/_test/guarded')->assertStatus(403);
        $this->actingAs($user)->getJson('/_test/guarded')->assertStatus(403);
    }
}
