<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The one centre a deployment serves. Its name is not the code's to decide: a deployment
 * that wants the seeded centre named sets CLINIC_NAME, and otherwise the seed names a
 * demonstration centre that the platform settings rename.
 *
 * A single clinic, one branch, a manager and a receptionist, two doctors with their
 * services, a published week and its slots, and a handful of today's appointments so
 * the desk has something to work. It is idempotent: running it twice does not make a
 * second clinic, a second membership or a second set of slots.
 *
 * The accounts it writes carry a temporary password from CLINIC_SEED_PASSWORD (or the
 * one below) and `password_change_required`, because a seeded password is a password
 * somebody else chose.
 */
final class ClinicSeeder extends Seeder
{
    private string $providerId = '';

    private string $branchId = '';

    private string $password = '';

    public function run(): void
    {
        // A seeded password is a password somebody else chose. On a real deployment that
        // is only acceptable when the operator names it, so the seed refuses to invent
        // one in production: `php artisan db:seed` on a live database does nothing here
        // until CLINIC_SEED_PASSWORD is set.
        $configured = (string) env('CLINIC_SEED_PASSWORD');

        if (app()->isProduction() && $configured === '') {
            $this->command?->warn(
                'ClinicSeeder skipped: set CLINIC_SEED_PASSWORD to seed the centre on a production deployment.'
            );

            return;
        }

        $this->password = $configured !== '' ? $configured : 'ClinicFlow!2026';

        $this->providerId = $this->provider();
        $this->branchId = $this->branch();

        $manager = $this->account('manager@clinicflow.test', 'مدير العيادة', '+201000000101');
        $this->membership($manager, 'provider_supervisor', ['staff', 'operations', 'reports', 'finance']);

        $reception = $this->account('reception@clinicflow.test', 'استقبال العيادة', '+201000000102');
        $this->membership($reception, 'booking_employee', ['operations', 'finance']);

        // The categories a dental centre starts with, in the order the owner chose. The
        // centre renames, reorders and adds its own from the dashboard, with no release.
        $checkup = $this->serviceCategory('كشف', 1);
        $filling = $this->serviceCategory('حشو', 2);
        $surgery = $this->serviceCategory('جراحة', 3);
        $orthodontics = $this->serviceCategory('تقويم', 4);
        $prosthetics = $this->serviceCategory('تركيبات', 5);
        $endodontics = $this->serviceCategory('علاج جذور', 6);
        $paediatrics = $this->serviceCategory('أسنان أطفال', 7);

        $consult = $this->service('CONSULT', 'كشف', 'Consultation', 30, $checkup);
        $followUp = $this->service('FOLLOWUP', 'متابعة', 'Follow-up visit', 20, $checkup, 'followup');
        $fillingService = $this->service('FILLING', 'حشو', 'Filling', 45, $filling, 'treatment');
        $extraction = $this->service('EXTRACT', 'خلع جراحي', 'Surgical extraction', 40, $surgery, 'treatment');
        $braces = $this->service('ORTHO', 'تقويم', 'Orthodontics', 45, $orthodontics);
        $crown = $this->service('CROWN', 'تركيب تاج', 'Crown fitting', 60, $prosthetics, 'treatment');
        $rootCanal = $this->service('ENDO', 'علاج جذور', 'Root canal treatment', 60, $endodontics, 'treatment');
        $childVisit = $this->service('CHILD', 'كشف أطفال', 'Child visit', 30, $paediatrics);

        $doctors = [
            [
                'email' => 'doctor1@clinicflow.test',
                'name' => 'د. سارة عبد الرحمن',
                'phone' => '+201000000103',
                'licence' => '20260001',
                'specialty' => 'حشو وتجميل الأسنان',
                'gender' => 'female',
                'bio' => 'أخصائية حشو وتجميل الأسنان، خبرة عشر سنوات.',
                'offerings' => [
                    ['service' => $consult, 'price_minor' => 30000],
                    ['service' => $followUp, 'price_minor' => 18000],
                    ['service' => $fillingService, 'price_minor' => 55000],
                ],
            ],
            [
                'email' => 'doctor2@clinicflow.test',
                'name' => 'د. كريم منصور',
                'phone' => '+201000000104',
                'licence' => '20260002',
                'specialty' => 'تقويم الأسنان',
                'gender' => 'male',
                'bio' => 'متخصص في تقويم الأسنان للأطفال والكبار.',
                'offerings' => [
                    ['service' => $consult, 'price_minor' => 25000],
                    ['service' => $braces, 'price_minor' => 45000],
                ],
            ],
            [
                'email' => 'doctor3@clinicflow.test',
                'name' => 'د. مروان الشاذلي',
                'phone' => '+201000000105',
                'licence' => '20260003',
                'specialty' => 'جراحة الفم والأسنان',
                'gender' => 'male',
                'bio' => 'جراح فم وأسنان، خلع جراحي وجراحات اللثة.',
                'offerings' => [
                    ['service' => $consult, 'price_minor' => 30000],
                    ['service' => $extraction, 'price_minor' => 90000],
                ],
            ],
            [
                'email' => 'doctor4@clinicflow.test',
                'name' => 'د. نهى عادل',
                'phone' => '+201000000106',
                'licence' => '20260004',
                'specialty' => 'تركيبات الأسنان',
                'gender' => 'female',
                'bio' => 'أخصائية تركيبات وتيجان وجسور.',
                'offerings' => [
                    ['service' => $consult, 'price_minor' => 30000],
                    ['service' => $crown, 'price_minor' => 250000],
                ],
            ],
            [
                'email' => 'doctor5@clinicflow.test',
                'name' => 'د. طارق حسّان',
                'phone' => '+201000000107',
                'licence' => '20260005',
                'specialty' => 'علاج جذور الأسنان',
                'gender' => 'male',
                'bio' => 'متخصص في علاج الجذور واللب.',
                'offerings' => [
                    ['service' => $consult, 'price_minor' => 30000],
                    ['service' => $rootCanal, 'price_minor' => 180000],
                ],
            ],
            [
                'email' => 'doctor6@clinicflow.test',
                'name' => 'د. هبة سليم',
                'phone' => '+201000000108',
                'licence' => '20260006',
                'specialty' => 'أسنان الأطفال',
                'gender' => 'female',
                'bio' => 'طبيبة أسنان أطفال، تعامل هادئ مع الأطفال.',
                'offerings' => [
                    ['service' => $childVisit, 'price_minor' => 22000],
                    ['service' => $followUp, 'price_minor' => 18000],
                ],
            ],
            [
                'email' => 'doctor7@clinicflow.test',
                'name' => 'د. أحمد فتحي',
                'phone' => '+201000000109',
                'licence' => '20260007',
                'specialty' => 'طب أسنان عام',
                'gender' => 'male',
                'bio' => 'طب أسنان عام: كشف وحشو ومتابعة.',
                'offerings' => [
                    ['service' => $consult, 'price_minor' => 25000],
                    ['service' => $fillingService, 'price_minor' => 50000],
                ],
            ],
        ];

        foreach ($doctors as $doctor) {
            $userId = $this->account($doctor['email'], $doctor['name'], $doctor['phone']);
            $this->membership($userId, 'doctor', ['clinical', 'operations']);
            $doctorId = $this->doctorProfile($userId, $doctor);

            foreach ($doctor['offerings'] as $offering) {
                $offeringId = $this->offering($doctorId, $offering['service'], (int) $offering['price_minor']);

                $this->week($offeringId);
                $this->slots($offeringId);
            }
        }

        $this->todaysAppointments($consult['id']);
    }

    /** What the seeded centre is called: the deployment's own name, or a demonstration one. */
    private static function centreName(): string
    {
        $configured = config('clinic.name');

        return is_string($configured) && trim($configured) !== '' ? trim($configured) : 'مركز تجريبي';
    }

    private function provider(): string
    {
        $name = self::centreName();

        $existing = DB::table('providers')->where('display_name', $name)->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('providers')->insert([
            'id' => $id,
            'provider_type' => 'clinic',
            'legal_name' => $name,
            'display_name' => $name,
            'country_code' => 'EG',
            'default_currency' => 'EGP',
            'status' => 'active',
        ]);

        return $id;
    }

    private function branch(): string
    {
        $existing = DB::table('branches')->where('provider_id', $this->providerId)->where('code', 'MAIN')->value('id');

        if (is_string($existing)) {
            // A branch seeded before the public fields existed still answers with them.
            DB::table('branches')->where('id', $existing)->whereNull('phone')->update([
                'address_line' => '٥ شارع ٢٦ يوليو، المعادي',
                'phone' => '0223456789',
                'opening_hours' => (string) json_encode([
                    'sat' => '09:00-17:00',
                    'sun' => '09:00-17:00',
                    'mon' => '09:00-17:00',
                    'tue' => '09:00-17:00',
                    'wed' => '09:00-17:00',
                    'thu' => '09:00-15:00',
                    'fri' => 'مغلق',
                ], JSON_UNESCAPED_UNICODE),
                'city' => 'القاهرة',
                'latitude' => 29.9601,
                'longitude' => 31.2569,
            ]);

            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('branches')->insert([
            'id' => $id,
            'provider_id' => $this->providerId,
            'code' => 'MAIN',
            'name' => 'الفرع الرئيسي',
            'address_line' => '٥ شارع ٢٦ يوليو، المعادي',
            'phone' => '0223456789',
            'opening_hours' => (string) json_encode([
                'sat' => '09:00-17:00',
                'sun' => '09:00-17:00',
                'mon' => '09:00-17:00',
                'tue' => '09:00-17:00',
                'wed' => '09:00-17:00',
                'thu' => '09:00-15:00',
                'fri' => 'مغلق',
            ], JSON_UNESCAPED_UNICODE),
            'city' => 'القاهرة',
            'latitude' => 29.9601,
            'longitude' => 31.2569,
            'country_code' => 'EG',
            'timezone' => 'Africa/Cairo',
            'status' => 'active',
        ]);

        return $id;
    }

    private function account(string $email, string $name, string $phone, bool $mustChangePassword = true): string
    {
        $existing = DB::table('users')->where('email', $email)->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('users')->insert([
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'phone_verified_at' => $now,
            'password' => Hash::make($this->password),
            'account_status' => 'active',
            'password_change_required' => $mustChangePassword,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    /**
     * @param  array<int, string>  $capabilities
     */
    private function membership(string $userId, string $role, array $capabilities): void
    {
        $existing = DB::table('provider_memberships')
            ->where('provider_id', $this->providerId)
            ->where('user_id', $userId)
            ->value('id');

        $membershipId = is_string($existing) ? $existing : (string) Str::uuid();
        $now = now();

        if (! is_string($existing)) {
            DB::table('provider_memberships')->insert([
                'id' => $membershipId,
                'provider_id' => $this->providerId,
                'user_id' => $userId,
                'status' => 'active',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // A grant is written once. The scope key makes the second identical grant a
        // duplicate, which is the database saying the authority is already held.
        $hasRole = DB::table('provider_role_assignments')
            ->where('provider_id', $this->providerId)
            ->where('membership_id', $membershipId)
            ->where('role', $role)
            ->whereNull('branch_id')
            ->exists();

        if (! $hasRole) {
            DB::table('provider_role_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $this->providerId,
                'membership_id' => $membershipId,
                'role' => $role,
                'branch_id' => null,
                'status' => 'active',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ($capabilities as $capability) {
            $hasCapability = DB::table('provider_capability_assignments')
                ->where('provider_id', $this->providerId)
                ->where('membership_id', $membershipId)
                ->where('capability', $capability)
                ->whereNull('branch_id')
                ->exists();

            if ($hasCapability) {
                continue;
            }

            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $this->providerId,
                'membership_id' => $membershipId,
                'capability' => $capability,
                'branch_id' => null,
                'status' => 'active',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * The doctor's profile, and the affiliation that lets the clinic sell for them.
     *
     * A licence number is required and unique, so the seed carries its own: these are
     * demo licences, not numbers a real doctor holds.
     */
    /**
     * @param  array{licence: string, specialty?: string, gender?: string, bio?: string, photo_url?: string}  $doctor
     */
    private function doctorProfile(string $userId, array $doctor): string
    {
        $existing = DB::table('doctor_profiles')->where('user_id', $userId)->value('id');
        $now = now();

        $public = [
            'specialty' => $doctor['specialty'] ?? null,
            'gender' => $doctor['gender'] ?? null,
            'bio' => $doctor['bio'] ?? null,
            'photo_url' => $doctor['photo_url'] ?? null,
        ];

        if (is_string($existing)) {
            // The public half of a profile is filled in for a doctor seeded before it
            // existed, without touching the licence that verification rests on.
            DB::table('doctor_profiles')->where('id', $existing)->whereNull('specialty')->update($public);
            $doctorId = $existing;
        } else {
            $doctorId = (string) Str::uuid();

            DB::table('doctor_profiles')->insert([
                'id' => $doctorId,
                'user_id' => $userId,
                'license_number' => $doctor['licence'],
                'verification_status' => 'verified',
                'verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ] + $public);
        }

        $affiliated = DB::table('doctor_affiliations')
            ->where('provider_id', $this->providerId)
            ->where('doctor_profile_id', $doctorId)
            ->exists();

        if (! $affiliated) {
            DB::table('doctor_affiliations')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $this->providerId,
                'doctor_profile_id' => $doctorId,
                'branch_id' => $this->branchId,
                'status' => 'active',
                'verification_status' => 'verified',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return $doctorId;
    }

    /** One category the centre sorts its services by; idempotent by name. */
    private function serviceCategory(string $name, int $sortOrder, bool $isActive = true): string
    {
        $existing = DB::table('service_categories')
            ->where('provider_id', $this->providerId)
            ->where('name', $name)
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('service_categories')->insert([
            'id' => $id,
            'provider_id' => $this->providerId,
            'name' => $name,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    /**
     * @return array{id: string, minutes: int}
     */
    private function service(string $code, string $nameAr, string $nameEn, int $minutes, ?string $categoryId = null, string $kind = 'direct'): array
    {
        $existing = DB::table('provider_services')
            ->where('provider_id', $this->providerId)
            ->where('service_code', $code)
            ->value('id');

        if (is_string($existing)) {
            if ($categoryId !== null) {
                DB::table('provider_services')->where('id', $existing)->whereNull('category_id')
                    ->update(['category_id' => $categoryId]);
            }

            return ['id' => $existing, 'minutes' => $minutes];
        }

        $id = (string) Str::uuid();

        DB::table('provider_services')->insert([
            'id' => $id,
            'provider_id' => $this->providerId,
            'service_code' => $code,
            'category_id' => $categoryId,
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'default_duration_minutes' => $minutes,
            'kind' => $kind,
            'status' => 'active',
        ]);

        return ['id' => $id, 'minutes' => $minutes];
    }

    /**
     * @param  array{id: string, minutes: int}  $service
     */
    private function offering(string $doctorId, array $service, int $priceMinor): string
    {
        $existing = DB::table('doctor_service_branches')
            ->where('provider_id', $this->providerId)
            ->where('doctor_profile_id', $doctorId)
            ->where('provider_service_id', $service['id'])
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('doctor_service_branches')->insert([
            'id' => $id,
            'provider_id' => $this->providerId,
            'branch_id' => $this->branchId,
            'doctor_profile_id' => $doctorId,
            'provider_service_id' => $service['id'],
            'booking_mode' => 'instant',
            'duration_minutes' => $service['minutes'],
            'price_minor' => $priceMinor,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
        ]);

        return $id;
    }

    /** The working week: 09:00 to 14:00, every day, in the branch's timezone. */
    private function week(string $offeringId): void
    {
        $existing = DB::table('doctor_schedules')
            ->where('provider_id', $this->providerId)
            ->where('offering_id', $offeringId)
            ->where('schedule_version', 1)
            ->value('id');

        if (is_string($existing)) {
            return;
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('doctor_schedules')->insert([
            'id' => $id,
            'provider_id' => $this->providerId,
            'offering_id' => $offeringId,
            'schedule_version' => 1,
            'timezone' => 'Africa/Cairo',
            'status' => 'published',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        for ($weekday = 0; $weekday < 7; $weekday++) {
            DB::table('doctor_schedule_rules')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $this->providerId,
                'schedule_id' => $id,
                'weekday' => $weekday,
                'local_start' => '09:00:00',
                'local_end' => '14:00:00',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /** Two weeks of slots for one offering, in the branch's own days. */
    private function slots(string $offeringId): void
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $this->providerId)
            ->where('id', $offeringId)
            ->first(['duration_minutes']);

        $minutes = (int) ($offering->duration_minutes ?? 30);

        // Copies, not mutations: one Carbon instance reused across a loop walks the
        // calendar forward instead of holding the day it started on.
        $firstDay = now('Africa/Cairo')->startOfDay();

        // Two weeks ahead, not one: a patient booking next Thursday should find the
        // time, and a centre that opens its diary for a fortnight is the ordinary case.
        for ($offset = 0; $offset < 14; $offset++) {
            $day = $firstDay->copy()->addDays($offset);

            for ($hour = 9; $hour < 14; $hour++) {
                $startsAt = $day->copy()->setTime($hour, 0)->utc();

                $exists = DB::table('appointment_slots')
                    ->where('provider_id', $this->providerId)
                    ->where('offering_id', $offeringId)
                    ->where('starts_at', $startsAt->toDateTimeString())
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::table('appointment_slots')->insert([
                    'id' => (string) Str::uuid(),
                    'provider_id' => $this->providerId,
                    'branch_id' => $this->branchId,
                    'offering_id' => $offeringId,
                    'schedule_version' => 1,
                    'starts_at' => $startsAt->toDateTimeString(),
                    'ends_at' => $startsAt->copy()->addMinutes($minutes)->toDateTimeString(),
                    'capacity' => 1,
                    'status' => 'open',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Three visits at the desk today: one waiting for arrival, one already checked in,
     * and one the doctor has started - enough for the desk to show its flow.
     */
    private function todaysAppointments(string $serviceId): void
    {
        $existing = DB::table('appointments')->where('provider_id', $this->providerId)->count();

        if ($existing > 0) {
            return;
        }

        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $this->providerId)
            ->where('provider_service_id', $serviceId)
            ->orderBy('created_at')
            ->first(['id', 'doctor_profile_id', 'price_minor', 'currency', 'duration_minutes']);

        if ($offering === null) {
            return;
        }

        $patients = [
            ['منى فؤاد', '+201000000201', 'confirmed'],
            ['أحمد سمير', '+201000000202', 'checked_in'],
            ['هدى كامل', '+201000000203', 'in_progress'],
        ];

        $day = now('Africa/Cairo')->startOfDay();

        foreach ($patients as $index => [$name, $phone, $status]) {
            // A patient signs in with a code or a number and a password; there is no
            // password of somebody else's choosing to replace, so nothing to force.
            $userId = $this->account('patient'.($index + 1).'@clinicflow.test', $name, $phone, false);

            $patientId = DB::table('patients')->where('user_id', $userId)->value('id');

            if (! is_string($patientId)) {
                $patientId = (string) Str::uuid();

                DB::table('patients')->insert([
                    'id' => $patientId,
                    'user_id' => $userId,
                    'display_name' => $name,
                    'phone' => $phone,
                    'locale' => 'ar',
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $startsAt = $day->copy()->addHours(10 + $index)->utc();

            DB::table('appointments')->insert([
                'id' => (string) Str::uuid(),
                'booking_reference' => 'CF-'.strtoupper(Str::random(6)),
                'provider_id' => $this->providerId,
                'branch_id' => $this->branchId,
                'patient_id' => $patientId,
                'doctor_profile_id' => (string) $offering->doctor_profile_id,
                'offering_id' => (string) $offering->id,
                'slot_id' => null,
                'booking_mode' => 'instant',
                'booking_channel' => 'web',
                'starts_at' => $startsAt->toDateTimeString(),
                'ends_at' => $startsAt->copy()->addMinutes((int) $offering->duration_minutes)->toDateTimeString(),
                'duration_minutes' => (int) $offering->duration_minutes,
                'price_minor' => (int) $offering->price_minor,
                'currency' => (string) $offering->currency,
                'status' => $status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
