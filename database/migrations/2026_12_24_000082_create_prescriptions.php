<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The prescription a visit produces.
 *
 * A script is many lines, so the lines are their own table: a JSON blob cannot be
 * queried by drug, printed line by line, or counted. The script itself is written once
 * and amended by appending, exactly like the clinical note - `corrects_prescription_id`
 * points at the one it replaces and the original is never edited in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prescriptions', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->char('patient_id', 36);
            $table->char('doctor_profile_id', 36);
            // Anything the doctor says about the script as a whole: "complete the course",
            // "review in two weeks". The lines carry the medicines.
            $table->text('instructions')->nullable();
            $table->char('corrects_prescription_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['provider_id', 'appointment_id'], 'prescriptions_appointment_index');
            $table->index(['provider_id', 'patient_id'], 'prescriptions_patient_index');

            $table->foreign('provider_id', 'prescriptions_provider_fk')
                ->references('id')->on('providers')->restrictOnDelete();
            $table->foreign('appointment_id', 'prescriptions_appointment_fk')
                ->references('id')->on('appointments')->restrictOnDelete();
            $table->foreign('patient_id', 'prescriptions_patient_fk')
                ->references('id')->on('patients')->restrictOnDelete();
            $table->foreign('doctor_profile_id', 'prescriptions_doctor_fk')
                ->references('id')->on('doctor_profiles')->restrictOnDelete();
            $table->foreign('corrects_prescription_id', 'prescriptions_corrects_fk')
                ->references('id')->on('prescriptions')->restrictOnDelete();
        });

        Schema::create('prescription_lines', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('prescription_id', 36);
            // The doctor's own order, not the order the rows happen to come back in.
            $table->unsignedSmallInteger('position');
            $table->string('drug_name', 200);
            $table->string('dose', 120)->nullable();
            $table->string('frequency', 120)->nullable();
            $table->string('duration', 120)->nullable();
            $table->string('quantity', 120)->nullable();
            // Oral, IV, topical: a script without it is ambiguous for anything but tablets.
            $table->string('route', 60)->nullable();
            $table->string('instructions', 255)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['prescription_id', 'position'], 'prescription_lines_position_index');

            $table->foreign('prescription_id', 'prescription_lines_prescription_fk')
                ->references('id')->on('prescriptions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_lines');
        Schema::dropIfExists('prescriptions');
    }
};
