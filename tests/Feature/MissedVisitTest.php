<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\OutboxDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A visit that did not happen.
 *
 * Two things follow from a no-show and nothing else: the patient is told, when there is an
 * account to tell, and the visit leaves the appointment views. The archive is where it
 * stays readable - it is a record for settling a dispute, not a row to work from.
 *
 * A patient with no account gets nothing at all. The centre is not told in their place:
 * its own record is not news to it, and a notice to the desk would be a message about a
 * message that was never sent.
 */
final class MissedVisitTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_patient_is_told_the_visit_was_missed_and_the_desk_is_not(): void
    {
        $context = $this->context();
        $patientUser = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $patientUser]);

        $this->actAs($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/no-show', ['reason' => 'did not arrive'])
            ->assertOk()
            ->assertJsonPath('status', 'no_show');

        $event = DB::table('outbox_events')->where('aggregate_id', $context['appointment'])->where('event_type', 'appointment.no_show')->first();
        $this->assertNotNull($event);

        $recipients = json_decode((string) $event->recipients, true);
        $this->assertSame([$patientUser], $recipients, 'the patient hears it; the centre does not hear it in their place');

        app(OutboxDispatcher::class)->dispatchOne((string) $event->id);

        $this->assertSame(1, DB::table('notifications')->where('outbox_event_id', (string) $event->id)->where('user_id', $patientUser)->count());
        $this->assertSame(0, DB::table('notifications')->where('outbox_event_id', (string) $event->id)->where('user_id', $context['member'])->count());
    }

    public function test_a_patient_without_an_account_is_not_told_and_nobody_is_told_for_them(): void
    {
        $context = $this->context();

        $this->actAs($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/no-show', ['reason' => 'did not arrive'])
            ->assertOk();

        // No recipient means no event: the outbox drops it rather than leaving a message
        // nobody can carry.
        $this->assertSame(0, DB::table('outbox_events')->where('aggregate_id', $context['appointment'])->where('event_type', 'appointment.no_show')->count());
        $this->assertSame(0, DB::table('notifications')->count());
    }

    public function test_a_missed_visit_leaves_the_appointment_views_and_stays_readable_when_named(): void
    {
        $context = $this->context();

        $this->actAs($context);

        $day = 'from='.$context['day'].'&to='.$context['day'];
        $before = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?'.$day)->assertOk();
        throw new \RuntimeException(json_encode([
            'DIAG appointment' => DB::table('appointments')->where('id', $context['appointment'])->first(),
            'DIAG day' => $context['day'],
            'DIAG branch' => DB::table('branches')->where('id', $context['branch'])->first(),
            'DIAG ids in list' => array_column($before->json('data'), 'id'),
            'DIAG starts in list' => array_column($before->json('data'), 'starts_at'),
        ], JSON_UNESCAPED_UNICODE));

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/no-show', ['reason' => 'did not arrive'])
            ->assertOk();

        $after = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?'.$day)->assertOk();
        $this->assertNull(
            collect($after->json('data'))->firstWhere('id', $context['appointment']),
            'the day, the board and the calendar no longer draw a visit that did not happen',
        );

        $named = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?status=no_show')->assertOk();
        $this->assertNotNull(
            collect($named->json('data'))->firstWhere('id', $context['appointment']),
            'asking for it by name still answers: that is how the archive reads it',
        );
    }

    /** @return array<string, string> */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();

        // A visit that started half an hour ago: a no-show cannot be recorded before the
        // visit starts, and a visit from an earlier day is no longer on any list to leave.
        // The day is the visit's own, not "today": the server answers a day from the
        // branch's clock, and between midnight and one in the morning a visit half an hour
        // old belongs to yesterday - the test would then be asking about the wrong day.
        // The start of the branch's current hour: always in the past, always the branch's
        // own day, whatever hour the suite runs at.
        $startedAt = now()->setTimezone('Africa/Cairo')->startOfHour();
        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $startedAt->format('Y-m-d H:i:s'),
            $startedAt->copy()->addMinutes(30)->format('Y-m-d H:i:s'),
        );

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'patient' => $patient,
            'appointment' => $appointment,
            // The day the centre lives in, which is the day the API answers about.
            // The list answers a UTC day, and the visit is stored in UTC.
            'day' => $startedAt->copy()->setTimezone('UTC')->format('Y-m-d'),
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

        $this->withToken((string) $user->createToken('missed-visit')->plainTextToken);
    }
}
