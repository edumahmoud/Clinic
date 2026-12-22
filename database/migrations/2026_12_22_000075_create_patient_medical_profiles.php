<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Patient-owned longitudinal medical profile. Clinical values are deliberately
 * separate from the demographic patient row so operational APIs cannot accidentally
 * expose them by serialising a patient model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_medical_profiles', function (Blueprint $table): void {
            $table->char('patient_id', 36)->primary();
            $table->string('blood_group', 8)->nullable();
            $table->json('chronic_conditions')->nullable();
            $table->json('allergies')->nullable();
            $table->json('current_medications')->nullable();
            $table->string('emergency_contact_name', 160)->nullable();
            $table->string('emergency_contact_phone', 20)->nullable();
            $table->string('emergency_contact_relationship', 80)->nullable();
            $table->char('updated_by_user_id', 36)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign('patient_id', 'patient_medical_profiles_patient_fk')
                ->references('id')->on('patients')->cascadeOnDelete();
            $table->foreign('updated_by_user_id', 'patient_medical_profiles_updater_fk')
                ->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_medical_profiles');
    }
};
