<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bootstrap for the first platform administrator.
 *
 * Platform authority cannot be granted over HTTP by definition — someone has to hold
 * it first — so the first grant is a deliberate operator action on the server.
 */
final class GrantPlatformAdmin extends Command
{
    protected $signature = 'platform:grant-admin {email : The account to grant}';

    protected $description = 'Grant the platform_admin role to an existing account';

    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('No account with that email.');

            return self::FAILURE;
        }

        $existing = DB::table('platform_role_assignments')
            ->where('user_id', $user->id)
            ->where('role', 'platform_admin')
            ->first();

        $now = now();

        if ($existing !== null) {
            DB::table('platform_role_assignments')
                ->where('id', (string) ((array) $existing)['id'])
                ->update([
                    'status' => 'active',
                    'revoked_at' => null,
                    'ends_at' => null,
                    'updated_at' => $now,
                ]);

            $this->info('Platform admin grant reactivated for '.$email);

            return self::SUCCESS;
        }

        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->info('Platform admin granted to '.$email);

        return self::SUCCESS;
    }
}
