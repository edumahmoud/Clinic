<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-level grants, separate from provider tenancy.
 *
 * The authorization matrix has a Platform Admin actor who is not a member of any
 * clinic; that authority belongs to the account, not to a provider. One table with
 * one role keeps the change small and the trail explicit.
 *
 * Lock risk: new table. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_role_assignments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->string('role', 40);
            $table->string('status', 20)->default('active');
            $table->dateTime('starts_at', 6)->nullable();
            $table->dateTime('ends_at', 6)->nullable();
            $table->char('granted_by_user_id', 36)->nullable();
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['user_id', 'role'], 'platform_role_user_role_unique');
            $table->foreign('user_id', 'platform_role_user_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
            $table->foreign('granted_by_user_id', 'platform_role_granted_by_foreign')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        DB::statement(
            "ALTER TABLE `platform_role_assignments` ADD CONSTRAINT `platform_role_role_chk`
             CHECK (`role` IN ('platform_admin'))"
        );
        DB::statement(
            "ALTER TABLE `platform_role_assignments` ADD CONSTRAINT `platform_role_status_chk`
             CHECK (`status` IN ('active', 'suspended', 'revoked'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_role_assignments');
    }
};
