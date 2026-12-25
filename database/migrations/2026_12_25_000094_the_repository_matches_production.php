<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The repository's schema, brought to the shape production already has.
 *
 * Production was built by the same migrations plus a handful of hand-run statements, so a
 * fresh `migrate` came out close to it but not identical in three places. This step closes
 * the gap from the repository's side, so a database built from this repo and the database
 * serving patients have the same keys, the same collation and the same column order.
 *
 * Every statement is guarded by what the catalogue says, not by an assumption: on
 * production the first two are no-ops because production is already right, and the third
 * is already true. Running it twice changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->theOfferingKeyBecomesTheIdentityKey();
        $this->theSubmissionTokensSpeakOneCollation();
        $this->theLateColumnsSitWhereProductionHasThem();
    }

    public function down(): void
    {
        // Nothing here is undone: the repository is being brought to production's shape,
        // and a rollback would put a fresh database back out of step with the one serving
        // patients. The statements above are safe to run again, which is what matters.
    }

    /**
     * One row per doctor, service and branch - keyed the way production keys it.
     *
     * Production's key names the provider first, so two centres can never collide on a
     * doctor id; the repository's older key left the provider out. The three-column key
     * goes, the four-column one arrives, and the doctor index production carries is
     * created when it is missing.
     */
    private function theOfferingKeyBecomesTheIdentityKey(): void
    {
        if (! Schema::hasTable('doctor_service_branches')) {
            return;
        }

        // The order matters on an empty database: at this moment `offering_unique` may be
        // the only index whose leftmost column is doctor_profile_id, and the foreign key
        // needs one, so it refuses to be dropped until the doctor index exists. Production
        // never runs the drop, which is why the wrong order survived a schema diff there.
        if (! $this->hasIndex('doctor_service_branches', 'doctor_service_branches_doctor_foreign')) {
            DB::statement(
                'ALTER TABLE `doctor_service_branches`
                 ADD INDEX `doctor_service_branches_doctor_foreign` (`doctor_profile_id`)'
            );
        }

        if (! $this->hasIndex('doctor_service_branches', 'doctor_service_branches_identity_unique')) {
            DB::statement(
                'ALTER TABLE `doctor_service_branches`
                 ADD UNIQUE KEY `doctor_service_branches_identity_unique`
                 (`provider_id`, `doctor_profile_id`, `provider_service_id`, `branch_id`)'
            );
        }

        if ($this->hasIndex('doctor_service_branches', 'doctor_service_branches_offering_unique')) {
            DB::statement('ALTER TABLE `doctor_service_branches` DROP INDEX `doctor_service_branches_offering_unique`');
        }
    }

    /**
     * The press-once table reads one collation everywhere.
     *
     * The creating migration names no collation, so a fresh database took the server's
     * default while production holds utf8mb4_unicode_ci. The table and its text columns
     * are converted together, which is what CONVERT TO does, and the guard keeps it a
     * no-op where the collation is already right.
     */
    private function theSubmissionTokensSpeakOneCollation(): void
    {
        if (! Schema::hasTable('submission_tokens')) {
            return;
        }

        $collation = DB::table('information_schema.TABLES')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'submission_tokens')
            ->value('TABLE_COLLATION');

        if ($collation === 'utf8mb4_unicode_ci') {
            return;
        }

        DB::statement(
            'ALTER TABLE `submission_tokens` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
    }

    /**
     * The two late columns sit after the confirmation columns, as production has them.
     *
     * On production 000069 and 000070 returned early because the columns were already
     * there, so they kept the position they were given by hand; a fresh database ran them
     * and placed both after `status`. The order is the only difference, and it is the
     * order a schema diff reads, so it is worth closing.
     */
    private function theLateColumnsSitWhereProductionHasThem(): void
    {
        if (! Schema::hasTable('appointments')
            || ! Schema::hasColumn('appointments', 'late_cancelled_at')
            || ! Schema::hasColumn('appointments', 'confirmation_owner_user_id')) {
            return;
        }

        $positions = DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'appointments')
            ->whereIn('COLUMN_NAME', ['late_cancelled_at', 'late_rescheduled_at', 'confirmation_owner_user_id'])
            ->pluck('ORDINAL_POSITION', 'COLUMN_NAME');

        $late = (int) ($positions['late_cancelled_at'] ?? 0);
        $owner = (int) ($positions['confirmation_owner_user_id'] ?? 0);

        if ($late === 0 || $owner === 0 || $late > $owner) {
            return;
        }

        DB::statement(
            'ALTER TABLE `appointments`
             MODIFY COLUMN `late_cancelled_at` DATETIME(6) NULL AFTER `confirmation_owner_user_id`'
        );

        if ($positions->has('late_rescheduled_at')) {
            DB::statement(
                'ALTER TABLE `appointments`
                 MODIFY COLUMN `late_rescheduled_at` DATETIME(6) NULL AFTER `late_cancelled_at`'
            );
        }
    }

    private function hasIndex(string $table, string $index): bool
    {
        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('INDEX_NAME', $index)
            ->exists();
    }
};
