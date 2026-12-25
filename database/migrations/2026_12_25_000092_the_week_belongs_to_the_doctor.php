<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The week belongs to the doctor, not to a service.
 *
 * Until now both the published week and the slots it generates hung off an offering, so a
 * doctor who offered two services had two weeks and two grids over the same hours: the same
 * nine o'clock was on sale twice, once as a filling and once as a check-up. His correction
 * is that a doctor publishes one week and each service takes its own duration out of it.
 *
 * This step is the floor the rest stands on: both tables learn which doctor they belong to,
 * and a doctor who somehow has more than one published week keeps one of them - the one
 * carrying the most rules, then the one with appointments on its slots, then the newest - while the rest are marked
 * `superseded`. Nothing is deleted: the archived rows keep their rules, their slots and the
 * bookings on those slots, so every appointment still resolves to its slot, its service and
 * its time. Archiving is reversible; deleting rows is not.
 *
 * The unique keys are deliberately left as they are for this step. A key on (provider,
 * doctor, version) would collide with the archived rows themselves, and surgery on a live
 * key is a worse risk than a redundant column. "One published week per doctor" is enforced
 * by the publish path from here on, which is the only door that creates a week.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_schedules', function (Blueprint $table): void {
            $table->char('doctor_profile_id', 36)->nullable()->after('offering_id');
            $table->index(['provider_id', 'doctor_profile_id'], 'doctor_schedules_doctor_index');
        });

        Schema::table('appointment_slots', function (Blueprint $table): void {
            $table->char('doctor_profile_id', 36)->nullable()->after('offering_id');
            $table->index(['provider_id', 'doctor_profile_id', 'starts_at'], 'appointment_slots_doctor_start_index');
        });

        // Backfill from the offering, which is where the doctor was hiding.
        DB::statement(<<<'SQL'
            UPDATE doctor_schedules AS s
            JOIN doctor_service_branches AS o
              ON o.provider_id = s.provider_id AND o.id = s.offering_id
            SET s.doctor_profile_id = o.doctor_profile_id
            WHERE s.doctor_profile_id IS NULL
        SQL);

        DB::statement(<<<'SQL'
            UPDATE appointment_slots AS s
            JOIN doctor_service_branches AS o
              ON o.provider_id = s.provider_id AND o.id = s.offering_id
            SET s.doctor_profile_id = o.doctor_profile_id
            WHERE s.doctor_profile_id IS NULL
        SQL);

        // The archive marks a week `superseded`, and the CHECK written when the table was
        // created only allows draft, published and retired. Widen it first, or the archive
        // dies on a constraint violation on any database this repository builds.
        DB::statement('ALTER TABLE `doctor_schedules` DROP CONSTRAINT `doctor_schedules_status_chk`');
        DB::statement(
            "ALTER TABLE `doctor_schedules` ADD CONSTRAINT `doctor_schedules_status_chk`
             CHECK (`status` IN ('draft', 'published', 'retired', 'superseded'))"
        );

        $this->archiveTheSecondWeek();
    }

    /**
     * One published week per doctor: keep the richest, newest one and archive the rest.
     */
    private function archiveTheSecondWeek(): void
    {
        $groups = DB::table('doctor_schedules')
            ->whereNotNull('doctor_profile_id')
            ->where('status', 'published')
            ->select(['provider_id', 'doctor_profile_id', 'schedule_version'])
            ->groupBy(['provider_id', 'doctor_profile_id', 'schedule_version'])
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            $rows = DB::table('doctor_schedules')
                ->where('provider_id', (string) $group->provider_id)
                ->where('doctor_profile_id', (string) $group->doctor_profile_id)
                ->where('schedule_version', (int) $group->schedule_version)
                ->where('status', 'published')
                ->get(['id', 'created_at', 'provider_id', 'offering_id', 'schedule_version']);

            $ranked = [];
            foreach ($rows as $row) {
                $ranked[] = [
                    'id' => (string) $row->id,
                    'rules' => DB::table('doctor_schedule_rules')->where('schedule_id', (string) $row->id)->count(),
                    // Slots hang off the offering and the schedule version, so this is how a
                    // week's own grid is found: a week a patient is booked into is never the
                    // one archived, whatever its rule count.
                    'booked' => DB::table('appointment_slots as s')
                        ->join('appointments as a', 'a.slot_id', '=', 's.id')
                        ->where('s.provider_id', (string) $row->provider_id)
                        ->where('s.offering_id', (string) $row->offering_id)
                        ->where('s.schedule_version', (int) $row->schedule_version)
                        ->count(),
                    'created_at' => (string) ($row->created_at ?? ''),
                ];
            }

            usort($ranked, static function (array $a, array $b): int {
                if ($a['rules'] !== $b['rules']) {
                    return $b['rules'] <=> $a['rules'];
                }

                // Two weeks with the same rule count were ranked equal and one was picked
                // arbitrarily: the week carrying appointments wins first, then the newest.
                if ($a['booked'] !== $b['booked']) {
                    return $b['booked'] <=> $a['booked'];
                }

                return strcmp($b['created_at'], $a['created_at']);
            });

            array_shift($ranked);

            foreach ($ranked as $loser) {
                DB::table('doctor_schedules')
                    ->where('id', $loser['id'])
                    ->update(['status' => 'superseded', 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // The archive is not undone: a week that was superseded is still the same week, and
        // bringing it back to published would put two grids over the same hours again.
        Schema::table('appointment_slots', function (Blueprint $table): void {
            $table->dropIndex('appointment_slots_doctor_start_index');
            $table->dropColumn('doctor_profile_id');
        });

        Schema::table('doctor_schedules', function (Blueprint $table): void {
            $table->dropIndex('doctor_schedules_doctor_index');
            $table->dropColumn('doctor_profile_id');
        });
    }
};
