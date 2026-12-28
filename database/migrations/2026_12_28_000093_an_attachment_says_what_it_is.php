<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a file on a note is: an image, a lab result, a report, or something else.
 *
 * A visit produces more than one kind of file, and the doctor and the patient read them
 * for different reasons: an X-ray is looked at, a lab result is compared, a report is
 * filed. Until now every file was the same shape - a name and a mime type - so a screen
 * could only ever draw one list.
 *
 * Nullable with a default, so a file uploaded by a client that does not send a kind is
 * still a file, and reads as "other" rather than as nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_record_attachments', function (Blueprint $table): void {
            $table->string('kind', 20)->nullable()->default('other')->after('mime_type');
        });

        DB::statement(
            "ALTER TABLE `medical_record_attachments` ADD CONSTRAINT `medical_record_attachments_kind_chk` "
            ."CHECK (`kind` is null or `kind` in ('imaging','lab','report','other'))"
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE `medical_record_attachments` DROP CONSTRAINT `medical_record_attachments_kind_chk`');

        Schema::table('medical_record_attachments', function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
