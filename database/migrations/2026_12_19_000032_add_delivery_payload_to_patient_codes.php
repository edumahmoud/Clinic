<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The message itself, kept until something outside the request has sent it.
 *
 * A code is stored as an HMAC, so it cannot be sent from the row afterwards: the
 * outbox keeps the message, encrypted, in `delivery_payload`, and the flush clears it
 * the moment the attempt has an answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_registration_intents', function (Blueprint $table): void {
            $table->text('delivery_payload')->nullable()->after('delivery_status');
        });

        Schema::table('patient_login_codes', function (Blueprint $table): void {
            $table->text('delivery_payload')->nullable()->after('delivery_status');
        });
    }

    public function down(): void
    {
        Schema::table('patient_registration_intents', function (Blueprint $table): void {
            $table->dropColumn('delivery_payload');
        });

        Schema::table('patient_login_codes', function (Blueprint $table): void {
            $table->dropColumn('delivery_payload');
        });
    }
};
