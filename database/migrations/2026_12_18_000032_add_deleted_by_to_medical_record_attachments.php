<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who removed a clinical attachment.
 *
 * The note itself is append-only and a correction is a new row; its attachments were the
 * one place a clinician could take evidence away with the row recording only that it went.
 *
 * Lock risk: additive nullable column and foreign key on a small table.
 * Forward fix: additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_record_attachments', function (Blueprint $table): void {
            $table->char('deleted_by_user_id', 36)->nullable()->after('deleted_at');
            $table->foreign('deleted_by_user_id', 'medical_record_attachments_deleted_by_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('medical_record_attachments', function (Blueprint $table): void {
            $table->dropForeign('medical_record_attachments_deleted_by_foreign');
            $table->dropColumn('deleted_by_user_id');
        });
    }
};
