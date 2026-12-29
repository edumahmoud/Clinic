<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A prescription says whether it has been approved, and by whom.
 *
 * A script is written and then approved: the doctor reads it back, signs it off, and the
 * sheet a pharmacy reads is the approved one. The table holds the words and the chain of
 * corrections, but nothing on it says "this is the version the doctor stood behind", so a
 * screen can only guess from the newest row.
 *
 * Two nullable columns, because a script written before this existed was never approved
 * and must not be described as if it were. The approving member is stored as the user id
 * the API already records on every other act, so the record can say who signed it.
 *
 * Editing after approval does not need another column: a correction is a new prescription
 * that points at the one it corrects, and the approval of the new row is the approval of
 * the sheet that replaced it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescriptions', function (Blueprint $table): void {
            $table->dateTime('approved_at', 6)->nullable()->after('corrects_prescription_id');
            $table->char('approved_by_user_id', 36)->nullable()->after('approved_at');

            $table->index('approved_by_user_id', 'prescriptions_approved_by_idx');
        });
    }

    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $table): void {
            $table->dropIndex('prescriptions_approved_by_idx');
            $table->dropColumn(['approved_at', 'approved_by_user_id']);
        });
    }
};
