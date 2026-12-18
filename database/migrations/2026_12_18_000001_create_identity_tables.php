<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Identity: users, password resets and database sessions.
 *
 * MySQL 8.4 / InnoDB only. Identifiers are application-generated UUIDs stored
 * as CHAR(36); every timestamp is DATETIME(6) holding UTC.
 *
 * Lock risk: new tables, no existing rows, no metadata lock contention.
 * Forward fix: additive only. A rename or column drop follows
 * expand -> backfill -> validate -> contract across separate releases.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('name', 255);
            $table->string('email', 254)->nullable();
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->string('phone', 20)->nullable();
            $table->dateTime('phone_verified_at', 6)->nullable();
            $table->string('password', 255)->nullable();
            $table->string('account_status', 20)->default('pending');
            $table->dateTime('last_authenticated_at', 6)->nullable();
            $table->rememberToken();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('email', 'users_email_unique');
            $table->unique('phone', 'users_phone_unique');
            $table->index('account_status', 'users_account_status_index');
        });

        // Login identifiers are stored already normalised; the database refuses
        // anything that is not lower-case so two rows can never differ by case.
        DB::statement(
            'ALTER TABLE `users` ADD CONSTRAINT `users_email_normalised_chk`
             CHECK (`email` IS NULL OR CAST(`email` AS BINARY) = CAST(LOWER(`email`) AS BINARY))'
        );
        DB::statement(
            "ALTER TABLE `users` ADD CONSTRAINT `users_phone_shape_chk`
             CHECK (`phone` IS NULL OR (LEFT(`phone`, 1) = '+' AND CHAR_LENGTH(`phone`) BETWEEN 8 AND 16))"
        );
        DB::statement(
            "ALTER TABLE `users` ADD CONSTRAINT `users_account_status_chk`
             CHECK (`account_status` IN ('pending', 'active', 'suspended', 'closed'))"
        );

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email', 254)->primary();
            $table->string('token', 255);
            $table->dateTime('created_at', 6)->nullable();
        });

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id', 255)->primary();
            $table->char('user_id', 36)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index('sessions_last_activity_index');

            $table->index('user_id', 'sessions_user_id_index');
            $table->foreign('user_id', 'sessions_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
