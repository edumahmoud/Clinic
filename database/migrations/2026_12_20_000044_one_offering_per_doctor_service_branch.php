<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One offering per doctor, service and branch.
 *
 * A doctor who sells a filling at the Maadi branch has one row for it, not two. The
 * application already looks before it inserts, but "look then insert" is a race the
 * database has to lose for us: this is the key that makes a duplicate impossible.
 *
 * A deployment that already carries duplicates would fail the key, so the duplicates
 * are collapsed onto the oldest row first - the one a booking may already point at.
 */
return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('doctor_service_branches')
            ->select('provider_id', 'doctor_profile_id', 'provider_service_id', 'branch_id')
            ->groupBy('provider_id', 'doctor_profile_id', 'provider_service_id', 'branch_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $row) {
            $keep = DB::table('doctor_service_branches')
                ->where('provider_id', (string) $row->provider_id)
                ->where('doctor_profile_id', (string) $row->doctor_profile_id)
                ->where('provider_service_id', (string) $row->provider_service_id)
                ->when($row->branch_id === null,
                    static fn ($query) => $query->whereNull('branch_id'),
                    static fn ($query) => $query->where('branch_id', (string) $row->branch_id))
                ->orderBy('created_at')
                ->value('id');

            if (! is_string($keep)) {
                continue;
            }

            $extra = DB::table('doctor_service_branches')
                ->where('provider_id', (string) $row->provider_id)
                ->where('doctor_profile_id', (string) $row->doctor_profile_id)
                ->where('provider_service_id', (string) $row->provider_service_id)
                ->when($row->branch_id === null,
                    static fn ($query) => $query->whereNull('branch_id'),
                    static fn ($query) => $query->where('branch_id', (string) $row->branch_id))
                ->where('id', '!=', $keep)
                ->pluck('id');

            foreach ($extra as $id) {
                DB::table('appointment_slots')->where('offering_id', (string) $id)->delete();
                DB::table('doctor_service_branches')->where('id', (string) $id)->delete();
            }
        }

        Schema::table('doctor_service_branches', function (Blueprint $table): void {
            $table->unique(
                ['doctor_profile_id', 'provider_service_id', 'branch_id'],
                'doctor_service_branches_offering_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('doctor_service_branches', function (Blueprint $table): void {
            $table->dropUnique('doctor_service_branches_offering_unique');
        });
    }
};
