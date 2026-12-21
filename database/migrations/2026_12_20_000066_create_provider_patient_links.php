<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The relationship between a clinic and a patient it has been trusted with.
 *
 * A patient belongs to a clinic through a visit, so until now the relationship was only
 * ever derived from appointments. A walk-in changes that: the desk meets somebody whose
 * number the platform already knows from another clinic, verifies who they are, and links
 * that record here. This row is that link, with who made it and when, so the relationship
 * is a decision on the record rather than an inference from a phone number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_patient_links', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('patient_id', 36);
            // Who said this person is who they say they are, and when.
            $table->char('linked_by', 36)->nullable();
            $table->string('reason', 255)->nullable();
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'patient_id'], 'provider_patient_links_unique');
            $table->index(['provider_id', 'patient_id'], 'provider_patient_links_lookup');
            $table->foreign('provider_id', 'provider_patient_links_provider_foreign')
                ->references('id')
                ->on('providers')
                ->cascadeOnDelete();
            $table->foreign('patient_id', 'provider_patient_links_patient_foreign')
                ->references('id')
                ->on('patients')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_patient_links');
    }
};
