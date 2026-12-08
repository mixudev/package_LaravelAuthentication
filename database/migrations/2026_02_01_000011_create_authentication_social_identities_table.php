<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;

/**
 * Create authentication_social_identities table to bind external OAuth provider
 * accounts to local users rather than trusting bare email matches.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tableName = AuthenticationConfig::tableName('social_identities', 'authentication_social_identities');

        if (!Schema::hasTable($tableName)) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                AuthenticationConfig::userIdColumn($table, 'user_id');
                $table->string('provider', 64);
                $table->string('provider_user_id', 255);
                $table->timestamps();

                $table->unique(['provider', 'provider_user_id'], 'auth_social_provider_uid_unique');
                $table->unique(['user_id', 'provider'], 'auth_social_user_provider_unique');
            });
        }
    }

    public function down(): void
    {
        $tableName = AuthenticationConfig::tableName('social_identities', 'authentication_social_identities');
        Schema::dropIfExists($tableName);
    }
};
