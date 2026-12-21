<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the doctor asks the patient to do next: a lab test, an image, a procedure.
 *
 * The order hangs off the visit that produced it, so it is found from the appointment
 * the app already holds, and the patient sees it on that visit's page. Nothing clinical
 * is copied here: the row says what was asked and where it stands.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_orders', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('appointment_id', 36);
            $table->char('patient_id', 36);
            $table->char('ordered_by_user_id', 36)->nullable();
            $table->string('type', 20);
            $table->string('title', 200);
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('requested');
            $table->boolean('visible_to_patient')->default(true);
            $table->dateTime('completed_at', 6)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->index(['provider_id', 'appointment_id'], 'medical_orders_appointment_index');
            $table->index(['provider_id', 'patient_id'], 'medical_orders_patient_index');
        });

        DB::statement(
            "ALTER TABLE `medical_orders` ADD CONSTRAINT `medical_orders_type_chk`
             CHECK (`type` IN ('lab', 'imaging', 'procedure'))"
        );

        DB::statement(
            "ALTER TABLE `medical_orders` ADD CONSTRAINT `medical_orders_status_chk`
             CHECK (`status` IN ('requested', 'completed', 'cancelled'))"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_orders');
    }
};
