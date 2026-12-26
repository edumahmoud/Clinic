<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingReference;
use App\Booking\BookingResult;
use App\Booking\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A reference says which service the visit is for, and which visit of it this is.
 *
 * The letter belongs to the service and the number is that service's own count, so a
 * person reading K-0042 down a telephone line is reading a consultation, the forty-second
 * one this centre has minted. Past 9999 the number grows instead of wrapping: a reference
 * is never handed out twice.
 */
final class BookingReferenceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_each_service_mints_its_own_letter_and_its_own_numbers(): void
    {
        $provider = $this->makeProvider();
        $consultation = $this->makeService($provider, 'CONSULT');
        $cleaning = $this->makeService($provider, 'CLEAN');

        $this->letter($consultation, 'K');
        $this->letter($cleaning, 'T');

        $this->assertSame('K-0001', $this->mint($provider, $consultation));
        $this->assertSame('K-0002', $this->mint($provider, $consultation));
        // A second service counts from its own start: T-0001, not T-0003.
        $this->assertSame('T-0001', $this->mint($provider, $cleaning));
    }

    public function test_the_number_keeps_growing_past_the_last_four_digits(): void
    {
        $provider = $this->makeProvider();
        $service = $this->makeService($provider, 'CONSULT');

        $this->letter($service, 'K');
        DB::table('provider_services')->where('id', $service)->update(['booking_sequence' => 9999]);

        // No wrap: K-0001 again would be a reference handed out twice.
        $this->assertSame('K-10000', $this->mint($provider, $service));
    }

    public function test_a_service_without_a_letter_mints_nothing_and_the_booking_is_refused(): void
    {
        $provider = $this->makeProvider();
        $service = $this->makeService($provider, 'CONSULT');

        // The old shape was six random characters, which named no service. A service the
        // centre never gave a letter to now mints nothing at all.
        DB::table('provider_services')->where('id', $service)->update(['booking_letter' => null]);

        $this->assertNull($this->mint($provider, $service));
        $this->assertNull($this->mint($provider, null));

        // And the desk is told which service needs a letter rather than handed a code.
        $context = $this->context();
        DB::table('provider_services')->where('id', $context['service'])->update(['booking_letter' => null]);

        $slot = $this->makeSlot(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            1,
            CarbonImmutable::now('Africa/Cairo')->addDays(2)->setTime(11, 0)->utc()->toDateTimeString(),
        );

        $result = app(BookingService::class)->book(
            $context['provider'],
            $slot,
            $context['patient'],
            $context['patient_user'],
            'no-letter-key',
        );

        $this->assertFalse($result->isSuccess());
        $this->assertSame('service_has_no_letter', $result->reason);
        $this->assertStringContainsString('حرف', (string) $result->message());
        $this->assertSame(0, DB::table('appointments')->where('slot_id', $slot)->count());
    }

    public function test_a_booking_carries_the_reference_of_the_service_it_books(): void
    {
        $context = $this->context();
        $this->letter($context['service'], 'K');

        $first = $this->book($context, 'first-key');
        $second = $this->book($context, 'second-key', 3);

        $this->assertSame('K-0001', $first->reference);
        $this->assertSame('K-0002', $second->reference);

        // The row keeps what was minted for it, which is what the desk and the app read.
        $this->assertSame('K-0001', (string) DB::table('appointments')->where('id', $first->appointmentId)->value('booking_reference'));
        $this->assertSame('K-0002', (string) DB::table('appointments')->where('id', $second->appointmentId)->value('booking_reference'));
        // The counter lives on the service, not on the booking.
        $this->assertSame(2, (int) DB::table('provider_services')->where('id', $context['service'])->value('booking_sequence'));
    }

    public function test_two_services_of_one_centre_cannot_share_a_letter(): void
    {
        $provider = $this->makeProvider();
        $first = $this->makeService($provider, 'CONSULT');
        $second = $this->makeService($provider, 'CLEAN');

        $this->letter($first, 'K');

        // The rule is the database's, so no other door can mint a second K.
        $this->expectException(QueryException::class);
        $this->letter($second, 'K');
    }

    private function letter(string $serviceId, string $letter): void
    {
        DB::table('provider_services')->where('id', $serviceId)->update(['booking_letter' => $letter]);
    }

    /** Minting needs a transaction: the counter row is locked until it commits. */
    private function mint(string $providerId, ?string $serviceId): ?string
    {
        return DB::transaction(static fn (): ?string => BookingReference::mint($providerId, $serviceId));
    }

    private function book(array $context, string $key, int $inDays = 2): BookingResult
    {
        $slot = $this->makeSlot(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            1,
            CarbonImmutable::now('Africa/Cairo')->addDays($inDays)->setTime(11, 0)->utc()->toDateTimeString(),
        );

        $result = app(BookingService::class)->book(
            $context['provider'],
            $slot,
            $context['patient'],
            $context['patient_user'],
            $key,
        );

        $this->assertTrue($result->isSuccess(), (string) $result->reason);

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering, 1);

        $patientUser = $this->makeUser();

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'offering' => $offering,
            'patient' => $this->makePatient($patientUser),
            'patient_user' => $patientUser,
        ];
    }
}
