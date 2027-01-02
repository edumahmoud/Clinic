<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The services are the centre's and the price is the doctor's.
 *
 * A branch is where the work happens, not a second catalogue: it opens with the rows the
 * main branch already sells, and a new arrangement opens in every branch. The price is
 * the branch's own - two neighbourhoods can cost two different amounts - so an edit
 * lands on the row it was made on and leaves the others where they are. What the patient
 * still does not see is a branch with no free hour behind it.
 */
final class CentreOfferingsInEveryBranchTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_new_branch_opens_with_the_centre_s_offerings(): void
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeOffering($provider, $main, $doctor, $service);
        $this->assignDoctor($provider, $doctor, null);

        $this->authenticate($this->supervisor($provider));

        $created = $this->postJson('/api/v1/providers/'.$provider.'/branches', [
            'code' => 'SECOND',
            'name' => 'الفرع الثاني',
            'city' => 'الفيوم',
        ])->assertCreated();

        $branchId = (string) $created->json('branch_id');

        $copied = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('branch_id', $branchId)
            ->get(['doctor_profile_id', 'price_minor', 'duration_minutes', 'status'])
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $this->assertCount(1, $copied);
        $this->assertSame($doctor, $copied[0]['doctor_profile_id']);
        $this->assertSame('active', $copied[0]['status']);
    }

    public function test_an_arrangement_opens_in_every_active_branch_and_each_branch_keeps_its_price(): void
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $second = $this->makeBranch($provider, 'SECOND');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();

        // Placed in both branches: the centre's own assignment is what makes the row
        // travel, and a doctor placed in one branch stays there.
        $this->assignDoctor($provider, $doctor, [$main, $second]);

        $this->authenticate($this->supervisor($provider));

        // The doctor is the centre's before he can be sold there: an offering for a doctor
        // with no affiliation is refused, and the affiliation is what the hire writes.
        DB::table('doctor_affiliations')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'doctor_profile_id' => $doctor,
            'status' => 'active',
            'verification_status' => 'verified',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $offering = (string) $this->postJson('/api/v1/providers/'.$provider.'/offerings', [
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'branch_id' => $main,
            'duration_minutes' => 30,
            'price_minor' => 30000,
            'currency' => 'EGP',
        ])->assertCreated()->json('offering_id');

        $this->assertSame(1, DB::table('doctor_service_branches')->where('provider_id', $provider)->where('branch_id', $second)->count());

        // The row that was edited carries the new numbers, and the other branch stays on
        // the number it was sold at: an edit is not a decision about somebody else's
        // neighbourhood.
        $this->patchJson('/api/v1/providers/'.$provider.'/offerings/'.$offering, [
            'price_minor' => 35000,
            'duration_minutes' => 45,
        ])->assertOk();

        $numbers = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('doctor_profile_id', $doctor)
            ->get(['branch_id', 'price_minor', 'duration_minutes'])
            ->mapWithKeys(static fn (object $row): array => [
                ((array) $row)['branch_id'] => [(int) ((array) $row)['price_minor'], (int) ((array) $row)['duration_minutes']],
            ])
            ->all();

        $this->assertCount(2, $numbers);
        $this->assertSame([35000, 45], $numbers[$main]);
        $this->assertSame([30000, 30], $numbers[$second]);
    }

    public function test_a_new_branch_does_not_hire_a_doctor_who_works_somewhere_else(): void
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $service = $this->makeService($provider);
        $mine = $this->makeDoctorProfile();
        $elsewhere = $this->makeDoctorProfile();
        $this->makeOffering($provider, $main, $mine, $service);
        $this->makeOffering($provider, $main, $elsewhere, $service);

        $this->assignDoctor($provider, $mine, null);
        $this->assignDoctor($provider, $elsewhere, [$main]);

        $this->authenticate($this->supervisor($provider));

        $branchId = (string) $this->postJson('/api/v1/providers/'.$provider.'/branches', [
            'code' => 'THIRD',
            'name' => 'الفرع الثالث',
            'city' => 'الفيوم',
        ])->assertCreated()->json('branch_id');

        $doctors = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('branch_id', $branchId)
            ->pluck('doctor_profile_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        $this->assertSame([$mine], $doctors);
    }

    public function test_the_patient_is_not_offered_a_branch_with_no_free_hour(): void
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $second = $this->makeBranch($provider, 'SECOND');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $main, $doctor, $service);
        $this->assignDoctor($provider, $doctor, [$main]);
        $this->makeSchedule($provider, $offering, 1);
        $this->makeSlot($provider, $main, $offering, 1, '2027-06-01 09:00:00');

        // The same doctor and service in the second branch, with no week behind them.
        DB::table('doctor_service_branches')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'branch_id' => $second,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 30000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/doctors/'.$doctor.'?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-07',
        ]));

        $response->assertOk();
        $response->assertJsonCount(1, 'branches');
        $response->assertJsonPath('branches.0.branch_id', $main);
    }

    public function test_a_branch_can_hide_a_service_and_the_console_still_finds_it(): void
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $main, $doctor, $service);

        $this->authenticate($this->supervisor($provider));

        $this->patchJson('/api/v1/providers/'.$provider.'/offerings/'.$offering, [
            'status' => 'paused',
        ])->assertOk();

        // What the desk and the patient read: the row is gone.
        $shown = $this->getJson('/api/v1/providers/'.$provider.'/services')->assertOk();
        $this->assertCount(0, (array) $shown->json('offerings'));

        // What the console reads: the row is there, greyed, with the switch to bring it back.
        $console = $this->getJson('/api/v1/providers/'.$provider.'/services?include_hidden=1')->assertOk();
        $this->assertCount(1, (array) $console->json('offerings'));
        $console->assertJsonPath('offerings.0.status', 'paused');
    }

    public function test_a_service_hidden_in_a_branch_cannot_be_booked_on_an_old_slot(): void
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $main, $doctor, $service);
        $this->assignDoctor($provider, $doctor, null);
        $this->makeSchedule($provider, $offering, 1);
        $slot = $this->makeSlot($provider, $main, $offering, 1, '2027-06-01 09:00:00');
        $patient = $this->makePatient();
        $member = $this->makeUser();

        // Switched off in this branch, exactly as the console's eye does it: the row stays,
        // the hour it already had stays open, and the booking must still refuse.
        DB::table('doctor_service_branches')->where('id', $offering)->update(['status' => 'paused']);

        $result = app(BookingService::class)->book(
            $provider,
            $slot,
            $patient,
            $member,
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
        );

        $this->assertSame('offering_not_active', $result->reason);
        $this->assertSame(0, DB::table('appointments')->where('provider_id', $provider)->count());
    }

    /**
     * The centre's own assignment: the boxes in the doctor's settings, held as the
     * membership's branch-scoped grants.
     *
     * @param  array<int, string>|null  $branchIds  null is the whole centre.
     */
    private function assignDoctor(string $providerId, string $doctorProfileId, ?array $branchIds): void
    {
        $userId = (string) DB::table('doctor_profiles')->where('id', $doctorProfileId)->value('user_id');

        $membershipId = (string) DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('user_id', $userId)
            ->value('id');

        if ($membershipId === '') {
            $membershipId = $this->makeMembership($providerId, $userId);
            DB::table('provider_memberships')->where('id', $membershipId)->update(['post' => 'doctor']);
        }

        foreach ($branchIds ?? [null] as $branchId) {
            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $providerId,
                'membership_id' => $membershipId,
                'capability' => 'clinical',
                'source' => 'override',
                'branch_id' => $branchId,
                'status' => 'active',
                'starts_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function supervisor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_memberships')->where('id', $membershipId)->update(['post' => 'supervisor']);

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

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('centre-offerings-test')->plainTextToken);
    }
}
