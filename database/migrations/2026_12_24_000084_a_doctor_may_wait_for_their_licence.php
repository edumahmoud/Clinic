<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A doctor may be hired before the syndicate number reaches the centre.
 *
 * The number is what makes a profile `verified`, and the clinical rules read `verified`.
 * A hire without it used to leave the doctor with no profile at all, which meant no
 * diary, no visits and nothing on the team list that said why. The profile now exists
 * either way and waits for the number, so the column has to accept its absence.
 *
 * Nothing is loosened for a doctor who has a number: every existing row keeps its value
 * and its `verified` status, and the unique index still refuses a repeated number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_profiles', function (Blueprint $table): void {
            $table->string('license_number', 60)->nullable()->change();
        });

        // A doctor hired without the number, before this change, has no profile at all.
        // Give them one that waits for it, so the team list can say what is missing
        // instead of leaving a doctor who silently cannot work.
        $doctors = DB::table('provider_memberships as m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('doctor_profiles as d', 'd.user_id', '=', 'u.id')
            ->where('m.post', 'doctor')
            ->where('m.status', 'active')
            ->whereNull('d.id')
            ->get(['u.id as user_id']);

        $now = now();

        foreach ($doctors as $doctor) {
            $reference = ((int) DB::table('doctor_profiles')->max('reference')) + 1;

            DB::table('doctor_profiles')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => (string) $doctor->user_id,
                'reference' => $reference,
                'license_number' => null,
                'verification_status' => 'pending',
                'verified_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // The column stays nullable: a profile created by this migration may still be
        // waiting for its number, and tightening it here would fail on that row rather
        // than undo anything. The numbers themselves were never touched.
    }
};
