<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use App\Notifications\BookingConfirmation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The patient is told what they booked, in the same words whichever door they came in.
 *
 * The confirmation is written into the booking's own outbox event: the fields a person
 * needs at the door, and one plain-text message ready for a messaging channel. The
 * switch keeps it out until a channel is confirmed, so nothing is half-delivered.
 */
final class BookingConfirmationTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_confirmed_booking_carries_the_confirmation_when_the_switch_is_on(): void
    {
        app()->setLocale('ar');
        config(['clinic.booking_confirmation.enabled' => true]);

        $context = $this->context();
        $this->book($context);

        $reference = (string) DB::table('appointments')->value('booking_reference');
        $payload = $this->bookedPayload();

        $this->assertArrayHasKey('confirmation', $payload);

        /** @var array<string, string|null> $confirmation */
        $confirmation = $payload['confirmation'];

        $this->assertSame($context['patient_name'], $confirmation['name']);
        $this->assertSame($context['doctor_name'], $confirmation['doctor']);
        $this->assertSame($context['branch_name'], $confirmation['branch']);
        $this->assertSame($reference, $confirmation['reference']);
        $this->assertSame('250.00 EGP', $confirmation['price']);
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}$/', (string) $confirmation['time']);
        $this->assertNotSame('', (string) $confirmation['day']);

        $text = (string) $confirmation['text'];

        $this->assertStringContainsString(__('app.confirmation.title'), $text);
        $this->assertStringContainsString(__('app.confirmation.name').': '.$context['patient_name'], $text);
        $this->assertStringContainsString(__('app.confirmation.reference').': '.$reference, $text);
        $this->assertStringContainsString(__('app.confirmation.price').': 250.00 EGP', $text);
    }

    public function test_nothing_is_written_while_the_switch_is_off(): void
    {
        app()->setLocale('ar');
        config(['clinic.booking_confirmation.enabled' => false]);

        $context = $this->context();
        $this->book($context);

        $this->assertArrayNotHasKey('confirmation', $this->bookedPayload());
    }

    public function test_the_whatsapp_link_carries_an_international_number_and_the_message(): void
    {
        app()->setLocale('ar');

        $text = "تأكيد الحجز\nالاسم: منى";

        $link = BookingConfirmation::waLink('01012345678', $text);

        $this->assertNotNull($link);
        $this->assertStringStartsWith('https://wa.me/201012345678?text=', (string) $link);
        $this->assertStringContainsString(rawurlencode($text), (string) $link);

        // Already international, and the trunk zero form of the same number.
        $this->assertStringStartsWith('https://wa.me/201012345678', (string) BookingConfirmation::waLink('+20 101 234 5678', 'x'));
        $this->assertStringStartsWith('https://wa.me/201012345678', (string) BookingConfirmation::waLink('00201012345678', 'x'));

        // No usable number is no link at all, and the button is not drawn.
        $this->assertNull(BookingConfirmation::waLink(null, 'x'));
        $this->assertNull(BookingConfirmation::waLink('', 'x'));
        $this->assertNull(BookingConfirmation::waLink('12345', 'x'));
    }

    /**
     * @param  array<string, string>  $context
     */
    private function book(array $context): void
    {
        $result = app(BookingService::class)->book(
            $context['provider'],
            $context['slot'],
            $context['patient'],
            $context['patient_user'],
            'confirmation-key',
        );

        $this->assertTrue($result->isSuccess());
    }

    /**
     * @return array<string, mixed>
     */
    private function bookedPayload(): array
    {
        $payload = DB::table('outbox_events')
            ->where('event_type', 'appointment.booked')
            ->orderByDesc('created_at')
            ->value('payload');

        $this->assertIsString($payload);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) $payload, true, 512, JSON_THROW_ON_ERROR);

        return $decoded;
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering, 1);
        $slot = $this->makeSlot(
            $provider,
            $branch,
            $offering,
            1,
            CarbonImmutable::now('Africa/Cairo')->addDays(2)->setTime(11, 0)->utc()->toDateTimeString(),
        );

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'slot' => $slot,
            'patient' => $patient,
            'patient_user' => $patientUser,
            'patient_name' => 'Fixture Patient',
            'doctor_name' => (string) DB::table('users')->where('id', $doctorUser)->value('name'),
            'branch_name' => (string) DB::table('branches')->where('id', $branch)->value('name'),
        ];
    }
}
