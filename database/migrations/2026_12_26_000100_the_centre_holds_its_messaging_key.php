<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The messaging credentials move from the deployment's environment into the centre's hands.
 *
 * A key that only exists in an environment variable is a key the manager cannot see, cannot
 * correct and cannot test: today a patient's code fails and nobody can tell whether the key
 * is wrong, the endpoint is wrong, or the provider has stopped accepting. This row is the
 * centre's own answer to that - one credential per centre, written from the console, and
 * still falling back to the environment so a deployment that never opens the screen keeps
 * working exactly as it does now.
 *
 * The secret is stored encrypted with the application key. The four characters beside it
 * are not a second copy: they are what the screen may show, so nothing has to be decrypted
 * to draw the masked value, and nothing may decrypt it to show more.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_messaging_credentials', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            // Which provider the centre's patient codes go through, by name. A second
            // gateway is a value here and a class beside the first, not a rebuild.
            $table->string('gateway', 40)->default('authevo');
            // The secret itself, encrypted with the app key. Never read by a screen.
            $table->text('api_key_ciphertext');
            // The last four characters, kept so the screen can say «••••7f3a» without
            // decrypting anything.
            $table->char('api_key_last4', 4);
            // The endpoint and the language it is told to speak. Both are on the screen
            // because a wrong endpoint fails exactly the way a wrong key does.
            $table->string('base_url', 255)->nullable();
            $table->string('language', 8)->nullable();
            $table->char('updated_by_user_id', 36)->nullable();
            $table->timestamps();

            $table->unique('provider_id', 'provider_messaging_credentials_provider_unique');
            $table->foreign('provider_id', 'provider_messaging_credentials_provider_foreign')
                ->references('id')->on('providers')->cascadeOnDelete();
            $table->foreign('updated_by_user_id', 'provider_messaging_credentials_user_foreign')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_messaging_credentials');
    }
};
