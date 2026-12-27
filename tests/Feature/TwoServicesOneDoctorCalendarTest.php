<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A doctor who sells two services in one branch keeps both calendars.
 *
 * The week is the doctor's in the branch, so publishing it through one service
 * publishes it for all of them: the other service must come out of the publish
 * with times on it, not with an empty calendar and a week that says published.
 */
final class TwoServicesOneDoctorCalendarTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_publishing_one_service_fills_the_other_service_too(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);

        $consult = $this->makeService($provider, 'CONSULT');
        $followUp = $this->makeService($provider, 'FOLLOW');
        $consultOffering = $this->makeOffering($provider, $branch, $doctor, $consult);
        $followOffering = $this->makeOffering($provider, $branch, $doctor, $followUp);

        // The second service was published and generated earlier.
        $this->makeSchedule($provider, $followOffering, 1);
        $this->makeSlot($provider, $branch, $followOffering, 1, '2027-08-02 10:00:00');

        // The clinic now publishes a week through the first service.
        $this->withToken(
            (string) User::query()->findOrFail($this->supervisorFor($provider))->createToken('calendar-test')->plainTextToken
        );

        $this->postJson('/api/v1/providers/'.$provider.'/offerings/'.$consultOffering.'/schedule', [
            'timezone' => 'Africa/Cairo',
            'rules' => [
                ['weekday' => 1, 'local_start' => '09:00', 'local_end' => '11:00'],
            ],
        ])->assertCreated();

        // The service that was not published is not left empty: the week is the
        // doctor's here, so it was generated for every service he sells.
        $followSlots = DB::table('appointment_slots')
            ->where('offering_id', $followOffering)
            ->where('status', 'open')
            ->where('starts_at', '>', now())
            ->count();

        $this->assertGreaterThan(0, $followSlots, 'the second service kept its calendar');

        // And the week this publish withdrew says so on its own record.
        $this->assertDatabaseHas('provider_audit_log', [
            'provider_id' => $provider,
            'action' => 'schedule.retired',
            'entity_id' => DB::table('doctor_schedules')
                ->where('provider_id', $provider)
                ->where('offering_id', $followOffering)
                ->value('id'),
        ]);
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }
}
