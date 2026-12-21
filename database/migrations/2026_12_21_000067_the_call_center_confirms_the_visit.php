<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The confirmation call: a booking is not the same thing as a confirmed visit.
 *
 * The clinic's flow has a step between booking and the visit. On the appointment's own
 * day the call centre works the list and asks the patient: still coming, cancelled, or
 * unreachable. That answer is not the visit's lifecycle - a visit is still `confirmed`
 * as a booking and becomes `checked_in` when the patient arrives - so it lives in its own
 * column, with its own four states:
 *
 *   booked        nobody has called yet (every new booking starts here)
 *   confirmed     the patient said they are coming
 *   not_confirmed the patient could not be reached or would not confirm
 *   cancelled     the booking was cancelled, and the slot went back to the platform
 *
 * Rows written before this column existed are `booked`: no call was ever recorded for
 * them, and saying otherwise would invent a call that never happened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->string('confirmation_state', 20)->default('booked')->after('status');
            $table->dateTime('confirmation_updated_at', 6)->nullable()->after('confirmation_state');
            $table->char('confirmation_updated_by_user_id', 36)->nullable()->after('confirmation_updated_at');
            $table->index(['provider_id', 'confirmation_state', 'starts_at'], 'appointments_confirmation_index');
        });

        DB::statement(
            "ALTER TABLE `appointments` ADD CONSTRAINT `appointments_confirmation_state_chk`
             CHECK (`confirmation_state` IN ('booked', 'confirmed', 'not_confirmed', 'cancelled'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `appointments` DROP CHECK `appointments_confirmation_state_chk`');

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex('appointments_confirmation_index');
            $table->dropColumn(['confirmation_state', 'confirmation_updated_at', 'confirmation_updated_by_user_id']);
        });
    }
};
