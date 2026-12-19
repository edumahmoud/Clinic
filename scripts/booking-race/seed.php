<?php

declare(strict_types=1);

/**
 * Rows for the race: one clinic, one doctor, one slot, and the people who will fight
 * over it. Written straight to the database and committed, because every racer is a
 * separate process and a separate connection: uncommitted rows are invisible to them.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$now = now();
$provider = (string) Str::uuid();
$branch = (string) Str::uuid();
$service = (string) Str::uuid();
$doctorUser = (string) Str::uuid();
$doctor = (string) Str::uuid();
$offering = (string) Str::uuid();
$schedule = (string) Str::uuid();
$slot = (string) Str::uuid();
$clinicUser = (string) Str::uuid();

$patients = [];

DB::table('providers')->insert([
    'id' => $provider,
    'display_name' => 'Race Clinic',
    'legal_name' => 'Race Clinic',
    'provider_type' => 'clinic',
    'country_code' => 'EG',
    'default_currency' => 'EGP',
    'status' => 'active',
    'created_at' => $now,
    'updated_at' => $now,
]);

DB::table('branches')->insert([
    'id' => $branch,
    'provider_id' => $provider,
    'code' => 'MAIN',
    'name' => 'Race Branch',
    'timezone' => 'Africa/Cairo',
    'status' => 'active',
    'created_at' => $now,
    'updated_at' => $now,
]);

DB::table('users')->insert([
    'id' => $clinicUser,
    'name' => 'Race Manager',
    'email' => 'race.manager.'.Str::lower(Str::random(6)).'@example.test',
    'account_status' => 'active',
    'phone_verified_at' => $now,
    'created_at' => $now,
    'updated_at' => $now,
]);

DB::table('users')->insert([
    'id' => $doctorUser,
    'name' => 'Race Doctor',
    'email' => 'race.doctor.'.Str::lower(Str::random(6)).'@example.test',
    'account_status' => 'active',
    'phone_verified_at' => $now,
    'created_at' => $now,
    'updated_at' => $now,
]);

DB::table('doctor_profiles')->insert([
    'id' => $doctor,
    'user_id' => $doctorUser,
    'licence_number' => (string) random_int(1000000, 9999999),
    'status' => 'active',
    'created_at' => $now,
    'updated_at' => $now,
]);

DB::table('provider_services')->insert([
    'id' => $service,
    'provider_id' => $provider,
    'code' => 'CONSULT',
    'name_ar' => 'استشارة',
    'name_en' => 'Consultation',
    'default_duration_minutes' => 30,
    'status' => 'active',
    'created_at' => $now,
    'updated_at' => $now,
]);

DB::table('doctor_service_branches')->insert([
    'id' => $offering,
    'provider_id' => $provider,
    'doctor_profile_id' => $doctor,
    'provider_service_id' => $service,
    'branch_id' => $branch,
    'booking_mode' => 'instant',
    'duration_minutes' => 30,
    'price_minor' => 25000,
    'currency' => 'EGP',
    'collection_policy' => 'pay_at_clinic',
    'status' => 'active',
    'created_at' => $now,
    'updated_at' => $now,
]);

DB::table('doctor_schedules')->insert([
    'id' => $schedule,
    'provider_id' => $provider,
    'offering_id' => $offering,
    'schedule_version' => 1,
    'timezone' => 'Africa/Cairo',
    'status' => 'published',
    'created_at' => $now,
    'updated_at' => $now,
]);

DB::table('appointment_slots')->insert([
    'id' => $slot,
    'provider_id' => $provider,
    'branch_id' => $branch,
    'offering_id' => $offering,
    'schedule_version' => 1,
    'starts_at' => $now->copy()->addDays(2)->setTime(9, 0)->utc(),
    'ends_at' => $now->copy()->addDays(2)->setTime(9, 30)->utc(),
    'capacity' => 1,
    'status' => 'open',
]);

for ($index = 0; $index < 20; $index++) {
    $userId = (string) Str::uuid();
    $patientId = (string) Str::uuid();

    DB::table('users')->insert([
        'id' => $userId,
        'name' => 'Racer '.$index,
        'phone' => '+2010000'.str_pad((string) $index, 5, '0', STR_PAD_LEFT),
        'account_status' => 'active',
        'phone_verified_at' => $now,
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    DB::table('patients')->insert([
        'id' => $patientId,
        'user_id' => $userId,
        'display_name' => 'Racer '.$index,
        'phone' => '+2010000'.str_pad((string) $index, 5, '0', STR_PAD_LEFT),
        'locale' => 'ar',
        'status' => 'active',
        'created_at' => $now,
        'updated_at' => $now,
    ]);

    $patients[] = ['user' => $userId, 'patient' => $patientId];
}

echo json_encode([
    'provider' => $provider,
    'slot' => $slot,
    'clinic_user' => $clinicUser,
    'patients' => $patients,
], JSON_THROW_ON_ERROR), PHP_EOL;
