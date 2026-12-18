<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sanctum tokens for the Flutter client. The web client uses the `sessions`
 * table instead; both paths authenticate the same `users` rows.
 *
 * Sanctum's stock migration uses a big-integer morph, but this application uses
 * CHAR(36) UUID identifiers, so the morphable key is a string column of the same
 * width as `users.id`. Using the stock definition would silently store a token
 * against a numeric key that no user row has.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('tokenable_type', 191);
            $table->char('tokenable_id', 36);
            $table->string('name', 191);
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->dateTime('last_used_at', 6)->nullable();
            $table->dateTime('expires_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['tokenable_type', 'tokenable_id'], 'personal_access_tokens_tokenable_index');
            $table->index('expires_at', 'personal_access_tokens_expires_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }
};
