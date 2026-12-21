<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingResult;
use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A provider that is not open for business cannot be worked in or booked into.
 *
 * The staff check and the booking check are deliberately separate: staff access
 * needs the provider not suspended or closed, while a booking needs it `active`,
 * because the platform is the only thing that opens a provider to patients.
 */
final class ProviderStatusApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_suspending_a_provider_denies_its_staff_on_the_next_request(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $this->authenticate($supervisor);

        $this->getJson("/api/v1/providers/{$provider}/appointments")->assertOk();

        $admin = $this->makeUser();
        $this->grantPlatformAdmin($admin);
        $this->authenticate($admin);
        $this->postJson("/api/v1/providers/{$provider}/status", ['status' => 'suspended'])
            ->assertOk()
            ->assertJsonPath('status', 'suspended');

        // Same token, nothing expired: the provider's own state is the check.
        $this->authenticate($supervisor);
        $this->getJson("/api/v1/providers/{$provider}/appointments")->assertForbidden();
        $this->getJson("/api/v1/providers/{$provider}/members")->assertForbidden();
    }

    public function test_a_pending_provider_still_lets_its_staff_configure_it(): void
    {
        $provider = $this->makeProvider();
        DB::table('providers')->where('id', $provider)->update(['status' => 'pending']);
        $this->authenticate($this->supervisorFor($provider));

        $this->getJson("/api/v1/providers/{$provider}/appointments")->assertOk();
    }

    public function test_a_booking_on_a_suspended_provider_is_refused_with_a_reason(): void
    {
        $context = $this->context();
        DB::table('providers')->where('id', $context['provider'])->update(['status' => 'suspended']);

        $result = $this->book($context);

        $this->assertFalse($result->isSuccess());
        $this->assertSame('provider_not_active', $result->reason);
        $this->assertSame(409, $result->httpStatus());
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_a_booking_on_a_pending_provider_is_refused_until_the_platform_opens_it(): void
    {
        $context = $this->context();
        DB::table('providers')->where('id', $context['provider'])->update(['status' => 'pending']);

        $result = $this->book($context);

        $this->assertSame('provider_not_active', $result->reason);
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_a_booking_into_a_closed_branch_is_refused_with_a_reason(): void
    {
        $context = $this->context();
        DB::table('branches')->where('id', $context['branch'])->update(['status' => 'closed']);

        $result = $this->book($context);

        $this->assertSame('branch_not_active', $result->reason);
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_a_booking_into_a_withdrawn_offering_is_refused_with_a_reason(): void
    {
        $context = $this->context();
        DB::table('doctor_service_branches')->where('id', $context['offering'])->update(['status' => 'retired']);

        $result = $this->book($context);

        $this->assertSame('offering_not_active', $result->reason);
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_an_offering_outside_its_effective_window_is_refused(): void
    {
        $context = $this->context();
        DB::table('doctor_service_branches')->where('id', $context['offering'])->update([
            'effective_from' => now()->subMonths(6)->toDateTimeString(),
            'effective_to' => now()->subDay()->toDateTimeString(),
        ]);

        $result = $this->book($context);

        $this->assertSame('offering_not_effective', $result->reason);
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_an_open_provider_branch_and_offering_still_book(): void
    {
        $context = $this->context();

        $result = $this->book($context);

        $this->assertTrue($result->isSuccess());
        $this->assertSame(1, DB::table('appointments')->count());
    }

    /**
     * @param  array{provider: string, slot: string, patient: string, member: string}  $context
     */
    private function book(array $context): BookingResult
    {
        return app(BookingService::class)->book(
            $context['provider'],
            $context['slot'],
            $context['patient'],
            $context['member'],
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
        );
    }

    /**
     * @return array{provider: string, branch: string, offering: string, slot: string, patient: string, member: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-10-01 09:00:00'),
            'patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }

    private function grantPlatformAdmin(string $userId): void
    {
        DB::table('platform_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'role' => 'platform_admin',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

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

        $this->withToken((string) $user->createToken('provider-status-test')->plainTextToken);
    }
}
