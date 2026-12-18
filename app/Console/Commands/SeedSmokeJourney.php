<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Booking\BranchTime;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Test tooling, not a product route.
 *
 * The catalogue (branches, services, offerings, schedules, slots) has no HTTP write
 * surface yet, so a journey over HTTP cannot create it. This command fills that gap
 * for a smoke run and prints the ids as JSON so a shell script can use them. It is
 * deliberately separate from the product code: nothing in `app/` calls it.
 */
final class SeedSmokeJourney extends Command
{
    protected $signature = 'smoke:seed
        {--provider= : The provider id created over HTTP}
        {--patient-email= : Email of the patient user that already registered}
        {--doctor-email= : Email for the doctor account, created if missing}
        {--days=7 : How many days of slots to create}';

    protected $description = 'Seed a provider catalogue and slots for the HTTP smoke journey';

    public function handle(): int
    {
        $providerId = (string) $this->option('provider');
        $patientEmail = (string) $this->option('patient-email');
        $days = max(1, (int) $this->option('days'));

        if ($providerId === '' || $patientEmail === '') {
            $this->error('--provider and --patient-email are required.');

            return self::FAILURE;
        }

        $provider = DB::table('providers')->where('id', $providerId)->first();

        if ($provider === null) {
            $this->error('No provider with that id.');

            return self::FAILURE;
        }

        // A clinic that is pending is not in the marketplace, and the journey is
        // about a clinic that is open.
        DB::table('providers')->where('id', $providerId)->update(['status' => 'active', 'updated_at' => now()]);

        $branchId = (string) Str::uuid();
        DB::table('branches')->insert([
            'id' => $branchId,
            'provider_id' => $providerId,
            'code' => 'MAIN',
            'name' => 'Main branch',
            'country_code' => 'EG',
            'timezone' => 'Africa/Cairo',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $doctorEmail = (string) ($this->option('doctor-email') ?: 'doctor.'.Str::lower(Str::random(6)).'@example.test');
        $doctorUser = User::query()->firstOrCreate(
            ['email' => Str::lower($doctorEmail)],
            ['name' => 'Smoke Doctor', 'password' => Hash::make(Str::random(24)), 'account_status' => 'active'],
        );

        $doctorProfileId = (string) Str::uuid();
        DB::table('doctor_profiles')->insert([
            'id' => $doctorProfileId,
            'user_id' => $doctorUser->id,
            'license_number' => (string) random_int(1000000, 9999999),
            'verification_status' => 'verified',
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $serviceId = (string) Str::uuid();
        DB::table('provider_services')->insert([
            'id' => $serviceId,
            'provider_id' => $providerId,
            'service_code' => 'CONSULT',
            'name_ar' => 'استشارة',
            'name_en' => 'Consultation',
            'default_duration_minutes' => 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $offeringId = (string) Str::uuid();
        DB::table('doctor_service_branches')->insert([
            'id' => $offeringId,
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'doctor_profile_id' => $doctorProfileId,
            'provider_service_id' => $serviceId,
            'booking_mode' => 'approval',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $patientUser = User::query()->where('email', Str::lower($patientEmail))->first();

        if ($patientUser === null) {
            $this->error('No user with that patient email.');

            return self::FAILURE;
        }

        $patientId = (string) DB::table('patients')->where('user_id', $patientUser->id)->value('id');

        if ($patientId === '') {
            $patientId = (string) Str::uuid();
            DB::table('patients')->insert([
                'id' => $patientId,
                'user_id' => $patientUser->id,
                'display_name' => 'Smoke Patient',
                'locale' => 'ar',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $timezone = BranchTime::timezone($providerId, $branchId);
        $slotIds = [];
        $firstStartsAt = null;

        for ($day = 1; $day <= $days; $day++) {
            foreach (['09:00', '10:00'] as $time) {
                $startsAt = now($timezone)->addDays($day)->setTime((int) substr($time, 0, 2), 0)->utc();
                $slotId = (string) Str::uuid();

                DB::table('appointment_slots')->insert([
                    'id' => $slotId,
                    'provider_id' => $providerId,
                    'branch_id' => $branchId,
                    'offering_id' => $offeringId,
                    'schedule_version' => 1,
                    'starts_at' => $startsAt->toDateTimeString(),
                    'ends_at' => $startsAt->copy()->addMinutes(30)->toDateTimeString(),
                    'capacity' => 1,
                    'status' => 'open',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $slotIds[] = $slotId;
                $firstStartsAt ??= $startsAt->toDateTimeString();
            }
        }

        $this->line((string) json_encode([
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'service_id' => $serviceId,
            'offering_id' => $offeringId,
            'doctor_profile_id' => $doctorProfileId,
            'doctor_email' => $doctorUser->email,
            'patient_id' => $patientId,
            'slot_ids' => $slotIds,
            // At least one day and two times a day are always created.
            'first_slot' => $slotIds[0],
            'second_slot' => $slotIds[1],
            'first_starts_at' => $firstStartsAt,
            'timezone' => $timezone,
        ], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
