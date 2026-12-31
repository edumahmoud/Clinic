<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who is ringing this patient back.
 *
 * A follow-up is worked in the same queue a booking is, by the same people, so it needs
 * the same owner: one employee takes the row, rings the patient, and books the visit with
 * them on the call. Without an owner two employees ring the same patient and the second
 * one finds out from the patient.
 *
 * Additive and reversible: every existing row is simply unclaimed, which is what an
 * unclaimed row means - it is in the pool for whoever picks it up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_ups', function (Blueprint $table): void {
            $table->char('claimed_by_user_id', 36)->nullable()->after('contacted_at');
            $table->dateTime('claimed_at', 6)->nullable()->after('claimed_by_user_id');
            $table->index(['provider_id', 'claimed_by_user_id', 'due_on'], 'follow_ups_claimed_index');
        });
    }

    public function down(): void
    {
        Schema::table('follow_ups', function (Blueprint $table): void {
            $table->dropIndex('follow_ups_claimed_index');
            $table->dropColumn(['claimed_by_user_id', 'claimed_at']);
        });
    }
};
