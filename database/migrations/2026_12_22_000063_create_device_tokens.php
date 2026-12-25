<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The phones a person's push notifications can reach.
 *
 * One row per device token, not per person: the same account is often signed in on a
 * replaced phone and the old token keeps answering for weeks. The token is the unique
 * key, and a token that signs in as somebody else moves to them - a shared phone belongs
 * to whoever is signed in on it now, and leaving the old owner's row would push one
 * patient's appointments to another.
 *
 * The token is not a secret the API ever reads back: nothing selects it except the
 * sender, and no route returns it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->string('token', 512);
            $table->string('platform', 20)->default('android');
            $table->dateTime('last_seen_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('token', 'device_tokens_token_unique');
            $table->index(['user_id', 'last_seen_at'], 'device_tokens_user_index');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
