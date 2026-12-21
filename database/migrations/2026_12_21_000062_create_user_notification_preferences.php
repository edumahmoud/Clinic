<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What one account wants to be told, per event and per channel.
 *
 * One row per account, category and channel: the account's own setting, never the
 * centre's, so there is no provider column here and no route can reach another
 * account's rows. Only the channels that exist today are allowed - in-app and push -
 * because offering email or SMS before they are built would be a promise the product
 * does not keep. A row that is absent means the default, so the table stays small
 * until someone actually changes something.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notification_preferences', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('user_id', 36);
            $table->string('category', 40);
            $table->string('channel', 20);
            $table->boolean('enabled')->default(true);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['user_id', 'category', 'channel'], 'user_notification_preference_unique');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_notification_preferences');
    }
};
