<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The access log names the note, the purpose and the consenting centre.
 *
 * The log answered "who read this visit's record, when, and which attachment" - it did
 * not answer "which note, and why". With every doctor at the centre reading a colleague's
 * note, and a purpose-scoped consent being the one way a doctor from another centre
 * reads at all, those three facts are what makes the trail answer the question a
 * complaint asks.
 *
 * All three are nullable: a read of a visit's note before this column existed has no
 * note id, and a read inside the centre carries no purpose.
 *
 * Lock risk: three nullable columns and one index on a table that only grows by insert.
 * Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_record_access_log', function (Blueprint $table): void {
            $table->char('medical_record_id', 36)->nullable()->after('attachment_id');
            $table->string('purpose', 120)->nullable()->after('actor_role');
            $table->char('consent_provider_id', 36)->nullable()->after('purpose');

            $table->index(['provider_id', 'medical_record_id'], 'medical_record_access_note_index');
        });
    }

    public function down(): void
    {
        Schema::table('medical_record_access_log', function (Blueprint $table): void {
            $table->dropIndex('medical_record_access_note_index');
            $table->dropColumn(['medical_record_id', 'purpose', 'consent_provider_id']);
        });
    }
};
