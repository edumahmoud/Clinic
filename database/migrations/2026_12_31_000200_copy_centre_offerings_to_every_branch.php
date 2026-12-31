<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every branch sells what the centre sells.
 *
 * The services are the centre's and the price is the doctor's, so a branch that opened
 * after the catalogue did held nothing to book: its doctors' published weeks generated no
 * slots, and the marketplace answered with the centre's main branch alone. This copies
 * the main branch's active rows into every active branch that has none.
 *
 * Idempotent: a row that already exists is left alone, so running it twice changes
 * nothing. Branches that already carry rows - the main branch above all - are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        $providers = DB::table('branches')->distinct()->pluck('provider_id');

        foreach ($providers as $providerId) {
            $branches = DB::table('branches')
                ->where('provider_id', (string) $providerId)
                ->where('status', 'active')
                ->orderByDesc('is_primary')
                ->orderBy('created_at')
                ->pluck('id')
                ->map(static fn ($id): string => (string) $id)
                ->all();

            if (count($branches) < 2) {
                continue;
            }

            $source = array_shift($branches);

            $rows = DB::table('doctor_service_branches')
                ->where('provider_id', (string) $providerId)
                ->where('branch_id', $source)
                ->where('status', 'active')
                ->get(['doctor_profile_id', 'provider_service_id', 'booking_mode', 'duration_minutes', 'price_minor', 'currency', 'collection_policy']);

            foreach ($branches as $branchId) {
                foreach ($rows as $row) {
                    /** @var array<string, mixed> $one */
                    $one = (array) $row;

                    $exists = DB::table('doctor_service_branches')
                        ->where('provider_id', (string) $providerId)
                        ->where('branch_id', $branchId)
                        ->where('doctor_profile_id', (string) $one['doctor_profile_id'])
                        ->where('provider_service_id', (string) $one['provider_service_id'])
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $now = now();

                    DB::table('doctor_service_branches')->insert([
                        'id' => (string) Str::uuid(),
                        'provider_id' => (string) $providerId,
                        'branch_id' => $branchId,
                        'doctor_profile_id' => (string) $one['doctor_profile_id'],
                        'provider_service_id' => (string) $one['provider_service_id'],
                        'booking_mode' => (string) $one['booking_mode'],
                        'duration_minutes' => (int) $one['duration_minutes'],
                        'price_minor' => $one['price_minor'] === null ? null : (int) $one['price_minor'],
                        'currency' => (string) $one['currency'],
                        'collection_policy' => (string) $one['collection_policy'],
                        'status' => 'active',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // The rows this wrote are the centre's own catalogue in another branch; removing
        // them would delete what the centre sells. The migration is not reversed.
    }
};
