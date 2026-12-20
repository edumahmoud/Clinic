<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The patient's date of birth, and the same field on the registration intent so the
 * answer given at sign-up survives the wait for the code.
 *
 * Only the date is stored. Age is derived wherever it is shown, so nobody has to sweep
 * the table on a birthday.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->date('birthdate')->nullable()->after('display_name');
        });

        Schema::table('patient_registration_intents', function (Blueprint $table): void {
            $table->date('birthdate')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table): void {
            $table->dropColumn('birthdate');
        });

        Schema::table('patient_registration_intents', function (Blueprint $table): void {
            $table->dropColumn('birthdate');
        });
    }
};
