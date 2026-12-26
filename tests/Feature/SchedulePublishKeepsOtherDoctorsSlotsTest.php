<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * One doctor's week is his own.
 *
 * A centre writes its doctors' weeks one after another, and each save publishes that
 * doctor's week and regenerates his slots. The withdrawal that goes with a republished
 * week reaches only the weeks it retired - and a doctor publishing his first week
 * retires none, which is the case that used to reach everything: the withdrawal query,
 * built from an empty set, lost its only condition and cancelled every open future slot
 * the centre had. Saving the second doctor's hours emptied the first doctor's diary.
 */
final class SchedulePublishKeepsOtherDoctorsSlotsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_publishing_one_doctors_week_leaves_the_others_bookable(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $firstDoctor = $this->makeDoctorProfile($this->makeUser());
        $firstOffering = $this->makeOffering($provider, $branch, $firstDoctor, $service);

        $secondDoctor = $this->makeDoctorProfile($this->makeUser());
        $secondOffering = $this->makeOffering($provider, $branch, $secondDoctor, $service);

        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'staff');

        // The same door the console's week editor uses: a staff member's own token.
        $user = User::query()->findOrFail($member);
        $this->withToken((string) $user->createToken('schedule-publish')->plainTextToken);

        $day = CarbonImmutable::now('Africa/Cairo')->addDays(3);

        $week = [
            'branch_id' => $branch,
            'consultation_duration_minutes' => 30,
            'days' => [
                ['weekday' => $day->dayOfWeek, 'from' => '09:00', 'to' => '11:00'],
            ],
        ];

        // The first doctor's week: his slots are the ones a second publish must not touch.
        $this->putJson("/api/v1/providers/{$provider}/doctors/{$firstDoctor}/availability", $week)
            ->assertOk();

        // The same weekday recurs across the month the generator writes, so the
        // number is the day's four half-hour visits times the days it lands on; what
        // matters here is that it is not nothing, and that it survives the next save.
        $openForFirst = $this->openSlots($provider, $firstOffering);
        $this->assertGreaterThanOrEqual(4, $openForFirst, 'the first doctor has slots to lose');

        // The second doctor publishes his first week: nothing of his is retired, and
        // nothing of the first doctor's may be withdrawn.
        $this->putJson("/api/v1/providers/{$provider}/doctors/{$secondDoctor}/availability", $week)
            ->assertOk();

        $this->assertSame(
            $openForFirst,
            $this->openSlots($provider, $firstOffering),
            'the first doctor keeps every slot he had after the second doctor publishes',
        );
        $this->assertGreaterThanOrEqual(
            4,
            $this->openSlots($provider, $secondOffering),
            'the second doctor got his own',
        );
    }

    private function openSlots(string $providerId, string $offeringId): int
    {
        return DB::table('appointment_slots')
            ->where('provider_id', $providerId)
            ->where('offering_id', $offeringId)
            ->where('status', 'open')
            ->where('starts_at', '>', CarbonImmutable::now('UTC')->toDateTimeString())
            ->count();
    }
}
