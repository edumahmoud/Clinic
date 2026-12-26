<?php

declare(strict_types=1);

namespace App\Scheduling;

use App\Booking\BranchTime;
use App\Services\ProviderCatalogue;
use App\Support\CardPalette;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * When a doctor works, in the one shape the clinic and the app both read.
 *
 * A doctor works on some weekdays, inside a window on each of them, for one length of
 * visit. The window is stored per offering (an offering is a doctor in a branch with a
 * service), so saving here writes the same week to every offering that doctor has in
 * that branch: one answer for the doctor, not a different week per service.
 *
 * A save publishes a new schedule version and materialises the slots it describes, so
 * the change is visible to patients immediately rather than at the next generation.
 */
final class DoctorAvailability
{
    /** How far ahead slots are materialised after a change. */
    private const GENERATE_DAYS = 30;

    public function __construct(private readonly ProviderCatalogue $catalogue) {}

    /**
     * @return array{
     *     doctor_profile_id: string,
     *     consultation_duration_minutes: int,
     *     card_color: string|null,
     *     branches: list<array{branch_id: string, branch_name: string, days: list<array<string, mixed>>}>
     * }
     */
    public function read(string $providerId, string $doctorId): array
    {
        $doctor = DB::table('doctor_profiles')->where('id', $doctorId)->first();

        if ($doctor === null) {
            abort(404);
        }

        /** @var array<string, mixed> $doctorRow */
        $doctorRow = (array) $doctor;

        // Every branch of the centre, not only the ones he already has a service in: the
        // week is his in a branch, and the services he takes on there are a separate
        // question, so a doctor can be given his hours before anyone decides what he sells.
        $branches = [];

        $rows = DB::table('branches')
            ->where('provider_id', $providerId)
            ->where('status', 'active')
            ->orderBy('code')
            ->get(['id', 'name']);

        foreach ($rows as $row) {
            /** @var array<string, mixed> $branchRow */
            $branchRow = (array) $row;
            $branchId = (string) $branchRow['id'];

            $branches[$branchId] = [
                'branch_id' => $branchId,
                'branch_name' => (string) $branchRow['name'],
                'days' => $this->daysOf($providerId, $doctorId, $branchId),
            ];
        }

        $cardColor = $doctorRow['card_color'] ?? null;

        return [
            'doctor_profile_id' => $doctorId,
            'consultation_duration_minutes' => (int) ($doctorRow['consultation_duration_minutes'] ?? 30),
            // Null is an answer: the doctor has not chosen, and the app draws its own.
            'card_color' => is_string($cardColor) && $cardColor !== '' ? $cardColor : null,
            'branches' => array_values($branches),
        ];
    }

    /**
     * Write one branch's week for this doctor, and materialise the slots it describes.
     *
     * @param  list<array<string, mixed>>  $days
     * @return array{offerings: int, slots_written: int, version_of_first_offering: int|null}
     */
    public function save(
        string $providerId,
        string $doctorId,
        string $branchId,
        string $actorId,
        ?int $durationMinutes,
        array $days,
        ?string $cardColor = null
    ): array {
        if ($days === []) {
            throw new InvalidArgumentException('availability_needs_days');
        }

        // A service is what the slots are sold as, not what the hours belong to: the week
        // is published whether or not he has been given one here yet, and the services he
        // has are filled from it. With none, nothing is generated and nothing breaks.
        $offerings = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorId)
            ->where('branch_id', $branchId)
            ->where('status', 'active')
            ->pluck('id');

        $doctorChanges = [];

        if ($durationMinutes !== null) {
            $doctorChanges['consultation_duration_minutes'] = $durationMinutes;
        }

        if ($cardColor !== null) {
            // The palette is the only set of colours a card may wear.
            $doctorChanges['card_color'] = CardPalette::normalize($cardColor);
        }

        if ($doctorChanges !== []) {
            DB::table('doctor_profiles')->where('id', $doctorId)->update([
                ...$doctorChanges,
                'updated_at' => now(),
            ]);
        }

        $timezone = BranchTime::timezone($providerId, $branchId);
        $rules = $this->rules($days);

        $written = 0;
        $firstVersion = null;

        $from = CarbonImmutable::now($timezone)->startOfDay()->utc();
        $to = CarbonImmutable::now($timezone)->addDays(self::GENERATE_DAYS)->endOfDay()->utc();

        // One week for the doctor in this branch, not one per service: the services he takes
        // on here are what the slots are sold as, and they all fill the same week. Publishing
        // per offering would retire the week the previous offering just published.
        $published = $this->catalogue->publishWeek($providerId, $doctorId, null, $branchId, $actorId, $timezone, $rules);
        $firstVersion = $published['version'];

        foreach ($offerings as $offeringId) {
            $generated = $this->catalogue->generateSlots(
                $providerId,
                (string) $offeringId,
                $from->toDateTimeString(),
                $to->toDateTimeString(),
            );

            $written += $generated['slots_written'];
        }

        return [
            'offerings' => $offerings->count(),
            'slots_written' => $written,
            'version_of_first_offering' => $firstVersion,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function daysOf(string $providerId, string $doctorId, string $branchId): array
    {
        $schedule = DoctorWeekScope::published($providerId, $doctorId, null, $branchId);

        if ($schedule === null) {
            return [];
        }

        return DB::table('doctor_schedule_rules')
            ->where('provider_id', $providerId)
            ->where('schedule_id', (string) $schedule['id'])
            ->orderBy('weekday')
            ->orderBy('local_start')
            ->get()
            ->map(static function (object $rule): array {
                /** @var array<string, mixed> $row */
                $row = (array) $rule;

                return [
                    'weekday' => (int) $row['weekday'],
                    'from' => substr((string) $row['local_start'], 0, 5),
                    'to' => substr((string) $row['local_end'], 0, 5),
                    'break_from' => $row['break_start'] === null ? null : substr((string) $row['break_start'], 0, 5),
                    'break_to' => $row['break_end'] === null ? null : substr((string) $row['break_end'], 0, 5),
                    // The day's own number of visits, when the clinic set one.
                    'max_appointments' => $row['max_appointments'] === null ? null : (int) $row['max_appointments'],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $days
     * @return list<array<string, mixed>>
     */
    private function rules(array $days): array
    {
        $rules = [];

        foreach ($days as $day) {
            $rules[] = [
                'weekday' => (int) $day['weekday'],
                'local_start' => $this->time((string) $day['from']),
                'local_end' => $this->time((string) $day['to']),
                'break_start' => isset($day['break_from']) && $day['break_from'] !== '' ? $this->time((string) $day['break_from']) : null,
                'break_end' => isset($day['break_to']) && $day['break_to'] !== '' ? $this->time((string) $day['break_to']) : null,
                // A day the client left alone keeps no number of its own.
                'max_appointments' => isset($day['max_appointments']) && $day['max_appointments'] !== ''
                    ? (int) $day['max_appointments']
                    : null,
            ];
        }

        return $rules;
    }

    /** "09:00" is stored as a time, not as a string a database has to guess at. */
    private function time(string $value): string
    {
        return strlen($value) === 5 ? $value.':00' : $value;
    }
}
