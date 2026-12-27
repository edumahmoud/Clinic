<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A doctor who sells two services in one branch keeps two calendars.
 *
 * Publishing a week for one of them must not take the other off the patient's
 * screen: the week that answers for an offering is the one published for that
 * offering, not the newest week the doctor happens to have in the branch.
 */
final class TwoServicesOneDoctorCalendarTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_publishing_one_service_leaves_the_other_on_the_calendar(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);

        $consult = $this->makeService($provider, 'CONSULT');
        $followUp = $this->makeService($provider, 'FOLLOW');
        $consultOffering = $this->makeOffering($provider, $branch, $doctor, $consult);
        $followOffering = $this->makeOffering($provider, $branch, $doctor, $followUp);

        // The second service has its week and a free time on it.
        $this->makeSchedule($provider, $followOffering, 1);
        $followSlot = $this->makeSlot(
            $provider,
            $branch,
            $followOffering,
            1,
            '2027-08-02 10:00:00'
        );

        // The first service is published, then published again: the second
        // version is the newest week the doctor has in this branch.
        $this->makeSchedule($provider, $consultOffering, 1);
        $this->makeSlot($provider, $branch, $consultOffering, 1, '2027-08-02 09:00:00');
        $this->makeSchedule($provider, $consultOffering, 2);
        $this->makeSlot($provider, $branch, $consultOffering, 2, '2027-08-02 09:30:00');

        $patientUser = $this->makeUser();
        $this->withToken(
            (string) User::query()->findOrFail($patientUser)->createToken('calendar-test')->plainTextToken
        );

        $answer = $this->getJson(
            '/api/v1/marketplace/offerings/'.$followOffering.'/availability?from=2027-08-02&to=2027-08-02'
        );

        $answer->assertOk();

        $ids = array_map(
            static fn (array $slot): string => (string) $slot['id'],
            (array) $answer->json('slots')
        );

        $this->assertContains(
            $followSlot,
            $ids,
            'publishing a week for one service must not hide the other service'
        );
    }
}
