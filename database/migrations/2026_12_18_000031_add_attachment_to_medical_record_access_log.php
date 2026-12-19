<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which attachment a recorded read was about.
 *
 * The access log answered "who opened this visit's record" but not "who took the scan".
 * The attachment is nullable because a read of the note itself has none.
 *
 * Lock risk: additive column plus an index on a table that only grows by insert.
 * Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_record_access_log', function (Blueprint $table): void {
            $table->char('attachment_id', 36)->nullable()->after('appointment_id');
            $table->index(['provider_id', 'attachment_id'], 'medical_record_access_attachment_index');
        });
    }

    public function down(): void
    {
        Schema::table('medical_record_access_log', function (Blueprint $table): void {
            $table->dropIndex('medical_record_access_attachment_index');
            $table->dropColumn('attachment_id');
        });
    }
};
