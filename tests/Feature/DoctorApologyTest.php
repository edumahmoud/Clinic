<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Scheduling\DoctorApology;
use App\Scheduling\ScheduleRefused;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The doctor cannot work a window, and patients are already in it.
 *
 * The apology answers for them: the visits are cancelled on the clinic's account, what
 * they still owe is voided, and the window closes only after that. Money the clinic has
 * already taken is never voided under the patient; it is named for the refund desk.
 */
final class DoctorApologyTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @return array{provider: string, branch: string, doctor: string, patient: string, offering: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $patient = $this->makePatient();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $this->makeSchedule($provider, $offering);

        return compact('provider', 'branch', 'doctor', 'patient', 'offering');
    }

    private function visit(array $context, string $startsAt): string
    {
        return $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $context['patient'],
            null,
            $startsAt,
            CarbonImmutable::parse($startsAt)->addMinutes(30)->toDateTimeString(),
        );
    }

    private function obligation(array $context, string $appointmentId, string $state, int $amount = 25000): string
    {
        $id = (string) Str::uuid();

        DB::table('payment_obligations')->insert([
            'id' => $id,
            'provider_id' => $context['provider'],
            'appointment_id' => $appointmentId,
            'amount_minor' => $amount,
            'price_minor' => $amount,
            'currency' => 'EGP',
            'state' => $state,
            'collection_policy' => 'pay_at_desk',
            'payment_method' => 'cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_an_apology_cancels_the_visits_inside_the_window_and_voids_what_they_owe(): void
    {
        $context = $this->context();
        $inside = $this->visit($context, '2027-06-10 10:00:00');
        $outside = $this->visit($context, '2027-06-10 15:00:00');
        $owed = $this->obligation($context, $inside, 'unpaid');

        $result = app(DoctorApology::class)->record(
            $context['provider'],
            $context['offering'],
            $this->makeUser(),
            'provider_supervisor',
            CarbonImmutable::parse('2027-06-10 09:00:00', 'UTC'),
            CarbonImmutable::parse('2027-06-10 12:00:00', 'UTC'),
            'ظرف طارئ',
        );

        $this->assertSame([$inside], $result['cancelled']);
        $this->assertSame('cancelled_by_provider', (string) DB::table('appointments')->where('id', $inside)->value('status'));
        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $outside)->value('status'));
        $this->assertSame('void', (string) DB::table('payment_obligations')->where('id', $owed)->value('state'));

        // The window the doctor named is on the schedule, and the apology is on the trail.
        $leave = DB::table('schedule_exceptions')->where('provider_id', $context['provider'])->where('exception_type', 'leave')->first();
        $this->assertNotNull($leave);
        $this->assertSame(
            '2027-06-10 09:00:00',
            CarbonImmutable::parse((string) $leave->starts_at, 'UTC')->toDateTimeString(),
        );
        $this->assertSame(
            '2027-06-10 12:00:00',
            CarbonImmutable::parse((string) $leave->ends_at, 'UTC')->toDateTimeString(),
        );

        $this->assertSame(1, DB::table('provider_audit_log')
            ->where('provider_id', $context['provider'])
            ->where('action', 'schedule.apology')
            ->count());
    }

    public function test_money_already_taken_is_named_for_the_refund_desk_and_never_voided_under_the_patient(): void
    {
        $context = $this->context();
        $visit = $this->visit($context, '2027-06-11 10:00:00');
        $paid = $this->obligation($context, $visit, 'paid');

        $result = app(DoctorApology::class)->record(
            $context['provider'],
            $context['offering'],
            $this->makeUser(),
            'provider_supervisor',
            CarbonImmutable::parse('2027-06-11 09:00:00', 'UTC'),
            CarbonImmutable::parse('2027-06-11 12:00:00', 'UTC'),
            null,
        );

        $this->assertSame([$paid], $result['needs_refund']);
        $this->assertSame([], $result['voided']);
        $this->assertSame('paid', (string) DB::table('payment_obligations')->where('id', $paid)->value('state'));
    }

    public function test_an_empty_window_is_refused_before_anything_is_written(): void
    {
        $context = $this->context();

        $this->expectException(ScheduleRefused::class);

        app(DoctorApology::class)->record(
            $context['provider'],
            $context['offering'],
            $this->makeUser(),
            'provider_supervisor',
            CarbonImmutable::parse('2027-06-12 12:00:00', 'UTC'),
            CarbonImmutable::parse('2027-06-12 09:00:00', 'UTC'),
            null,
        );
    }
}
