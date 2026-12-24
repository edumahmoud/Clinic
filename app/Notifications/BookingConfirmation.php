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
                'pv.display_name as centre_name',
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

        // The lines carry {placeholders} rather than :attributes, because the same catalogue
        // is read by the console and filled by name on both sides. Laravel's translator only
        // fills :attributes, so the filling happens here - without it a patient would be
        // greeted with the word {name}.
        $replacements = [];

        foreach ($values as $key => $value) {
            $replacements['{'.$key.'}'] = $value;
        }

        $lines = array_map(static fn ($line): string => strtr((string) $line, $replacements), $lines);

        // The number is taken out before the digits are translated and put back after:
        // a phone number is copied or dialled, so it stays one token of Western digits
        // inside an Arabic sentence that reads its other numbers in Arabic-Indic.
        $marker = "\x00phone\x00";
        $lines = array_map(
            static fn ($line): string => str_replace($values['phone'], $marker, (string) $line),
            $lines,
        );

        $text = implode("\n", $lines);

        if (str_starts_with((string) app()->getLocale(), 'ar')) {
            $text = strtr($text, [
                '0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤',
                '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩',
            ]);
        }

        return str_replace($marker, $values['phone'], $text);
    }

    /**
     * The part of the day the clock falls in: morning before noon, evening from noon on.
     *
     * Two words, one boundary. A finer set - afternoon, sunset, night - was written first
     * and he dropped it: a person reading a booking wants to know it is before or after
     * noon, and «الساعة ٣ مساءً» is how anyone would say three o'clock in the afternoon.
     */
    private static function period(int $hour): string
    {
        return $hour < 12 ? 'morning' : 'evening';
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
     * A branch's number the way a person dials or copies it: one token, no spaces.
     *
     * The number is stored international. An Egyptian one (+20…) is what a local reader
     * dials with a zero in place of the country code, so 0842610100. A number from
     * anywhere else keeps the international digits it was stored with rather than being
     * guessed into a local shape - the rule is Egypt's because the centre's numbers are,
     * and a country setting is what would change that, not another guess.
     *
     * Digits stay Western here on purpose: a number is copied, dialled or pasted, and
     * Arabic-Indic numerals with spaces in them are none of those things.
     */
    private static function localNumber(mixed $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', trim((string) $phone));

        if (! is_string($digits) || $digits === '') {
            return null;
        }

        // The same Egyptian number is written four ways - +20842610100, 0020842610100,
        // 20842610100, 020842610100 - and all of them are 0842610100 to the person
        // dialling it. The check is on the number's own prefix, not on a setting, so the
        // next Egyptian branch prints correctly the day it is added.
        $national = null;

        if (str_starts_with($digits, '0020')) {
            $national = substr($digits, 4);
        } elseif (str_starts_with($digits, '020') && strlen($digits) >= 11 && strlen($digits) <= 12) {
            $national = substr($digits, 3);
        } elseif (str_starts_with($digits, '20') && strlen($digits) >= 11 && strlen($digits) <= 12) {
            $national = substr($digits, 2);
        }

        return $national === null ? $digits : '0'.$national;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
