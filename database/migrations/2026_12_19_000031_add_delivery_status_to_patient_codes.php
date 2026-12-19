<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What happened to the message that carries the code.
 *
 * The delivery leaves the request after the response has gone out, because the
 * provider takes seconds and a patient on a phone will not wait: the row says
 * `pending` until the attempt has an answer, then `sent` or `failed`. A failure is
 * recorded here and in the log instead of disappearing with the request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_registration_intents', function (Blueprint $table): void {
            $table->string('delivery_status', 20)->nullable()->after('attempts');
        });

        Schema::table('patient_login_codes', function (Blueprint $table): void {
            $table->string('delivery_status', 20)->nullable()->after('attempts');
        });
    }

    public function down(): void
    {
        Schema::table('patient_registration_intents', function (Blueprint $table): void {
            $table->dropColumn('delivery_status');
        });

        Schema::table('patient_login_codes', function (Blueprint $table): void {
            $table->dropColumn('delivery_status');
        });
    }
};
