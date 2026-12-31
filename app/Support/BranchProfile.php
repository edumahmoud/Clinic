<?php

declare(strict_types=1);

namespace App\Support;

use App\Scheduling\OpeningHours;

/**
 * One branch, as a patient reads it.
 *
 * The address is the line a person reads, the phone is the one the clinic answers, the
 * hours are per day, and the coordinates are the ones a map needs. A field the clinic
 * has not filled is null rather than absent, so a client draws the same card with less
 * on it.
 */
final class BranchProfile
{
    /**
     * @return array<string, mixed>
     */
    public static function public(object $row): array
    {
        /** @var array<string, mixed> $branch */
        $branch = (array) $row;

        $line = $branch['address_line'] ?? null;
        $city = $branch['city'] ?? null;

        // The city is added to the line only when the line does not already name it. A
        // centre types its address the way it says it - «... طامية , الفيوم» - and the
        // city column repeats it, so a patient was reading «الفيوم، الفيوم» on every
        // branch card. The city stays in `city`, where a map or a filter can use it.
        $lineText = is_string($line) ? trim($line) : '';
        $cityText = is_string($city) ? trim($city) : '';
        $cityAlreadySaid = $cityText !== '' && $lineText !== ''
            && mb_stripos($lineText, $cityText) !== false;

        $parts = array_values(array_filter(
            [$lineText, $cityAlreadySaid ? '' : $cityText],
            static fn (string $part): bool => $part !== '',
        ));

        $own = $branch['opening_hours'] ?? null;

        // The hours a patient reads are the hours the centre keeps: the centre's own week
        // with the branch's overrides on top, which is the same week the slots are cut
        // from. A centre that set 09:00-23:00 for the week has said when it is open, even
        // when no branch row repeats it - and a branch page that answers «—» to a patient
        // deciding whether to come at nine at night is the worst possible answer.
        $providerId = isset($branch['provider_id']) ? (string) $branch['provider_id'] : '';
        $branchId = isset($branch['id']) ? (string) $branch['id'] : '';

        $merged = null;
        $mergedWeek = null;

        if ($providerId !== '' && $branchId !== '') {
            $week = OpeningHours::forBranch($providerId, $branchId);

            if ($week !== []) {
                $merged = [];
                $mergedWeek = [];

                foreach ($week as $day => $windows) {
                    $windows = is_array($windows) ? $windows : [];

                    $mergedWeek[(string) $day] = [
                        'closed' => $windows === [],
                        'windows' => $windows,
                    ];

                    // A closed day keeps whatever the branch itself wrote - «مغلق» is a
                    // sentence a person typed, and replacing it with an empty string would
                    // say "unknown" where the clinic said "shut".
                    $merged[(string) $day] = $windows === []
                        ? (string) (OpeningHours::legacy($own)[(string) $day] ?? '')
                        : implode(', ', array_map(
                            static fn (array $window): string => $window['from'].'-'.$window['to'],
                            $windows,
                        ));
                }
            }
        }

        return [
            'id' => isset($branch['id']) ? (string) $branch['id'] : null,
            'code' => isset($branch['code']) ? (string) $branch['code'] : null,
            'name' => isset($branch['name']) ? (string) $branch['name'] : null,
            // A screen that lists the centre's own branches needs to say which are open and
            // which is the main one; a patient reading a card ignores both.
            'status' => isset($branch['status']) ? (string) $branch['status'] : null,
            'is_primary' => (bool) ($branch['is_primary'] ?? false),
            'address' => $parts === [] ? null : implode('، ', $parts),
            'address_line' => $line,
            'city' => $city,
            'phone' => $branch['phone'] ?? null,
            // The week as the platform has always returned it: one string per day.
            'opening_hours' => $merged ?? OpeningHours::legacy($own),
            // The same week, normalised: every day of the seven is named, with whether
            // it is closed and the windows it is open for. A midday break is simply two
            // windows, which a single string cannot say. Both are returned so a caller
            // reading the string keeps working while the console reads this one.
            //
            // A branch that has set no week of its own answers null here, and that is a
            // fact the console needs: null means "this branch keeps the centre's hours",
            // and the editor shows the centre's week read-only until the branch takes
            // over. Sending the centre's week in its place told the console the branch had
            // hours of its own and showed it seven open days with no windows.
            'hours' => $own === null || $own === '' || $own === [] ? null : ($mergedWeek ?? OpeningHours::normalised($own)),
            'latitude' => isset($branch['latitude']) ? (float) $branch['latitude'] : null,
            'longitude' => isset($branch['longitude']) ? (float) $branch['longitude'] : null,
            'timezone' => $branch['timezone'] ?? null,
        ];
    }
}
