<?php

declare(strict_types=1);

namespace App\Notifications;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What the patient is told when a booking lands, whatever channel carries it.
 *
 * The booking is confirmed once, by the same path whether the patient booked from the
 * app or the desk booked for them, so the confirmation is written once, with the same
 * words, from the row that was just created. It carries what a person needs at the door:
 * their name, the doctor, the day, the time, the price, the reference, and the branch.
 *
 * Nothing is delivered here: the block is written into the outbox event the booking
 * already records, and the transport that reads it is chosen separately. The switch in
 * `config/clinic.php` keeps the block out until a channel is confirmed and proven.
 */
final class BookingConfirmation
{
    public static function enabled(): bool
    {
        return (bool) config('clinic.booking_confirmation.enabled', false);
    }

    /**
     * The confirmation for one visit, or null when the visit is not there.
     *
     * @return array<string, string|null>|null
     */
    public static function for(string $providerId, string $appointmentId): ?array
    {
        $row = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'd.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('providers as pv', 'pv.id', '=', 'a.provider_id')
            ->where('a.provider_id', $providerId)
            ->where('a.id', $appointmentId)
            ->first([
                'pt.display_name as patient_name',
                'du.name as doctor_name',
                'b.name as branch_name',
                'b.phone as branch_phone',
                'b.timezone as branch_timezone',
                'pv.name as centre_name',
                'a.service_name_snapshot as service_name',
                'a.starts_at',
                'a.price_minor',
                'a.currency',
                'a.booking_reference',
            ]);

        if ($row === null) {
            return null;
        }

        /** @var array<string, mixed> $visit */
        $visit = (array) $row;

        $timezone = is_string($visit['branch_timezone'] ?? null) && $visit['branch_timezone'] !== ''
            ? (string) $visit['branch_timezone']
            : 'Africa/Cairo';

        $start = CarbonImmutable::parse((string) $visit['starts_at'], 'UTC')
            ->setTimezone($timezone)
            ->locale(app()->getLocale());

        $hour = (int) $start->format('G');

        $fields = [
            // The message addresses the patient by their first name; listing the whole
            // name again underneath is what makes a message read like a form.
            'name' => self::firstName($visit['patient_name'] ?? null),
            'centre' => self::text($visit['centre_name'] ?? null),
            'doctor' => self::text($visit['doctor_name'] ?? null),
            'service' => self::text($visit['service_name'] ?? null),
            'day' => $start->translatedFormat('l j F'),
            'time' => $start->format('g:i'),
            'period' => (string) __('app.confirmation.period_'.self::period($hour)),
            'price' => number_format(((int) ($visit['price_minor'] ?? 0)) / 100, 0, '.', ',').' '.((string) ($visit['currency'] ?? 'EGP')),
            'reference' => self::text($visit['booking_reference'] ?? null),
            'branch' => self::text($visit['branch_name'] ?? null),
            'phone' => self::localNumber($visit['branch_phone'] ?? null),
        ];

        $fields['text'] = self::message($fields);

        return $fields;
    }

    /**
     * The confirmation as a WhatsApp link the desk can open and send itself.
     *
     * No account, no template, no cost: the phone is put in international digits and the
     * message is encoded into the address, so pressing the button opens WhatsApp with the
     * words ready and a person presses send. A number that cannot be turned into an
     * international one is no link at all, and the button is not drawn.
     */
    public static function waLink(?string $phone, string $text): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (! is_string($digits)) {
            return null;
        }

        // A trunk zero is a national number: 01012345678 is 201012345678 abroad.
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '20'.substr($digits, 1);
        }

        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return null;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($text);
    }

    /**
     * The same seven lines as plain text, ready for a messaging channel to send.
     *
     * @param  array<string, string|null>  $fields
     */
    public static function message(array $fields): string
    {
        $values = [
            'name' => $fields['name'] ?? '',
            'centre' => $fields['centre'] ?? '',
            'doctor' => $fields['doctor'] ?? '',
            'service' => $fields['service'] ?? '',
            'day' => $fields['day'] ?? '',
            'time' => $fields['time'] ?? '',
            'period' => $fields['period'] ?? '',
            'price' => $fields['price'] ?? '',
            'reference' => $fields['reference'] ?? '',
            'branch' => $fields['branch'] ?? '',
            'phone' => $fields['phone'] ?? '',
        ];

        // A missing fact prints an em dash rather than an empty gap, so the line still
        // reads as a line and nobody sends «·  » to a patient.
        foreach ($values as $key => $value) {
            $values[$key] = $value === '' ? '—' : $value;
        }

        $lines = [
            __('app.confirmation.greeting', ['name' => $values['name']]),
            __('app.confirmation.confirmed', ['centre' => $values['centre']]),
            '',
            __('app.confirmation.when', ['day' => $values['day'], 'time' => $values['time'], 'period' => $values['period']]),
            __('app.confirmation.with', ['doctor' => $values['doctor'], 'service' => $values['service']]),
            __('app.confirmation.at', ['branch' => $values['branch']]),
            '',
            __('app.confirmation.price', ['price' => $values['price']]),
            __('app.confirmation.reference', ['reference' => $values['reference']]),
            __('app.confirmation.contact', ['phone' => $values['phone']]),
            '',
            __('app.confirmation.arrival'),
        ];

        $text = implode("\n", array_map(static fn ($line): string => (string) $line, $lines));

        // The approved Arabic message carries Arabic-Indic digits (٦٠٠، ٣ العصر، ٠٨٤).
        // A phone number or a price in Latin digits inside an Arabic sentence reads as a
        // different document, so the locale decides the digits, not the source value.
        if (str_starts_with((string) app()->getLocale(), 'ar')) {
            $text = strtr($text, [
                '0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤',
                '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩',
            ]);
        }

        return $text;
    }

    /** The part of the day the clock falls in: morning, afternoon, evening. */
    private static function period(int $hour): string
    {
        if ($hour < 12) {
            return 'morning';
        }

        return $hour < 17 ? 'afternoon' : 'evening';
    }

    /** The first word of the name: what a message greets a person by. */
    private static function firstName(mixed $name): ?string
    {
        $text = self::text($name);

        if ($text === null) {
            return null;
        }

        $parts = preg_split('/\s+/u', $text) ?: [];

        return $parts === [] ? $text : (string) $parts[0];
    }

    /**
     * A branch's number the way a person dials it.
     *
     * The number is stored international (+20…). A local reader dials 0 then the area
     * code, so the country code goes and a zero takes its place; a ten-digit landline is
     * printed as three digits, a space, then the rest (٠٨٤ ٢٦١٠١٠٠). Anything else - a
     * mobile, a number from another country - is printed ungrouped rather than guessed
     * at, because a wrong group in a phone number is worse than none.
     */
    private static function localNumber(mixed $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (! is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '20')) {
            $digits = '0'.substr($digits, 2);
        }

        if (strlen($digits) === 10) {
            $digits = substr($digits, 0, 3).' '.substr($digits, 3);
        }

        return $digits;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
