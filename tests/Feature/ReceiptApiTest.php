<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The receipt the app draws for itself, from the same assembly the counter prints.
 *
 * A receipt is a money document: the grant that may handle money on the visit's branch
 * is the gate, and nothing else is.
 */
final class ReceiptApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_member_with_the_finance_grant_reads_the_visit_receipt(): void
    {
        $context = $this->context();

        $membership = $this->makeMembership($context['provider'], $context['member']);
        $this->grantOn($context['provider'], $membership, 'finance', $context['branch']);
        $this->authenticate($context['member']);

        $response = $this->getJson($this->path($context));

        $response->assertOk();
        $response->assertJsonStructure(['receipt' => [
            'provider_name', 'branch_name', 'service_name', 'starts_at',
            'booking_reference', 'receipt_number', 'currency', 'amount_minor',
            'original_amount_minor', 'discount_minor', 'paid_minor', 'refunded_minor',
            'remaining_minor', 'method', 'entries', 'printed_by', 'printed_at',
        ]]);
        $response->assertJsonPath('receipt.currency', 'EGP');
        $this->assertIsInt($response->json('receipt.amount_minor'));
    }

    public function test_a_member_without_the_finance_grant_is_refused(): void
    {
        $context = $this->context();

        $membership = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');
        $this->authenticate($context['member']);

        $this->getJson($this->path($context))->assertForbidden();
    }

    public function test_a_visit_of_another_centre_is_not_found(): void
    {
        $context = $this->context();
        $other = $this->context();

        $membership = $this->makeMembership($context['provider'], $context['member']);
        $this->grantOn($context['provider'], $membership, 'finance', $context['branch']);
        $this->authenticate($context['member']);

        $this->getJson('/api/v1/providers/'.$other['provider'].'/appointments/'.$other['appointment'].'/receipt')
            ->assertForbidden();
    }

    /**
     * @param  array<string, string>  $context
     */
    private function path(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/receipt';
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'appointment' => $appointment,
            'member' => $this->makeUser(),
        ];
    }


    /** A capability granted on one branch, which is how a desk clerk is employed. */
    private function grantOn(string $provider, string $membership, string $capability, string $branch): void
    {
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'capability' => $capability,
            'branch_id' => $branch,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('receipt-api-test')->plainTextToken);
    }
}
