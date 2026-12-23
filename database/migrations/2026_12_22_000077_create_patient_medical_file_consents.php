<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Patient-granted, doctor- and provider-scoped access to the longitudinal file.
 * Revocation closes a grant without deleting the evidence that it existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_medical_file_consents', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('patient_id', 36);
            $table->char('provider_id', 36);
            $table->char('doctor_profile_id', 36);
            $table->char('doctor_user_id', 36);
            $table->char('granted_by_user_id', 36);
            $table->string('purpose', 120);
            $table->dateTime('granted_at', 6);
            $table->dateTime('revoked_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(
                ['patient_id', 'provider_id', 'doctor_profile_id', 'revoked_at'],
                'patient_medical_consents_scope_idx'
            );
            $table->index(
                ['provider_id', 'doctor_user_id', 'revoked_at'],
                'patient_medical_consents_doctor_idx'
            );
            $table->foreign('patient_id', 'patient_medical_consents_patient_fk')
                ->references('id')->on('patients')->restrictOnDelete();
            $table->foreign('provider_id', 'patient_medical_consents_provider_fk')
                ->references('id')->on('providers')->restrictOnDelete();
            $table->foreign('doctor_profile_id', 'patient_medical_consents_doctor_fk')
                ->references('id')->on('doctor_profiles')->restrictOnDelete();
            $table->foreign('doctor_user_id', 'patient_medical_consents_doctor_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign('granted_by_user_id', 'patient_medical_consents_grantor_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('patient_medical_file_access_log', function (Blueprint $table): void {
            $table->string('purpose', 120)->nullable();
            $table->string('result', 12)->default('allowed');
        });

        Schema::table('medical_record_access_log', function (Blueprint $table): void {
            $table->string('result', 12)->default('allowed');
        });

        DB::statement(
            'ALTER TABLE `patient_medical_file_access_log`
             ADD CONSTRAINT `patient_med_file_access_result_chk`
             CHECK (`result` IN (\'allowed\', \'denied\'))'
        );

        DB::statement(
            'ALTER TABLE `medical_record_access_log`
             ADD CONSTRAINT `medical_record_access_result_chk`
             CHECK (`result` IN (\'allowed\', \'denied\'))'
        );

        DB::statement(
            'ALTER TABLE `patient_medical_file_consents`
             ADD CONSTRAINT `patient_medical_consents_purpose_chk`
             CHECK (CHAR_LENGTH(TRIM(`purpose`)) BETWEEN 1 AND 120)'
        );
        DB::statement(
            'ALTER TABLE `patient_medical_file_consents`
             ADD CONSTRAINT `patient_medical_consents_period_chk`
             CHECK (`revoked_at` IS NULL OR `revoked_at` >= `granted_at`)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_medical_file_consents');
        DB::statement('ALTER TABLE `patient_medical_file_access_log` DROP CHECK `patient_med_file_access_result_chk`');
        DB::statement('ALTER TABLE `medical_record_access_log` DROP CHECK `medical_record_access_result_chk`');
        Schema::table('patient_medical_file_access_log', function (Blueprint $table): void {
            $table->dropColumn(['purpose', 'result']);
        });
        Schema::table('medical_record_access_log', function (Blueprint $table): void {
            $table->dropColumn('result');
        });
    }
};
