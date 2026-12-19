<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * What a deployment seeds by default.
 *
 * Only the first platform administrator: every other account is created by a person
 * who is already signed in - a clinic manager hiring their team, a patient registering
 * themselves - so a seed that invented more would be a set of accounts nobody asked for.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PlatformAdminSeeder::class);
    }
}
