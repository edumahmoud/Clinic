<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The one centre a deployment serves: عيادة النور.
 *
 * A single clinic, one branch, a manager and a receptionist, two doctors with their
 * services, a published week and its slots, and a handful of today's appointments so
 * the desk has something to work. It is idempotent: running it twice does not make a
 * second clinic.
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
        $this->password = (string) (env('CLINIC_SEED_PASSWORD') ?: 'ClinicFlow!2026');

        $this->providerId = $this->provider();
        $this->branchId = $this->branch();

        $manager = $this->account('manager@clinicflow.test', 'مدير العيادة', '+201000000101', 'provider_supervisor');
        $this->membership($manager, 'provider_supervisor', ['staff', 'operations', 'reports', 'finance']);

        $reception = $this->account('reception@clinicflow.test', 'استقبال العيادة', '+201000000102', 'booking_employee');
        $this->membership($reception, 'booking_employee', ['operations', 'finance']);

        $doctors = [
            ['doctor1@clinicflow.test', 'د. سارة عبد الرحمن', '+201000000103', 'أخصائي باطنة'],
            ['doctor2@clinicflow.test', 'د. كريم منصور', '+201000000104', 'أخصائي أطفال'],
        ];

        $service = $this->service();

        foreach ($doctors as $index => [$email, $name, $phone, $specialty]) {
            $userId = $this->account($email, $name, $phone, 'doctor');
            $this->membership($userId, 'doctor', ['clinical', 'operations']);
            $doctorId = $this->doctorProfile($userId, $specialty);
            $offeringId = $this->offering($doctorId, $service, $index);
            $this->week($offeringId);
            $this->slots($offeringId);
        }

        $this->todaysAppointments();
    }

    private function provider(): string
    {
        $existing = DB::table('providers')->where('display_name', 'عيادة النور')->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('providers')->insert([
            'id' => $id,
            'provider_type' => 'clinic',
            'legal_name' => 'عيادة النور',
            'display_name' => 'عيادة النور',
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
            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('branches')->insert([
            'id' => $id,
            'provider_id' => $this->providerId,
            'code' => 'MAIN',
            'name' => 'الفرع الرئيسي',
            'country_code' => 'EG',
            'timezone' => 'Africa/Cairo',
            'status' => 'active',
        ]);

        return $id;
    }

    private function account(string $email, string $name, string $phone, string $role): string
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
            'phone_verified_at' => $role === 'provider_supervisor' ? $now : null,
            'password' => Hash::make($this->password),
            'account_status' => 'active',
            'password_change_required' => true,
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

        foreach ($capabilities as $capability) {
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

    private function doctorProfile(string $userId, string $specialty): string
    {
        $existing = DB::table('doctor_profiles')->where('user_id', $userId)->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();
        $now = now();

        DB::table('doctor_profiles')->insert([
            'id' => $id,
            'user_id' => $userId,
            'specialty' => $specialty,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('doctor_provider_affiliations')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $this->providerId,
            'doctor_profile_id' => $id,
            'branch_id' => $this->branchId,
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }

    private function service(): string
    {
        $existing = DB::table('provider_services')
            ->where('provider_id', $this->providerId)
            ->where('service_code', 'CONSULT')
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('provider_services')->insert([
            'id' => $id,
            'provider_id' => $this->providerId,
            'service_code' => 'CONSULT',
            'name_ar' => 'كشف',
            'name_en' => 'Consultation',
            'default_duration_minutes' => 30,
            'status' => 'active',
        ]);

        return $id;
    }

    private function offering(string $doctorId, string $serviceId, int $index): string
    {
        $existing = DB::table('doctor_service_branches')
            ->where('provider_id', $this->providerId)
            ->where('doctor_profile_id', $doctorId)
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
            'provider_service_id' => $serviceId,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => $index === 0 ? 30000 : 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
        ]);

        return $id;
    }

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

    private function slots(string $offeringId): void
    {
        $day = now('Africa/Cairo')->startOfDay();

        for ($offset = 0; $offset < 7; $offset++) {
            $date = $day->addDays($offset);

            for ($hour = 9; $hour < 14; $hour++) {
                $startsAt = $date->setTime($hour, 0)->utc();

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
                    'ends_at' => $startsAt->addMinutes(30)->toDateTimeString(),
                    'capacity' => 1,
                    'status' => 'open',
                ]);
            }
        }
    }

    /**
     * Three visits at the desk today: one waiting for arrival, one already checked in,
     * and one the doctor has started - enough for the desk to show its flow.
     */
    private function todaysAppointments(): void
    {
        $existing = DB::table('appointments')->where('provider_id', $this->providerId)->count();

        if ($existing > 0) {
            return;
        }

        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $this->providerId)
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
            $userId = $this->account('patient'.($index + 1).'@clinicflow.test', $name, $phone, 'patient');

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

            $startsAt = $day->addHours(10 + $index)->utc();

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
                'ends_at' => $startsAt->addMinutes((int) $offering->duration_minutes)->toDateTimeString(),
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
