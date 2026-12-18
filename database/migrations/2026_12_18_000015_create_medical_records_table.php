<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The clinical note for one visit: a diagnosis, notes, or both.
 *
 * The row is immutable. A correction is a new row that points at the record it
 * corrects (`corrects_record_id`), so the original text never changes under
 * anyone and the history stays readable. A trigger refuses UPDATE and DELETE, and
 * another refuses a row whose doctor or patient is not the appointment's.
 *
 * Lock risk: new table. Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_records', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->char('patient_id', 36);
            $table->char('doctor_profile_id', 36);
            $table->text('diagnosis')->nullable();
            $table->text('notes')->nullable();
            $table->char('corrects_record_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();

            // One original record per appointment. A correction leaves the key
            // NULL, and MySQL lets any number of NULLs share a unique index.
            $table->char('original_appointment_key', 36)->nullable()->storedAs(
                'if(`corrects_record_id` is null, `appointment_id`, null)'
            );

            $table->unique(['provider_id', 'id'], 'medical_records_provider_id_id_unique');
            $table->unique(['provider_id', 'original_appointment_key'], 'medical_records_original_unique');
            $table->index(['provider_id', 'appointment_id'], 'medical_records_appointment_index');
            $table->index(['provider_id', 'patient_id', 'created_at'], 'medical_records_patient_index');

            $table->foreign(['provider_id', 'appointment_id'], 'medical_records_appointment_foreign')
                ->references(['provider_id', 'id'])
                ->on('appointments')
                ->restrictOnDelete();
            $table->foreign(['provider_id', 'corrects_record_id'], 'medical_records_corrects_foreign')
                ->references(['provider_id', 'id'])
                ->on('medical_records')
                ->restrictOnDelete();
            $table->foreign('patient_id', 'medical_records_patient_foreign')
                ->references('id')
                ->on('patients')
                ->restrictOnDelete();
            $table->foreign('doctor_profile_id', 'medical_records_doctor_foreign')
                ->references('id')
                ->on('doctor_profiles')
                ->restrictOnDelete();
        });

        DB::statement(
            "ALTER TABLE `medical_records` ADD CONSTRAINT `medical_records_content_chk`
             CHECK (coalesce(trim(`diagnosis`), '') <> '' OR coalesce(trim(`notes`), '') <> '')"
        );

        DB::statement(
            "create trigger medical_records_match_appointment before insert on medical_records
             for each row
             begin
                 declare v_doctor char(36);
                 declare v_patient char(36);
                 declare v_appointment char(36);

                 select doctor_profile_id, patient_id into v_doctor, v_patient
                   from appointments
                  where provider_id = new.provider_id and id = new.appointment_id;

                 if v_doctor is null then
                     signal sqlstate '45000'
                     set message_text = 'medical record needs an appointment in this provider';
                 end if;

                 if new.doctor_profile_id <> v_doctor then
                     signal sqlstate '45000'
                     set message_text = 'medical record must be written by the appointment doctor';
                 end if;

                 if new.patient_id <> v_patient then
                     signal sqlstate '45000'
                     set message_text = 'medical record must belong to the appointment patient';
                 end if;

                 if new.corrects_record_id is not null then
                     select appointment_id into v_appointment
                       from medical_records
                      where provider_id = new.provider_id and id = new.corrects_record_id;

                     if v_appointment is null or v_appointment <> new.appointment_id then
                         signal sqlstate '45000'
                         set message_text = 'a correction must correct a record of the same appointment';
                     end if;
                 end if;
             end"
        );

        foreach (['update', 'delete'] as $operation) {
            DB::statement(
                "create trigger medical_records_no_{$operation} before {$operation} on medical_records
                 for each row signal sqlstate '45000'
                 set message_text = 'medical_records is append-only'"
            );
        }
    }

    public function down(): void
    {
        foreach (['update', 'delete'] as $operation) {
            DB::statement("drop trigger if exists medical_records_no_{$operation}");
        }

        DB::statement('drop trigger if exists medical_records_match_appointment');

        Schema::dropIfExists('medical_records');
    }
};
