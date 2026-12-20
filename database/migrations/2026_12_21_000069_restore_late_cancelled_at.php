<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A late cancellation is a fact the desk and the doctor read.
 *
 * A patient may cancel at any time. Inside the clinic's window the visit is cancelled
 * and marked late, and PatientNoShows counts those marks next to the no-shows, so the
 * column has to exist. It was dropped while the rule read "refused", and three paths
 * still write or read it: without it the desk, the doctor panel and a patient's own
 * cancellation all fail.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('appointments', 'late_cancelled_at')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dateTime('late_cancelled_at', 6)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('appointments', 'late_cancelled_at')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('late_cancelled_at');
        });
    }
};
