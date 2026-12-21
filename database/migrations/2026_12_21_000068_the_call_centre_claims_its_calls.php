<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who is calling this patient.
 *
 * A call centre has several employees working the same day, and each of them works a list
 * of their own: no employee reads another's list, and no two of them call the same patient
 * at the same moment. That needs an owner on the visit, and the owner is claimed by an
 * explicit action - opening a row is not a claim, because a list someone is browsing is
 * not a list someone is working.
 *
 * The column is null for every booking until an employee claims it, which is what makes
 * the unclaimed rows a shared pool rather than a list nobody owns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->char('confirmation_owner_user_id', 36)->nullable()->after('confirmation_updated_by_user_id');
            $table->index(['provider_id', 'confirmation_owner_user_id', 'starts_at'], 'appointments_confirmation_owner_index');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex('appointments_confirmation_owner_index');
            $table->dropColumn('confirmation_owner_user_id');
        });
    }
};
