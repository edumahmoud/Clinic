<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PlatformAdminGrant;
use Illuminate\Console\Command;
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

        app(PlatformAdminGrant::class)->grant((string) $user->id);

        $this->info('Platform admin granted to '.$email);

        return self::SUCCESS;
    }
}
