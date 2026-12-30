<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A visit can be confirmed without anybody ringing the patient.
 *
 * The call centre's answer is «مؤكد هاتفيًا», and it is true of a call that happened. The
 * desk at the door has the same answer to give - the patient is standing there - and until
 * now the only way to record it was the phone state, so the record claimed a call nobody
 * made. This adds the state that says what actually happened.
 *
 * The column already refuses any value outside its four, so the check constraint is
 * replaced rather than the column widened: 'confirmed_in_person' is 19 characters and the
 * column holds 20.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE `appointments` DROP CHECK `appointments_confirmation_state_chk`');

        DB::statement(
            "ALTER TABLE `appointments` ADD CONSTRAINT `appointments_confirmation_state_chk`
             CHECK (`confirmation_state` IN ('booked', 'confirmed', 'not_confirmed', 'cancelled', 'confirmed_in_person'))"
        );
    }

    public function down(): void
    {
        DB::table('appointments')
            ->where('confirmation_state', 'confirmed_in_person')
            ->update(['confirmation_state' => 'booked']);

        DB::statement('ALTER TABLE `appointments` DROP CHECK `appointments_confirmation_state_chk`');

        DB::statement(
            "ALTER TABLE `appointments` ADD CONSTRAINT `appointments_confirmation_state_chk`
             CHECK (`confirmation_state` IN ('booked', 'confirmed', 'not_confirmed', 'cancelled'))"
        );
    }
};
