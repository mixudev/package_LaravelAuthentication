<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Vendor\LaravelAuthentication\Support\AuthenticationConfig;

/**
 * Add scope, reason, and escalation_count columns to authentication_account_lockouts
 * so login lockouts and two_factor lockouts coexist independently per user.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tableName = AuthenticationConfig::tableName('lockouts', 'authentication_account_lockouts');

        if (!Schema::hasTable($tableName)) {
            return;
        }

        if (!Schema::hasColumn($tableName, 'scope')) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('scope', 32)->default('login')->after('user_identifier');
                $table->string('reason', 255)->nullable()->after('last_failure_at');
                $table->unsignedInteger('escalation_count')->default(0)->after('reason');
            });

            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropUnique('auth_lockouts_user_unique');
                $table->unique(['user_identifier', 'scope'], 'auth_lockouts_user_scope_unique');
                $table->index('scope', 'auth_lockouts_scope_index');
            });
        }
    }

    public function down(): void
    {
        $tableName = AuthenticationConfig::tableName('lockouts', 'authentication_account_lockouts');

        if (!Schema::hasTable($tableName) || !Schema::hasColumn($tableName, 'scope')) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table): void {
            $table->dropIndex('auth_lockouts_scope_index');
            $table->dropUnique('auth_lockouts_user_scope_unique');
            $table->unique('user_identifier', 'auth_lockouts_user_unique');
            $table->dropColumn(['scope', 'reason', 'escalation_count']);
        });
    }
};
