<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * How many visits this patient did not turn up for, at this centre.
 *
 * The number is counted from the visits themselves, not kept in a column: the status is
 * the record, and a counter beside it would be one more thing that can disagree with it.
 * Nothing here decides anything. The desk and the doctor see the count next to the person
 * they are booking for, and the clinic decides what to do about it.
 */
final class PatientNoShows
{
    /**
     * @param  array<int, string>  $patientIds
     * @return array<string, int> keyed by patient id; a patient with none is absent
     */
    public function counts(string $providerId, array $patientIds): array
    {
        $ids = array_values(array_unique(array_filter($patientIds, static fn (string $id): bool => $id !== '')));

        if ($ids === []) {
            return [];
        }

        $rows = DB::table('appointments')
            ->where('provider_id', $providerId)
            ->whereIn('patient_id', $ids)
            ->where('status', 'no_show')
            ->groupBy('patient_id')
            ->selectRaw('patient_id, count(*) as no_shows')
            ->get();

        $counts = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $counts[(string) $data['patient_id']] = (int) $data['no_shows'];
        }

        return $counts;
    }

    public function count(string $providerId, ?string $patientId): int
    {
        if ($patientId === null || $patientId === '') {
            return 0;
        }

        return $this->counts($providerId, [$patientId])[$patientId] ?? 0;
    }
}
