<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Scheduling\DoctorAvailability;
use App\Services\ProviderCatalogue;
use App\Support\CardPalette;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The days a doctor works, the window on each of them, and how long a visit is.
 *
 * One shape for reading and writing, per branch: the clinic sets a doctor's week once,
 * and the app shows the same week the slots are generated from. Nothing here books or
 * prices anything; it only says when the doctor is in.
 */
final class DoctorAvailabilityController extends Controller
{
    public function __construct(private readonly DoctorAvailability $availability) {}

    public function show(string $provider, string $doctor): JsonResponse
    {
        return response()->json($this->availability->read($provider, $doctor));
    }

    /**
     * Withdraw the doctor's week.
     *
     * The same door and the same grant that writes it: a centre that can publish a week can
     * take it back. What a patient can book stops at once; a visit already booked keeps its
     * time and its service, because that is the patient's, not the week's.
     */
    public function destroy(Request $request, string $provider, string $doctor, ProviderCatalogue $catalogue): JsonResponse
    {
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        return response()->json($catalogue->retireWeek($provider, $doctor));
    }

    public function update(Request $request, string $provider, string $doctor): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'string', 'max:36'],
            'consultation_duration_minutes' => ['sometimes', 'integer', 'between:5,240'],
            // The doctor's card colour, from the centre's palette and nothing else.
            'card_color' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', CardPalette::COLORS)],
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*.weekday' => ['required', 'integer', 'between:0,6'],
            'days.*.from' => ['required', 'date_format:H:i'],
            'days.*.to' => ['required', 'date_format:H:i'],
            'days.*.break_from' => ['sometimes', 'nullable', 'date_format:H:i'],
            'days.*.break_to' => ['sometimes', 'nullable', 'date_format:H:i'],
            // How many visits that day takes. Empty means the doctor's own cap decides.
            'days.*.max_appointments' => ['sometimes', 'nullable', 'integer', 'between:1,200'],
        ]);

        /** @var list<array<string, mixed>> $days */
        $days = array_values($data['days']);

        $seen = [];

        foreach ($days as $day) {
            $weekday = (int) $day['weekday'];

            if (isset($seen[$weekday])) {
                throw ValidationException::withMessages(['days' => 'weekday_repeated']);
            }

            $seen[$weekday] = true;

            // A window that ends before it starts is a typo, not a shift.
            if (strcmp((string) $day['from'], (string) $day['to']) >= 0) {
                throw ValidationException::withMessages(['days' => 'window_must_end_after_it_starts']);
            }

            $breakFrom = $day['break_from'] ?? null;
            $breakTo = $day['break_to'] ?? null;

            if (($breakFrom === null) !== ($breakTo === null)) {
                throw ValidationException::withMessages(['days' => 'break_needs_both_ends']);
            }

            if (is_string($breakFrom) && is_string($breakTo)) {
                if (strcmp($breakFrom, $breakTo) >= 0) {
                    throw ValidationException::withMessages(['days' => 'break_must_end_after_it_starts']);
                }

                if (strcmp($breakFrom, (string) $day['from']) < 0 || strcmp($breakTo, (string) $day['to']) > 0) {
                    throw ValidationException::withMessages(['days' => 'break_must_sit_inside_the_window']);
                }
            }
        }

        /** @var User|null $actor */
        $actor = $request->user();

        abort_unless($actor instanceof User, 401);

        try {
            $saved = $this->availability->save(
                $provider,
                $doctor,
                (string) $data['branch_id'],
                (string) $actor->id,
                isset($data['consultation_duration_minutes']) ? (int) $data['consultation_duration_minutes'] : null,
                $days,
                isset($data['card_color']) ? (string) $data['card_color'] : null,
            );
        } catch (InvalidArgumentException $refused) {
            throw ValidationException::withMessages(['days' => $refused->getMessage()]);
        }

        return response()->json($this->availability->read($provider, $doctor) + ['saved' => $saved]);
    }
}
