<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The patient's picture, kept where the request that saved it can be read back.
 *
 * A file on the application's disk is only reachable when the host gives that disk a
 * public path and keeps it between deploys. The hosts this runs on do neither, which is
 * why a photo could upload successfully and then draw as nothing. The bytes live in the
 * row instead, and one public route hands them back, so the URL the upload returns is a
 * URL that answers on every host.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_photos', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('patient_id', 36);
            $table->string('mime_type', 60);
            $table->unsignedInteger('byte_size');
            // The image itself, as it was uploaded, base64 in a text column: the
            // schema builder has no portable long-blob type, and two megabytes is the
            // ceiling the upload route already enforces.
            $table->longText('bytes_base64');
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique('patient_id', 'patient_photos_patient_unique');
            $table->foreign('patient_id', 'patient_photos_patient_foreign')
                ->references('id')
                ->on('patients')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_photos');
    }
};
