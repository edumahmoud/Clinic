<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingChannels;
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

    public function test_a_new_booking_raises_the_event_the_confirmation_hangs_off(): void
    {
        app()->setLocale('ar');
        config(['clinic.booking_confirmation.enabled' => true]);

        $context = $this->context();
        $this->book($context);

        // The confirmation rides in the booking's own outbox event, so a new booking has
        // to raise that event: without it the switch could be on and nothing would ever
        // be delivered. The event is the patient's alone - the desk is not told about a
        // visit it just watched being made.
        $event = DB::table('outbox_events')->where('event_type', 'appointment.booked')->first();
        $this->assertNotNull($event);

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $event->payload, true);
        $this->assertArrayHasKey('confirmation', $payload);
        $this->assertSame([$context['patient_user']], json_decode((string) $event->recipients, true));
    }

    public function test_a_booking_raises_the_event_without_the_confirmation_when_the_switch_is_off(): void
    {
        app()->setLocale('ar');
        config(['clinic.booking_confirmation.enabled' => false]);

        $context = $this->context();
        $this->book($context);

        $event = DB::table('outbox_events')->where('event_type', 'appointment.booked')->first();
        $this->assertNotNull($event);

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $event->payload, true);
        $this->assertArrayNotHasKey('confirmation', $payload);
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

    public function test_the_message_reads_exactly_as_he_approved_it(): void
    {
        app()->setLocale('ar');

        $text = BookingConfirmation::message([
            'name' => 'منى',
            'centre' => 'مركز طامية',
            'doctor' => 'د. أحمد',
            'service' => 'كشف',
            'day' => 'الاثنين ٥ يناير',
            'time' => '3:00',
            'period' => (string) __('app.confirmation.period_evening'),
            'price' => '600 EGP',
            'reference' => '6',
            'branch' => 'طامية',
            'phone' => '0842610100',
        ]);

        // The approved text, character for character. Two words for the part of day and
        // one boundary at noon: three o'clock in the afternoon reads «٣ مساءً». The
        // closing line was the owner's own wording and he asked, on 31 December, for the
        // written Arabic: «وياريت تكون عندنا» became «يُرجى الحضور».
        $expected = implode("\n", [
            'أهلاً منى،',
            'موعدك في مركز طامية اتأكد.',
            '',
            'الاثنين ٥ يناير — الساعة ٣:٠٠ مساءً',
            'د. أحمد · كشف',
            'فرع طامية',
            '',
            'سعر الخدمة: ٦٠٠ EGP',
            'رقم الحجز: ٦',
            'للاستفسار: 0842610100',
            '',
            'يُرجى الحضور قبل الموعد بما بين ١٥ و٣٠ دقيقة.',
        ]);

        $this->assertSame($expected, $text);

        // And the other side of noon, the same shape with the other word.
        $morning = BookingConfirmation::message([
            'name' => 'منى',
            'centre' => 'مركز طامية',
            'doctor' => 'د. أحمد',
            'service' => 'كشف',
            'day' => 'الاثنين ٥ يناير',
            'time' => '11:00',
            'period' => (string) __('app.confirmation.period_morning'),
            'price' => '600 EGP',
            'reference' => '6',
            'branch' => 'طامية',
            'phone' => '0842610100',
        ]);

        $this->assertStringContainsString('الساعة ١١:٠٠ صباحاً', $morning);
        $this->assertStringNotContainsString('العصر', $morning);
        $this->assertStringNotContainsString('الصبح', $morning);
    }

    public function test_the_branch_number_prints_as_one_token_of_western_digits(): void
    {
        app()->setLocale('ar');
        config(['clinic.booking_confirmation.enabled' => true]);

        $context = $this->context();
        DB::table('branches')->where('id', $context['branch'])->update(['phone' => '+20842610100']);
        $this->book($context);

        $text = $this->confirmationText();

        // A number is copied, dialled or pasted, so it leaves the Arabic-Indic digits
        // alone: no country code, no spaces, nothing to retype.
        $this->assertStringContainsString('0842610100', $text);
        $this->assertStringNotContainsString('٠٨٤', $text);
        $this->assertStringNotContainsString('+20', $text);

        // The rest of the message still reads in Arabic-Indic, as the approved text does.
        $this->assertMatchesRegularExpression('/[\x{0660}-\x{0669}]/u', $text);

        // And every {placeholder} in the catalogue is filled: the greeting names the
        // patient, it does not read «أهلاً {name}».
        $this->assertStringNotContainsString('{', $text);
        $this->assertStringContainsString('Fixture', $text);
    }

    public function test_a_number_from_another_country_keeps_its_international_digits(): void
    {
        app()->setLocale('ar');
        config(['clinic.booking_confirmation.enabled' => true]);

        $context = $this->context();
        DB::table('branches')->where('id', $context['branch'])->update(['phone' => '+44 20 7946 0958']);
        $this->book($context);

        // Guessing a local shape for a number from somewhere else is how a patient gets
        // a number that does not ring; the international digits are the honest answer.
        $this->assertStringContainsString('442079460958', $this->confirmationText());
    }

    private function confirmationText(): string
    {
        $event = DB::table('outbox_events')->where('event_type', 'appointment.booked')->first();
        $this->assertNotNull($event);

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $event->payload, true);
        $this->assertArrayHasKey('confirmation', $payload);

        return (string) $payload['confirmation']['text'];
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
            // The phone line takes the booking with the patient on the call. A booking the
            // patient makes alone in the app raises the same event - it is their record
            // and their confirmation - and the push is what is withheld, not the event.
            BookingChannels::CALL_CENTER,
            AppointmentHistory::PROVIDER,
        );

        $this->assertTrue($result->isSuccess());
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
