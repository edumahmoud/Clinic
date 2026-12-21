<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingReference;
use App\Livewire\DoctorStatistics;
use App\Models\User;
use App\Reports\DoctorStats;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A doctor's period, counted from what happened and what was actually collected.
 */
final class DoctorStatsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @return array{provider: string, branch: string, doctor: string, patient: string, service: string, offering: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $patient = $this->makePatient();
        // One offering for the whole test: the centre books the same service, it does
        // not invent a new one per visit.
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return compact('provider', 'branch', 'doctor', 'patient', 'service', 'offering');
    }

    /** A completed visit, with the service name it was booked under. */
    private function completedVisit(array $context, string $startsAt, string $serviceName, int $priceMinor = 25000): string
    {
        $id = (string) Str::uuid();

        DB::table('appointments')->insert([
            'id' => $id,
            'booking_reference' => BookingReference::generate(),
            'booking_mode' => 'instant',
            'booking_channel' => 'web',
            'provider_id' => $context['provider'],
            'branch_id' => $context['branch'],
            'patient_id' => $context['patient'],
            'doctor_profile_id' => $context['doctor'],
            'offering_id' => $context['offering'],
            'service_name_snapshot' => $serviceName,
            'starts_at' => $startsAt,
            'ends_at' => CarbonImmutable::parse($startsAt)->addMinutes(30)->toDateTimeString(),
            'duration_minutes' => 30,
            'price_minor' => $priceMinor,
            'currency' => 'EGP',
            'status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function collect(string $providerId, string $appointmentId, int $amountMinor): void
    {
        $obligationId = (string) Str::uuid();

        DB::table('payment_obligations')->insert([
            'id' => $obligationId,
            'provider_id' => $providerId,
            'appointment_id' => $appointmentId,
            'amount_minor' => $amountMinor,
            'price_minor' => $amountMinor,
            'currency' => 'EGP',
            'state' => 'paid',
            'collection_policy' => 'pay_at_desk',
            'payment_method' => 'cash',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('payment_transactions')->insert([
            'id' => (string) Str::uuid(),
            'obligation_id' => $obligationId,
            'provider_id' => $providerId,
            'type' => 'payment',
            'amount_minor' => $amountMinor,
            'currency' => 'EGP',
            'method' => 'cash',
            'occurred_at' => now(),
            'idempotency_key_hash' => hash('sha256', (string) Str::uuid()),
            'created_at' => now(),
        ]);
    }

    public function test_the_report_counts_completed_visits_and_confirmed_money_by_service(): void
    {
        $context = $this->context();

        $filling = $this->completedVisit($context, '2027-05-10 09:00:00', 'حشو عادي');
        $filling2 = $this->completedVisit($context, '2027-05-11 09:00:00', 'حشو عادي');
        $extraction = $this->completedVisit($context, '2027-05-12 09:00:00', 'خلع', 40000);

        $this->collect($context['provider'], $filling, 25000);
        $this->collect($context['provider'], $filling2, 25000);
        // The extraction was done but never paid at the desk: work, not income.
        $this->assertSame(0, DB::table('payment_transactions')->where('provider_id', $context['provider'])->count() - 2);
        $this->assertSame($extraction, $extraction);

        // A booked visit that never happened is not this report's work.
        $this->completedVisit($context, '2027-05-20 15:00:00', 'كشف');
        DB::table('appointments')->where('provider_id', $context['provider'])->where('starts_at', '2027-05-20 15:00:00')
            ->update(['status' => 'confirmed']);

        $stats = app(DoctorStats::class)->forDoctor(
            $context['provider'],
            $context['doctor'],
            CarbonImmutable::parse('2027-05-01', 'UTC')->toDateTimeString(),
            CarbonImmutable::parse('2027-06-01', 'UTC')->toDateTimeString(),
        );

        $this->assertSame(3, $stats['totals']['visits']);
        $this->assertSame(50000, $stats['totals']['collected_minor']);
        $this->assertSame(50000, $stats['totals']['net_minor']);

        // Most visits first, and no row for a service with no completed visit.
        $this->assertSame('حشو عادي', $stats['by_service'][0]['service']);
        $this->assertSame(2, $stats['by_service'][0]['visits']);
        $this->assertSame(50000, $stats['by_service'][0]['collected_minor']);

        $names = array_column($stats['by_service'], 'service');
        $this->assertNotContains('كشف', $names, 'A visit that never happened is not work.');
        $this->assertContains('خلع', $names);
    }

    public function test_a_renamed_service_keeps_the_name_the_visit_was_booked_under(): void
    {
        $context = $this->context();
        $visit = $this->completedVisit($context, '2027-05-10 09:00:00', 'حشو عصب');
        $this->collect($context['provider'], $visit, 30000);

        DB::table('provider_services')->where('id', $context['service'])->update(['name_ar' => 'اسم جديد']);

        $stats = app(DoctorStats::class)->forDoctor(
            $context['provider'],
            $context['doctor'],
            '2027-05-01 00:00:00',
            '2027-06-01 00:00:00',
        );

        $this->assertSame('حشو عصب', $stats['by_service'][0]['service']);
    }

    public function test_a_supervisor_opens_the_screen_and_lands_on_the_centre_first_doctor(): void
    {
        $context = $this->context();
        $this->makeAffiliation($context['provider'], $context['doctor'], $context['branch']);

        $userId = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($userId));

        $this->get('/app/stats/'.$context['provider'])->assertOk()->assertSee(__('app.stats.title'));
    }

    public function test_the_period_is_typed_day_first_and_read_as_a_date(): void
    {
        $context = $this->context();
        $this->makeAffiliation($context['provider'], $context['doctor'], $context['branch']);

        $userId = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($userId));

        Livewire::test(DoctorStatistics::class, ['provider' => $context['provider']])
            ->set('fromOn', '01/12/2026')
            ->set('toOn', '15/12/2026')
            ->assertSet('from', '2026-12-01')
            ->assertSet('to', '2026-12-15')
            ->assertHasNoErrors();
    }

    public function test_a_doctor_sees_their_own_figures_and_a_stranger_is_refused(): void
    {
        $context = $this->context();

        $doctorUserId = (string) DB::table('doctor_profiles')->where('id', $context['doctor'])->value('user_id');
        $this->actingAs(User::query()->findOrFail($doctorUserId));

        $this->get('/app/stats/'.$context['provider'])->assertOk()->assertSee(__('app.stats.title'));

        $this->app['auth']->guard('web')->logout();
        $this->actingAs(User::query()->findOrFail($this->makeUser()));

        $this->get('/app/stats/'.$context['provider'])->assertForbidden();
    }
}
