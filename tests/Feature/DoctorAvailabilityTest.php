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
 * A doctor's week: which days, the window on each, and how long a visit is.
 *
 * The clinic writes it once per branch and every offering of that doctor in the branch
 * follows, because a visit is the doctor's time and not the service's.
 */
final class DoctorAvailabilityTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_clinic_sets_the_week_and_the_slots_follow_it(): void
    {
        $context = $this->context();
        $this->authenticate($context['member']);

        $day = CarbonImmutable::now('Africa/Cairo')->addDays(3);

        $response = $this->putJson("/api/v1/providers/{$context['provider']}/doctors/{$context['doctor']}/availability", [
            'branch_id' => $context['branch'],
            'consultation_duration_minutes' => 20,
            'days' => [
                ['weekday' => $day->dayOfWeek, 'from' => '09:00', 'to' => '11:00'],
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('consultation_duration_minutes', 20);
        $response->assertJsonPath('branches.0.branch_id', $context['branch']);
        $response->assertJsonPath('branches.0.days.0.weekday', $day->dayOfWeek);
        $response->assertJsonPath('branches.0.days.0.from', '09:00');
        $response->assertJsonPath('branches.0.days.0.to', '11:00');

        $this->assertSame(
            20,
            (int) DB::table('doctor_profiles')->where('id', $context['doctor'])->value('consultation_duration_minutes')
        );

        // Two hours in twenty-minute visits is six slots on that day, not four
        // half-hours. The same weekday recurs later in the generated month, so the
        // count is taken for the day the test asked for.
        $dayStart = $day->setTime(0, 0)->utc();
        $dayEnd = $day->setTime(23, 59)->utc();

        $slots = DB::table('appointment_slots')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['offering'])
            ->where('status', 'open')
            ->whereBetween('starts_at', [$dayStart->toDateTimeString(), $dayEnd->toDateTimeString()])
            ->count();

        $this->assertSame(6, $slots);
    }

    public function test_the_doctor_picks_a_card_colour_from_the_palette(): void
    {
        $context = $this->context();
        $this->authenticate($context['member']);

        $day = CarbonImmutable::now('Africa/Cairo')->addDays(2);

        $response = $this->putJson("/api/v1/providers/{$context['provider']}/doctors/{$context['doctor']}/availability", [
            'branch_id' => $context['branch'],
            'card_color' => '#F18357',
            'days' => [
                ['weekday' => $day->dayOfWeek, 'from' => '10:00', 'to' => '12:00'],
            ],
        ]);

        $response->assertOk()->assertJsonPath('card_color', '#F18357');

        $this->assertSame(
            '#F18357',
            DB::table('doctor_profiles')->where('id', $context['doctor'])->value('card_color')
        );

        $offerings = $this->getJson("/api/v1/marketplace/providers/{$context['provider']}/offerings");
        $offerings->assertOk();
        $offerings->assertJsonPath('offerings.0.doctor_card_color', '#F18357');
        $offerings->assertJsonPath('offerings.0.doctor.card_color', '#F18357');
    }

    public function test_a_colour_outside_the_palette_is_refused(): void
    {
        $context = $this->context();
        $this->authenticate($context['member']);

        $this->putJson("/api/v1/providers/{$context['provider']}/doctors/{$context['doctor']}/availability", [
            'branch_id' => $context['branch'],
            'card_color' => '#123456',
            'days' => [
                ['weekday' => 1, 'from' => '09:00', 'to' => '10:00'],
            ],
        ])->assertStatus(422);

        $this->assertNull(DB::table('doctor_profiles')->where('id', $context['doctor'])->value('card_color'));
    }

    public function test_a_window_that_ends_before_it_starts_is_refused(): void
    {
        $context = $this->context();
        $this->authenticate($context['member']);

        $this->putJson("/api/v1/providers/{$context['provider']}/doctors/{$context['doctor']}/availability", [
            'branch_id' => $context['branch'],
            'days' => [
                ['weekday' => 1, 'from' => '17:00', 'to' => '09:00'],
            ],
        ])->assertStatus(422);
    }

    /**
     * @return array{provider: string, branch: string, service: string, doctor: string, offering: string, patient: string, member: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctorUser = $this->makeUser();
        $this->makeMembership($provider, $doctorUser);
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        // The clinic writes the week: a member holding the `staff` grant, which is the
        // door the publish route keeps.
        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'staff');

        // The desk holds `operations`, which is booking work, not the doctor's hours.
        $desk = $this->makeUser();
        $deskMembership = $this->makeMembership($provider, $desk);
        $this->makeCapabilityGrant($provider, $deskMembership, 'operations');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'offering' => $offering,
            'patient' => $this->makePatient(),
            'member' => $member,
            'desk' => $desk,
        ];
    }

    public function test_the_doctor_cannot_write_their_own_week(): void
    {
        $context = $this->context();
        $this->authenticate($context['doctor_user']);

        $this->putJson("/api/v1/providers/{$context['provider']}/doctors/{$context['doctor']}/availability", [
            'branch_id' => $context['branch'],
            'days' => [
                ['weekday' => 1, 'from' => '09:00', 'to' => '11:00'],
            ],
        ])->assertForbidden();

        $this->assertSame(0, DB::table('doctor_schedules')->count());
    }

    public function test_the_desk_cannot_write_a_doctors_week(): void
    {
        $context = $this->context();
        $this->authenticate($context['desk']);

        $this->putJson("/api/v1/providers/{$context['provider']}/doctors/{$context['doctor']}/availability", [
            'branch_id' => $context['branch'],
            'days' => [
                ['weekday' => 1, 'from' => '09:00', 'to' => '11:00'],
            ],
        ])->assertForbidden();
    }

    public function test_the_doctor_can_still_read_their_week(): void
    {
        $context = $this->context();
        $this->authenticate($context['member']);

        $this->putJson("/api/v1/providers/{$context['provider']}/doctors/{$context['doctor']}/availability", [
            'branch_id' => $context['branch'],
            'days' => [
                ['weekday' => 2, 'from' => '09:00', 'to' => '11:00'],
            ],
        ])->assertOk();

        $this->authenticate($context['doctor_user']);

        $this->getJson("/api/v1/providers/{$context['provider']}/doctors/{$context['doctor']}/availability")
            ->assertOk()
            ->assertJsonPath('branches.0.days.0.from', '09:00');
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('doctor-availability')->plainTextToken);
    }
}
