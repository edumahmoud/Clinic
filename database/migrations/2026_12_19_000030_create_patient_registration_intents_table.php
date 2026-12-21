<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An account waiting for its number to prove itself.
 *
 * Registration is two steps: the number asks for a code, and the code creates the
 * account. Between them the name and the password hash wait here, for as long as the
 * code lives. Nothing reaches users or patients until the code comes back, so a
 * mistyped number - or somebody else's - never becomes an account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_registration_intents', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->string('phone', 20);
            $table->string('name', 255);
            $table->string('password_hash', 255);
            $table->char('code_hash', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('expires_at', 6);
            $table->dateTime('consumed_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();

            $table->index(['phone', 'consumed_at'], 'patient_registration_intents_phone_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_registration_intents');
    }
};
