<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The late-cancellation column goes.
 *
 * A cancellation inside the window is refused, so no visit can be marked late and a
 * column nothing can write is a column that will drift. Guarded, because a database that
 * never ran the earlier migration must still migrate cleanly.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('appointments', 'late_cancelled_at')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('late_cancelled_at');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('appointments', 'late_cancelled_at')) {
            return;
        }

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dateTime('late_cancelled_at', 6)->nullable();
        });
    }
};
