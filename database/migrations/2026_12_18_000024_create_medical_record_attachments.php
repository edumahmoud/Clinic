<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Images and PDFs attached to one version of a clinical note.
 *
 * The row records who uploaded what and where the bytes live; the bytes themselves
 * sit on the private disk and are only reachable through a short-lived signed link.
 * Nothing is overwritten: a deletion is a timestamp, and the file is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_record_attachments', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->char('medical_record_id', 36);
            $table->char('appointment_id', 36);
            $table->string('filename', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('byte_size');
            $table->string('disk', 40)->default('local');
            $table->string('path', 500);
            $table->char('checksum_sha256', 64);
            $table->char('uploaded_by_user_id', 36);
            $table->dateTime('created_at', 6);
            $table->dateTime('deleted_at', 6)->nullable();

            $table->index(['provider_id', 'medical_record_id'], 'medical_record_attachments_record_index');
            $table->foreign(['provider_id', 'medical_record_id'], 'medical_record_attachments_record_foreign')
                ->references(['provider_id', 'id'])
                ->on('medical_records')
                ->restrictOnDelete();
            $table->foreign('uploaded_by_user_id', 'medical_record_attachments_uploader_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        DB::statement(
            'ALTER TABLE `medical_record_attachments` ADD CONSTRAINT `medical_record_attachments_size_chk`
             CHECK (`byte_size` > 0 AND `byte_size` <= 10485760)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_record_attachments');
    }
};
