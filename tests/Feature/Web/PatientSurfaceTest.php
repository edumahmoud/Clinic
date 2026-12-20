<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The patient's surface is the app.
 *
 * The three patient paths stay reachable so an old link is not a dead end, but each one
 * lands on the notice that says where patients belong, and the notice is public.
 */
final class PatientSurfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_patient_path_points_at_the_app_notice(): void
    {
        $this->get('/patient/login')->assertRedirect('/patient/app');
        $this->get('/patient/book')->assertRedirect('/patient/app');
        $this->get('/patient/appointments')->assertRedirect('/patient/app');
    }

    public function test_the_notice_is_public_and_says_where_patients_go(): void
    {
        $this->get('/patient/app')
            ->assertOk()
            ->assertSee(__('app.patient_app.title'))
            ->assertSee(__('app.patient_app.download'));
    }
}
