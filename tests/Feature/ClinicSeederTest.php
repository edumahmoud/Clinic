<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\ClinicSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * What a fresh install comes up with.
 *
 * The centre, its branch, the manager, the desk and the doctors - and no catalogue at
 * all. Services are the centre's own: the manager adds the first one from the console,
 * with its name, the letter its references start with and its picture. A seed that
 * invented services put the code back in charge of what a clinic sells.
 */
final class ClinicSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fresh_install_seeds_the_centre_and_no_catalogue(): void
    {
        $this->seed(ClinicSeeder::class);

        $this->assertSame(1, DB::table('providers')->count());
        $this->assertSame(1, DB::table('branches')->count());
        $this->assertGreaterThanOrEqual(3, DB::table('provider_memberships')->count());

        // Nothing to sell, nothing to book, and nothing that assumes a service exists.
        $this->assertSame(0, DB::table('provider_services')->count());
        $this->assertSame(0, DB::table('service_categories')->count());
        $this->assertSame(0, DB::table('doctor_service_branches')->count());
        $this->assertSame(0, DB::table('appointment_slots')->count());
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_seeding_twice_makes_no_second_centre(): void
    {
        $this->seed(ClinicSeeder::class);
        $this->seed(ClinicSeeder::class);

        $this->assertSame(1, DB::table('providers')->count());
        $this->assertSame(1, DB::table('branches')->count());
        $this->assertSame(0, DB::table('provider_services')->count());
    }
}
