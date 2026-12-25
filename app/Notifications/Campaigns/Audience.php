<?php

declare(strict_types=1);

namespace App\Notifications\Campaigns;

use Illuminate\Support\Facades\DB;

/**
 * Who an offer reaches, and who it deliberately leaves out.
 *
 * The audience is the centre's own patients, narrowed by a filter the person composing it
 * chooses - patients who have attended in a window, or who have a visit coming - and never
 * a list of numbers somebody typed. The people left out are as much a part of the answer
 * as the people reached: offers switched off is the one this system already knows how to
 * honour.
 */
final class Audience
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{user_ids: array<int, string>, excluded: array<string, int>}
     */
    public function resolve(string $providerId, array $filters): array
    {
        $filter = (string) ($filters['filter'] ?? 'attended_12m');

        $query = DB::table('appointments as a')
            ->join('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->join('users as u', 'u.id', '=', 'pt.user_id')
            ->where('a.provider_id', $providerId)
            ->whereNotNull('pt.user_id');

        // «كل المستخدمين»: everyone who has the app for this centre, whatever they did
        // or when. The centre is the link - a patient record reaches it through a visit -
        // so the same join answers it and no list is typed by hand.
        if ($filter === 'all_patients') {
            $candidates = array_map('strval', $query->distinct()->pluck('u.id')->all());

            return $this->withoutThoseWhoTurnedOffersOff($candidates);
        }

        match ($filter) {
            'upcoming_visit' => $query
                ->where('a.starts_at', '>=', now())
                ->whereNotIn('a.status', ['cancelled_by_patient', 'cancelled_by_provider', 'cancelled_by_platform', 'expired', 'rescheduled']),
            'attended_6m' => $query
                ->where('a.starts_at', '>=', now()->subMonths(6))
                ->whereIn('a.status', ['checked_in', 'in_progress', 'completed']),
            default => $query
                ->where('a.starts_at', '>=', now()->subMonths(12))
                ->whereIn('a.status', ['checked_in', 'in_progress', 'completed']),
        };

        $candidates = array_map('strval', $query->distinct()->pluck('u.id')->all());

        return $this->withoutThoseWhoTurnedOffersOff($candidates);
    }

    /**
     * The one rule every audience obeys: whoever turned offers off is not reached.
     *
     * @param  array<int, string>  $candidates
     * @return array{user_ids: array<int, string>, excluded: array<string, int>}
     */
    private function withoutThoseWhoTurnedOffersOff(array $candidates): array
    {
        $optedOut = array_map('strval', DB::table('user_notification_preferences')
            ->whereIn('user_id', $candidates)
            ->where('category', 'offers')
            ->where('enabled', false)
            ->pluck('user_id')
            ->all());

        $reachable = array_values(array_diff($candidates, $optedOut));

        return [
            'user_ids' => $reachable,
            'excluded' => [
                'offers_off' => count($optedOut),
                'unreachable' => count($candidates) - count($reachable) - count($optedOut),
            ],
        ];
    }
}
