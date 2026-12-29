<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A follow-up is the day a doctor asks the patient to come back, and nothing more.
 *
 * It is not an appointment: it has no time, no price and no slot, and it does not
 * hold the doctor's calendar. The doctor picks the day; the desk, the phone line,
 * the manager or the patient turns that day into a real booking, and only then does
 * an appointment exist. Keeping the two apart is what lets a visit ask for a
 * follow-up without a booking grant, and lets the booking screens show what the
 * doctor asked for without pretending it is already booked.
 *
 * `appointment_id` is the visit the follow-up came from and is required: a
 * follow-up is a visit's conclusion, and every visit in the product is an
 * appointment row. `booked_appointment_id` is filled when somebody books it, and
 * stays null while it is still pending - a follow-up nobody booked stays visible
 * rather than disappearing.
 *
 * The state machine is the call centre's queue: pending (the doctor asked, nobody
 * has called yet) -> contacted (somebody spoke to the patient, the day may still
 * move) -> booked (it became an appointment, named in booked_appointment_id), and
 * cancelled from any of them. Each step keeps who did it and when, because the
 * queue is worked by reception, the call centre and the manager alike and the
 * record has to say who said what. A cancellation also keeps the reason the
 * person gave - «تمام الالغاء بسبب» - nullable in the table because only a
 * cancelled row has one, and required by the API when cancelling.
 *
 * One follow-up per visit: the unique index makes a second request on the same
 * visit a refusal rather than a duplicate the desk has to choose between.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('patient_id', 36);
            $table->char('appointment_id', 36);
            $table->char('doctor_profile_id', 36);
            $table->char('requested_by_user_id', 36);
            $table->date('due_on');
            $table->string('note', 500)->nullable();
            $table->string('state', 16)->default('pending');
            $table->char('booked_appointment_id', 36)->nullable();
            $table->dateTime('booked_at', 6)->nullable();
            $table->char('booked_by_user_id', 36)->nullable();
            $table->dateTime('contacted_at', 6)->nullable();
            $table->char('contacted_by_user_id', 36)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->char('cancelled_by_user_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('appointment_id', 'follow_ups_appointment_unique');
            $table->index(['provider_id', 'state', 'due_on'], 'follow_ups_pending_idx');
            $table->index(['provider_id', 'patient_id', 'created_at'], 'follow_ups_patient_idx');
            $table->index('booked_appointment_id', 'follow_ups_booked_idx');
            $table->index(['provider_id', 'patient_id', 'state'], 'follow_ups_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
    }
};
