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

        // Two hours in twenty-minute visits is six slots, not four half-hours.
        $slots = DB::table('appointment_slots')
            ->where('provider_id', $context['provider'])
            ->where('offering_id', $context['offering'])
            ->where('status', 'open')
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

    public function test_a_slot_outside_the_published_window_cannot_be_booked(): void
    {
        $context = $this->context();
        $schedule = $this->makeSchedule($context['provider'], $context['offering'], 1);

        $day = CarbonImmutable::now('Africa/Cairo')->addDays(5)->startOfDay();

        DB::table('doctor_schedule_rules')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'provider_id' => $context['provider'],
            'schedule_id' => $schedule,
            'weekday' => $day->dayOfWeek,
            'local_start' => '09:00:00',
            'local_end' => '17:00:00',
        ]);

        // 22:00 on a day the doctor works, but hours after the window closed.
        $slot = $this->makeSlot(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            1,
            $day->setTime(22, 0)->utc()->format('Y-m-d H:i:s'),
        );

        $result = (new \App\Booking\BookingService)->book(
            $context['provider'],
            $slot,
            $context['patient'],
            $context['member'],
            (string) \Illuminate\Support\Str::uuid(),
        );

        $this->assertFalse($result->isSuccess());
        $this->assertSame('outside_the_doctors_window', $result->reason);
    }

    /**
     * @return array{provider: string, branch: string, service: string, doctor: string, offering: string, patient: string, member: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'operations');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'doctor' => $doctor,
            'offering' => $offering,
            'patient' => $this->makePatient(),
            'member' => $member,
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('doctor-availability')->plainTextToken);
    }
}
