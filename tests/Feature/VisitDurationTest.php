<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Scheduling\VisitDuration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * How long a visit is, decided in one place.
 *
 * The doctor's own consultation time wins, the service's is the fallback for a doctor
 * who never set one, and the deployment's configured default is the last resort - the
 * same order the slot generator and the booking both read.
 */
final class VisitDurationTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_doctors_own_consultation_time_wins(): void
    {
        $doctor = $this->makeDoctorProfile();
        DB::table('doctor_profiles')->where('id', $doctor)->update(['consultation_duration_minutes' => 20]);

        $this->assertSame(20, app(VisitDuration::class)->forOffering($doctor, 30));
    }

    public function test_a_doctor_without_a_time_falls_back_to_the_service(): void
    {
        $doctor = $this->makeDoctorProfile();
        DB::table('doctor_profiles')->where('id', $doctor)->update(['consultation_duration_minutes' => null]);

        $this->assertSame(45, app(VisitDuration::class)->forOffering($doctor, 45));
    }

    public function test_neither_set_falls_back_to_the_configured_default(): void
    {
        config(['clinic.default_visit_minutes' => 25]);

        $this->assertSame(25, app(VisitDuration::class)->forOffering('', null));
    }
}
