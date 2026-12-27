<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The archive: the visits that are over.
 *
 * The owner's rule (2026-12-26): a visit that has passed, and one the centre closed as a
 * no-show, disappears from every appointment screen - the day, the queue, the confirmed
 * list, the app - and is read in one place instead, open to the manager and the phone
 * line. That place answers when it was booked, when it was meant to happen, whether
 * anyone rang, and who closed it, when, and why.
 */
final class VisitArchiveTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        // A test that builds «today» and then reads it back owns the clock. The API
        // answers the day in the branch's timezone, and between midnight and two in the
        // morning in Cairo that day is not the UTC one the fixture wrote - so the visit
        // was created for one day and looked for in another. A fixed midday instant keeps
        // the two in agreement whatever hour the suite happens to run at.
        // Both clocks: `now()` is the mutable one the fixtures write with, and the
        // controller asks the immutable one for the day it is answering about. Pinning
        // one and not the other leaves the visit on one day and the question on another.
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:00:00', 'UTC'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-27 10:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_a_day_that_is_over_draws_nothing_on_the_lists(): void
    {
        $context = $this->context();
        $past = $this->pastVisit($context);

        $this->actAs($context, ['operations', 'booking']);

        $day = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from=2026-12-20&to=2026-12-20')->assertOk();

        $this->assertNull(
            collect($day->json('data'))->firstWhere('id', $past),
            'a visit from a day that is over is not a row to work from',
        );

        $today = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?from='.now()->format('Y-m-d').'&to='.now()->format('Y-m-d'))->assertOk();

        $this->assertNotNull(
            collect($today->json('data'))->firstWhere('id', $context['appointment']),
            'today is still a day to work',
        );
    }

    public function test_the_archive_answers_the_five_questions_and_is_the_phone_lines(): void
    {
        $context = $this->context();
        $past = $this->pastVisit($context);

        $this->actAs($context, ['operations', 'booking', 'calls']);

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/archive')->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $past);
        $this->assertNotNull($row, 'the archive holds the visit the lists dropped');
        $this->assertNotNull($row['booking_reference'], 'the booking number the patient reads out');
        $this->assertNotNull($row['booked_at'], 'when it was booked');
        $this->assertSame('2026-12-20 09:00:00.000000', $row['starts_at'], 'when it was meant to happen');
        $this->assertFalse($row['called'], 'nobody rang it');
        $this->assertSame('passed', $row['outcome']);
        $this->assertNull($row['closed_at'], 'nobody closed it');
    }

    public function test_a_no_show_names_who_closed_it_and_when(): void
    {
        $context = $this->context();

        $this->actAs($context, ['operations', 'booking', 'calls']);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/no-show', ['reason' => 'did not arrive'])
            ->assertOk();

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/archive')->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $context['appointment']);
        $this->assertNotNull($row, 'a no-show is archived the moment it is recorded');
        $this->assertSame('no_show', $row['outcome']);
        $this->assertSame('did not arrive', $row['closed_reason']);
        $this->assertNotNull($row['closed_at']);
        $this->assertNotNull($row['closed_by'], 'the person who recorded it is named');
    }

    public function test_an_unanswered_call_ends_the_booking_and_keeps_it_in_the_archive(): void
    {
        $context = $this->context();

        $this->actAs($context, ['operations', 'booking', 'calls']);

        // The call is claimed before it is decided: the button and the route agree.
        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/claim')->assertOk();

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/not-confirmed')
            ->assertOk();

        $row = DB::table('appointments')
            ->where('id', $context['appointment'])
            ->first(['status', 'confirmation_state', 'booking_reference']);

        $this->assertNotNull($row);
        // The owner's decision (2026-12-27): «لم يرد» ends the booking rather than holding
        // a time nobody is coming to.
        $this->assertSame('cancelled_by_provider', (string) $row->status, 'the booking is off the books');
        $this->assertSame('cancelled', (string) $row->confirmation_state, 'the call is closed with it');
        $this->assertNotNull($row->booking_reference, 'the number stays with the visit');

        $history = DB::table('appointment_status_history')
            ->where('appointment_id', $context['appointment'])
            ->where('reason', 'no_answer')
            ->first();

        $this->assertNotNull($history, 'the reason it ended is on the record');

        $archive = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/archive')->assertOk();
        $visit = collect($archive->json('data'))->firstWhere('id', $context['appointment']);

        $this->assertNotNull($visit, 'it is read in the archive the day it ends');
        $this->assertSame('no_answer', $visit['outcome']);
        $this->assertSame('no_answer', $visit['closed_reason']);
        $this->assertSame($row->booking_reference, $visit['booking_reference']);
        $this->assertTrue($visit['called'], 'somebody did ring it');
    }

    public function test_the_archive_is_not_open_to_every_member(): void
    {
        $context = $this->context();

        $this->actAs($context, ['operations', 'booking']);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/archive')
            ->assertStatus(403)
            ->assertJsonPath('reason', 'archive_forbidden');
    }

    /** @param array<string, string> $context */
    private function pastVisit(array $context): string
    {
        $id = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            null,
            '2026-12-20 09:00:00',
            '2026-12-20 09:30:00',
        );

        // Booked the day before it was due: the archive says when the booking was taken,
        // and a fixture that leaves the column empty cannot tell whether it does.
        DB::table('appointments')->where('id', $id)->update(['created_at' => '2026-12-19 10:00:00']);

        return $id;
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

        // Today, at an hour that has passed: still a day to work, and late enough to be
        // recorded as a no-show.
        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            now()->format('Y-m-d').' 09:00:00',
            now()->format('Y-m-d').' 09:30:00',
        );

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'patient' => $patient,
            'appointment' => $appointment,
            'member' => $this->makeUser(),
        ];
    }

    /** @param array<string, string> $context @param list<string> $capabilities */
    private function actAs(array $context, array $capabilities): void
    {
        $membership = $this->makeMembership($context['provider'], $context['member']);

        foreach ($capabilities as $capability) {
            $this->makeCapabilityGrant($context['provider'], $membership, $capability);
        }

        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($context['member']);

        $this->withToken((string) $user->createToken('archive')->plainTextToken);
    }
}
