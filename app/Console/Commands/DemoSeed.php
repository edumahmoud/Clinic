<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A small, fixed dataset for local screenshots and manual clicking.
 *
 * This is a development fixture, not product logic: it is refused in production, it
 * writes rows directly so it never depends on a route, and it reuses one provider code
 * so running it twice does not double the data. Passwords are the same for every run
 * because a screenshot script has to sign in.
 */
final class DemoSeed extends Command
{
    protected $signature = 'demo:seed';

    protected $description = 'Create the demo clinic, doctor, patient and a week of slots for screenshots';

    private const PROVIDER_CODE = 'DEMO-CLINIC';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('demo:seed never runs in production.');

            return self::FAILURE;
        }

        $now = now();
        $password = Hash::make('Demo!Passw0rd2026');

        $existing = DB::table('providers')->where('legal_name', self::PROVIDER_CODE)->value('id');

        if ($existing !== null) {
            DB::table('providers')->where('id', (string) $existing)->update(['status' => 'active']);
            $providerId = (string) $existing;
        } else {
            $providerId = (string) Str::uuid();

            DB::table('providers')->insert([
                'id' => $providerId,
                'provider_type' => 'clinic',
                'legal_name' => self::PROVIDER_CODE,
                'display_name' => (string) (config('clinic.name') ?: 'مركز تجريبي'),
                'country_code' => 'EG',
                'default_currency' => 'EGP',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $branchId = (string) (DB::table('branches')->where('provider_id', $providerId)->value('id') ?? '');
        if ($branchId === '') {
            $branchId = (string) Str::uuid();
            DB::table('branches')->insert([
                'id' => $branchId,
                'provider_id' => $providerId,
                'code' => 'MAIN',
                'name' => 'فرع المعادي — Maadi',
                'country_code' => 'EG',
                'timezone' => 'Africa/Cairo',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $doctorUser = $this->user('doctor@demo.clinicflow.test', 'Dr. Salma Fathy', $password, $now);
        $doctorProfile = (string) (DB::table('doctor_profiles')->where('user_id', $doctorUser)->value('id') ?? '');
        if ($doctorProfile === '') {
            $doctorProfile = (string) Str::uuid();
            DB::table('doctor_profiles')->insert([
                'id' => $doctorProfile,
                'user_id' => $doctorUser,
                'license_number' => '9911'.substr($now->format('His'), 0, 3),
                'license_authority' => 'Egyptian Medical Syndicate',
                'verification_status' => 'verified',
                'verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // No service, no offering and no slots: the catalogue is the centre's, and a demo
        // command that invented one would put back exactly what the seed stopped doing.
        // What this command still makes is a centre, a branch, a doctor and a patient to
        // sign in as; the first service is the manager's to add.
        $patientUser = $this->user('patient@demo.clinicflow.test', 'محمود رمضان', $password, $now);
        $patientId = (string) (DB::table('patients')->where('user_id', $patientUser)->value('id') ?? '');
        if ($patientId === '') {
            $patientId = (string) Str::uuid();
            DB::table('patients')->insert([
                'id' => $patientId,
                'user_id' => $patientUser,
                'display_name' => 'محمود رمضان',
                'locale' => 'ar',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $this->info(sprintf(
            'Demo data ready: provider %s, patient %s, no catalogue - add the first service in the console.',
            $providerId,
            $patientUser,
        ));
        $this->line('Sign in as patient@demo.clinicflow.test / Demo!Passw0rd2026');

        return self::SUCCESS;
    }

    private function user(string $email, string $name, string $passwordHash, \DateTimeInterface $now): string
    {
        $existing = DB::table('users')->where('email', $email)->value('id');

        if ($existing !== null) {
            DB::table('users')->where('id', (string) $existing)->update(['account_status' => 'active']);

            return (string) $existing;
        }

        $id = (string) Str::uuid();

        DB::table('users')->insert([
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'password' => $passwordHash,
            'account_status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }
}
