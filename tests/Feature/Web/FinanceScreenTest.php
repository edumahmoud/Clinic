<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Booking\BookingService;
use App\Livewire\FinanceScreen;
use App\Models\User;
use App\Payments\ObligationService;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The finance screen prints what the ledger says, through the same report the API serves.
 *
 * The proof is a real payment recorded through ObligationService: the screen must show
 * it collected, and a member without the reports capability must not open the screen.
 */
final class FinanceScreenTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_it_shows_what_the_ledger_collected(): void
    {
        $context = $this->context();
        $this->recordPayment($context);

        Livewire::test(FinanceScreen::class, ['provider' => $context['provider']])
            ->assertOk()
            ->assertSee('EGP')
            // The screen prints money in Arabic-Indic digits, from one formatter.
            ->assertSee(Display::money(25000));
    }

    public function test_a_member_without_the_reports_capability_cannot_open_it(): void
    {
        $context = $this->context(withReports: false);

        $this->get('/app/finance/'.$context['provider'])->assertForbidden();
    }

    /**
     * @param  array<string, string>  $context
     */
    private function recordPayment(array $context): void
    {
        $obligation = (string) DB::table('payment_obligations')
            ->where('appointment_id', $context['appointment'])
            ->value('id');

        $this->assertNotSame('', $obligation, 'booking must have created an obligation');

        app(ObligationService::class)->record(
            $context['provider'],
            $obligation,
            ObligationService::PAYMENT,
            25000,
            'cash',
            $context['member'],
            'finance-screen-1',
        );
    }

    /**
     * @return array<string, string>
     */
    private function context(bool $withReports = true): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering, 1);
        $patient = $this->makePatient();
        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);

        if ($withReports) {
            DB::table('provider_capability_assignments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'membership_id' => $membership,
                'capability' => 'reports',
                'status' => 'active',
                'starts_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Two days out, so the booking is never a slot the clock has passed: the payment
        // is what the report is about, and it is recorded now either way.
        $dayStart = CarbonImmutable::now('Africa/Cairo')->addDays(2)->startOfDay();
        $slot = $this->makeSlot($provider, $branch, $offering, 1, $dayStart->addHours(9)->utc()->toDateTimeString());

        // Booked through the real path, so the obligation the payment is recorded against
        // exists exactly as it does in production.
        $booking = (app(BookingService::class))->book($provider, $slot, $patient, $member, (string) Str::uuid());
        $this->assertTrue($booking->isSuccess(), 'the fixture booking must succeed');

        $this->actingAs(User::query()->findOrFail($member));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'appointment' => (string) $booking->appointmentId,
            'member' => $member,
        ];
    }
}
