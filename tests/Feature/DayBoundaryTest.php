<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A day at the centre is the centre's day, not Greenwich's.
 *
 * The console asks the day list for the branch's own date. The centre keeps Cairo time,
 * two hours ahead of UTC, so between midnight and two in the morning the centre is
 * already on a date that UTC has not reached: read as a UTC day, the ask returns nothing
 * for a day that has visits on it. These tests sit at the two edges of the centre's day
 * and at the first hour of the next one, and none of them pins the clock - the day they
 * ask about is the day the centre is actually living in when the suite runs.
 */
final class DayBoundaryTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_visit_half_past_midnight_at_the_centre_is_on_its_day(): void
    {
        $context = $this->context('00:30');

        $this->actAs($context);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from='.$context['day'].'&to='.$context['day'])
            ->assertOk()
            ->assertJsonPath('data.0.id', $context['appointment']);
    }

    public function test_a_visit_half_past_eleven_at_the_centre_is_on_the_same_day(): void
    {
        $context = $this->context('23:30');

        $this->actAs($context);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from='.$context['day'].'&to='.$context['day'])
            ->assertOk()
            ->assertJsonPath('data.0.id', $context['appointment']);
    }

    public function test_a_visit_after_midnight_at_the_centre_is_not_on_the_day_before(): void
    {
        // Half past one the next morning, at the centre: still yesterday in UTC until two.
        $context = $this->context('01:30', days: 1);

        $this->actAs($context);

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from='.$context['day'].'&to='.$context['day'])
            ->assertOk();

        $ids = array_column($response->json('data'), 'id');
        $this->assertNotContains($context['appointment'], $ids, 'a visit on the next day is not on this one');
    }

    /**
     * A centre, and one visit at a named hour of a named day in its own time.
     *
     * @return array<string, string>
     */
    private function context(string $hour, int $days = 0): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();

        $cairo = new \DateTimeZone('Africa/Cairo');
        $day = (new \DateTimeImmutable('today', $cairo))->modify('+'.$days.' day')->format('Y-m-d');
        $startsAt = new \DateTimeImmutable($day.' '.$hour.':00', $cairo);

        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $startsAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $startsAt->modify('+30 minutes')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        );

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'patient' => $patient,
            'appointment' => $appointment,
            // The day the centre is living in, which is the day the console asks about.
            'day' => (new \DateTimeImmutable('today', $cairo))->format('Y-m-d'),
            'member' => $this->makeUser(),
        ];
    }

    /** @param array<string, string> $context */
    private function actAs(array $context): void
    {
        $membership = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');
        $this->makeCapabilityGrant($context['provider'], $membership, 'booking');

        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($context['member']);

        $this->withToken((string) $user->createToken('day-boundary')->plainTextToken);
    }
}
