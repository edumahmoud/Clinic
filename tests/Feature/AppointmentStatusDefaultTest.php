<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A visit inserted without a status is confirmed.
 *
 * Approval is retired as a product, so `pending_approval` is a state nothing can leave:
 * the transition table keeps approve and reject for rows written before the decision and
 * no route offers either. The column's default was still that state, which is one insert
 * away from a booking the clinic can only cancel or move. This is the insert.
 */
final class AppointmentStatusDefaultTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_visit_inserted_without_a_status_comes_back_confirmed(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();

        $id = (string) Str::uuid();

        // Deliberately no `status` key: the row is whatever the column says it is.
        DB::table('appointments')->insert([
            'id' => $id,
            'booking_reference' => 'T-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
            'provider_id' => $provider,
            'branch_id' => $branch,
            'patient_id' => $patient,
            'doctor_profile_id' => $doctor,
            'offering_id' => $offering,
            'slot_id' => null,
            'booking_mode' => 'instant',
            'booking_channel' => 'web',
            'starts_at' => '2027-03-01 09:00:00',
            'ends_at' => '2027-03-01 09:30:00',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
        ]);

        $this->assertSame(
            'confirmed',
            DB::table('appointments')->where('id', $id)->value('status'),
        );
    }
}
