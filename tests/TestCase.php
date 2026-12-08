<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Vendor\LaravelAuthentication\Providers\AuthenticationServiceProvider;
use Vendor\LaravelAuthentication\Tests\Fixtures\User;

abstract class TestCase extends OrchestraTestCase
{
    /**
     * Compatibility shim for Orchestra Testbench versions referencing static::$latestResponse.
     *
     * @var mixed
     */
    public static $latestResponse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDatabase();
    }

    protected function getPackageProviders($app): array
    {
        return [
            AuthenticationServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        // Setup default database to use sqlite :memory:
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);

        $app['config']->set('auth.defaults.guard', 'web');
        $app['config']->set('auth.providers.users.model', User::class);

        $app['config']->set('authentication.user_model', User::class);
        $app['config']->set('authentication.login.default_strategy', 'username_or_email');
        $app['config']->set('authentication.security.rate_limit.enabled', true);
        $app['config']->set('authentication.security.rate_limit.max_attempts', 5);
        $app['config']->set('authentication.security.rate_limit.decay_minutes', 1);
        $app['config']->set('authentication.security.account_lockout.enabled', true);
        $app['config']->set('authentication.security.account_lockout.max_failed_attempts', 5);
        $app['config']->set('authentication.security.account_lockout.lockout_duration_mins', 15);
        $app['config']->set('authentication.password.history.enabled', true);
        $app['config']->set('authentication.audit.enabled', true);
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $app['config']->set('app.cipher', 'AES-256-CBC');
        $app['config']->set('authentication.routes.api.enabled', true);
        $app['config']->set('authentication.routes.api.auth_middleware', ['auth']);
        // Keep legacy route assertions isolated from production's configurable default.
        $app['config']->set('authentication.routes.web.route_name_prefix', 'authentication.');
        $app['config']->set('mail.mailer', 'array');
        $app['config']->set('mail.default', 'array');
    }

    protected function setUpDatabase(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('username')->unique()->nullable();
            $table->string('email')->unique()->nullable();
            $table->string('employee_id')->unique()->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Generate an EC P-256 key pair for WebAuthn tests, falling back to an
     * explicit temporary OpenSSL config when Windows PHP lacks OPENSSL_CONF.
     */
    protected function generateEcKeyPair(): \OpenSSLAsymmetricKey
    {
        $options = [
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];

        $key = @openssl_pkey_new($options);
        if ($key !== false) {
            return $key;
        }

        while (openssl_error_string() !== false) {
            // Drain stale OpenSSL error queue entries from missing default config.
        }

        $tmpConfig = tempnam(sys_get_temp_dir(), 'auth_openssl_');
        if ($tmpConfig !== false) {
            try {
                file_put_contents($tmpConfig, '');
                $key = @openssl_pkey_new($options + ['config' => $tmpConfig]);
                while (openssl_error_string() !== false) {
                }
            } finally {
                @unlink($tmpConfig);
            }
        }

        $this->assertNotFalse(
            $key,
            'OpenSSL EC key generation is required for passkey verification tests. Check OPENSSL_CONF and the OpenSSL installation.'
        );

        return $key;
    }
}
