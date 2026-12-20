<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A visit cancelled inside the clinic's window is a late cancellation, and it is recorded
 * as one.
 *
 * Blocking the patient does not save the slot: they simply stop coming and the clinic
 * learns nothing. Recording it lets the slot be re-offered and lets the desk see the
 * pattern next to the no-shows, which is the number it decides on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dateTime('late_cancelled_at', 6)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('late_cancelled_at');
        });
    }
};
