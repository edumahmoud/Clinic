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
 * A single clinic, one branch, a manager, a receptionist and seven doctors with their
 * specialties. It seeds no catalogue at all: no service, no category, no price, no
 * published week. The centre's services are the centre's own - the manager adds the first
 * one from the dashboard, with its name, its letter and its picture - so a fresh install
 * comes up with an empty catalogue and nothing to book until they do. It is idempotent:
 * running it twice does not make a second clinic or a second membership.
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

        // No catalogue is seeded. Services, their letters and their pictures are the
        // centre's own: a fresh install comes up with none, and the manager adds the
        // first one - its name, the letter its references will start with, its picture -
        // from the dashboard, with no release. A deployment that seeded them once keeps
        // them, because a seeded service is a row the centre owns like any other.
        $doctors = [
            [
                'email' => 'doctor1@clinicflow.test',
                'name' => 'د. سارة عبد الرحمن',
                'phone' => '+201000000103',
                'licence' => '20260001',
                'specialty' => 'حشو وتجميل الأسنان',
                'gender' => 'female',
                'bio' => 'أخصائية حشو وتجميل الأسنان، خبرة عشر سنوات.',
            ],
            [
                'email' => 'doctor2@clinicflow.test',
                'name' => 'د. كريم منصور',
                'phone' => '+201000000104',
                'licence' => '20260002',
                'specialty' => 'تقويم الأسنان',
                'gender' => 'male',
                'bio' => 'متخصص في تقويم الأسنان للأطفال والكبار.',
            ],
            [
                'email' => 'doctor3@clinicflow.test',
                'name' => 'د. مروان الشاذلي',
                'phone' => '+201000000105',
                'licence' => '20260003',
                'specialty' => 'جراحة الفم والأسنان',
                'gender' => 'male',
                'bio' => 'جراح فم وأسنان، خلع جراحي وجراحات اللثة.',
            ],
            [
                'email' => 'doctor4@clinicflow.test',
                'name' => 'د. نهى عادل',
                'phone' => '+201000000106',
                'licence' => '20260004',
                'specialty' => 'تركيبات الأسنان',
                'gender' => 'female',
                'bio' => 'أخصائية تركيبات وتيجان وجسور.',
            ],
            [
                'email' => 'doctor5@clinicflow.test',
                'name' => 'د. طارق حسّان',
                'phone' => '+201000000107',
                'licence' => '20260005',
                'specialty' => 'علاج جذور الأسنان',
                'gender' => 'male',
                'bio' => 'متخصص في علاج الجذور واللب.',
            ],
            [
                'email' => 'doctor6@clinicflow.test',
                'name' => 'د. هبة سليم',
                'phone' => '+201000000108',
                'licence' => '20260006',
                'specialty' => 'أسنان الأطفال',
                'gender' => 'female',
                'bio' => 'طبيبة أسنان أطفال، تعامل هادئ مع الأطفال.',
            ],
            [
                'email' => 'doctor7@clinicflow.test',
                'name' => 'د. أحمد فتحي',
                'phone' => '+201000000109',
                'licence' => '20260007',
                'specialty' => 'طب أسنان عام',
                'gender' => 'male',
                'bio' => 'طب أسنان عام: كشف وحشو ومتابعة.',
            ],
        ];

        foreach ($doctors as $doctor) {
            $userId = $this->account($doctor['email'], $doctor['name'], $doctor['phone']);
            $this->membership($userId, 'doctor', ['clinical', 'operations']);
            $this->doctorProfile($userId, $doctor);
        }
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

}
