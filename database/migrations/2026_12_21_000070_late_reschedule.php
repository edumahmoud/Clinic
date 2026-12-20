<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A late reschedule is a fact the desk and the doctor read.
 *
 * A patient may move a visit at any moment. Inside the clinic's window the move still
 * goes through — a blocked move does not stop the patient, it only keeps the old slot
 * hostage — and the visit it left is marked here, next to the late cancellations.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('appointments', 'late_rescheduled_at')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dateTime('late_rescheduled_at', 6)->nullable()->after('late_cancelled_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('appointments', 'late_rescheduled_at')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('late_rescheduled_at');
        });
    }
};
