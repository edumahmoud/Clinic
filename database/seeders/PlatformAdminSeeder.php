<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The first platform administrator, seeded once.
 *
 * Someone has to hold platform authority before any screen can hand it out, and no
 * route grants it - so it is written here, from the deployment's own configuration,
 * and only while no active platform administrator exists. Running the seeder again
 * changes nothing; a second administrator is a deliberate act by the first one.
 *
 * An address that already has an account keeps its password: the seeder grants the
 * role and does not silently replace a credential that belongs to somebody.
 */
final class PlatformAdminSeeder extends Seeder
{
    public function run(): void
    {
        $exists = DB::table('platform_role_assignments')
            ->where('role', 'platform_admin')
            ->where('status', 'active')
            ->whereNull('revoked_at')
            ->exists();

        if ($exists) {
            $this->command?->info('A platform administrator already exists; nothing was seeded.');

            return;
        }

        $email = Str::lower(trim((string) config('platform.admin_email')));
        $password = (string) config('platform.admin_password');

        if ($email === '' || $password === '') {
            $this->command?->warn(
                'PLATFORM_ADMIN_EMAIL and PLATFORM_ADMIN_PASSWORD are not set; no platform administrator was seeded.'
            );

            return;
        }

        $now = now();
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $user = User::query()->create([
                'name' => (string) config('platform.admin_name'),
                'email' => $email,
                'password' => Hash::make($password),
                'account_status' => 'active',
            ]);
        } else {
            $this->command?->warn('The address already has an account; its password was left unchanged.');
        }

        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => (string) $user->id,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->command?->info('Platform administrator seeded for '.$email);
    }
}
