<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * What a deployment seeds by default.
 *
 * The product is one centre per deployment, so the seed is that centre. Its name comes from
 * the deployment (CLINIC_NAME) or is a demonstration name the platform settings rename.
 * with its branch, its manager and receptionist, its doctors and their services, a
 * published week and today's visits. The platform administrator is seeded too, but it
 * is an internal account: the web surface has no platform layer to sign in to.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PlatformAdminSeeder::class);
        $this->call(ClinicSeeder::class);
    }
}
