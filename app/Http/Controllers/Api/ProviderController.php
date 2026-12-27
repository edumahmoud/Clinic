<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Scheduling\OpeningHours;
use App\Support\Branding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reads a provider the caller is a member of. Reaching this method at all means
 * the `provider.access` middleware already authorised the tenant.
 */
final class ProviderController extends Controller
{
    use RecordsAudit;

    /**
     * The centre's own name, as it appears on every screen.
     *
     * Supervisor only, and additive: the read above is what every other screen uses.
     */
    /**
     * The stored reminder hours as a list of whole hours.
     *
     * @return list<int>
     */
    private static function reminderHours(mixed $stored): array
    {
        if (! is_string($stored) || trim($stored) === '') {
            return [];
        }

        $decoded = json_decode($stored, true);

        if (! is_array($decoded)) {
            return [];
        }

        $hours = array_values(array_unique(array_filter(array_map(
            static fn (mixed $hour): int => (int) $hour,
            $decoded,
        ), static fn (int $hour): bool => $hour >= 1 && $hour <= 720)));

        sort($hours);

        return $hours;
    }

    public function update(Request $request, string $provider): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            // How long before a visit the patient hears from the centre, in whole hours.
            // The reminder job reads this column and nothing else, so the screen and the
            // job can never disagree about the rhythm.
            'reminder_hours' => ['sometimes', 'nullable', 'array', 'max:6'],
            'reminder_hours.*' => ['integer', 'min:1', 'max:720'],
            // The centre's own identity, corrected here after it exists.
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:255'],
            'brand_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // The centre's second colour: its own choice, not a hue rotated from the first.
            'secondary_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            // The line under the name. An empty string is a decision to have none, so it
            // clears the column instead of being ignored.
            'slogan' => ['sometimes', 'nullable', 'string', 'max:160'],
            // The centre's default hours, which every branch inherits until it sets its
            // own. A day is a string ("09:00-17:00", "closed") or an object
            // {open, close, break_start, break_end}; App\Scheduling\OpeningHours is the
            // one place that reads either, so the shape is not re-decided here.
            'opening_hours' => ['sometimes', 'nullable', 'array'],
            // The console sends the week as `hours`, the same name the read returns.
            // Both are accepted; `hours` is what the screen actually writes.
            'hours' => ['sometimes', 'nullable', 'array'],
        ]);

        $change = [
            'display_name' => trim((string) $data['display_name']),
            'updated_at' => now(),
        ];

        // A field the save does not carry is a field it is not touching. Writing null for
        // an absent phone or address erased both: any client that patched one field wiped
        // the centre's number and street without being asked to.
        foreach (['phone', 'address'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = $data[$field];
            $change[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        foreach (['name_ar', 'name_en', 'brand_color', 'secondary_color'] as $identity) {
            $value = $data[$identity] ?? null;

            if (is_string($value) && trim($value) !== '') {
                $change[$identity] = trim($value);
            }
        }

        if (array_key_exists('slogan', $data)) {
            $slogan = $data['slogan'];

            $change['slogan'] = is_string($slogan) && trim($slogan) !== '' ? trim($slogan) : null;
        }

        // The week arrives as `hours` from the console and as `opening_hours` from
        // anything older; both mean the same column.
        $weekSent = array_key_exists('hours', $data) || array_key_exists('opening_hours', $data);
        $week = array_key_exists('hours', $data)
            ? $data['hours']
            : ($data['opening_hours'] ?? null);

        // A save that carries the week must not be answered with success when there is
        // nowhere to put it: the desk would set the clinic's hours, be told they were
        // saved, and lose them. But a screen that was handed the week by this API sends
        // it back untouched, and that echo must not stop the rest of the form from
        // saving - the colour it was told to change included.
        if ($weekSent && ! OpeningHours::centreWeekExists()) {
            // The week this API answers with when nothing is stored: a client echoing it
            // is not asking for anything, so the save goes through without it.
            $echoed = $week === null || $week === OpeningHours::normalised(null);

            if (! $echoed) {
                abort(response()->json([
                    'message' => 'Opening hours cannot be saved yet: the database has no column for them.',
                    'reason' => 'hours_unavailable',
                ], 422));
            }

            $weekSent = false;
        }

        if ($weekSent) {
            $change['opening_hours'] = $week === null
                ? null
                : json_encode($week, JSON_UNESCAPED_UNICODE);
        }

        if (array_key_exists('reminder_hours', $data)) {
            $hours = array_values(array_unique(array_map(static fn (mixed $hour): int => (int) $hour, (array) ($data['reminder_hours'] ?? []))));
            sort($hours);

            $change['reminder_hours'] = $hours === [] ? null : (string) json_encode($hours);
        }

        DB::table('providers')->where('id', $provider)->update($change);

        $this->audit($request, $provider, 'provider.updated', 'provider', $provider, [], $change);

        // The save answers with the row as it now stands, not with the keys the request
        // happened to carry. A PATCH that changes only the slogan sends no phone and no
        // address, and reading the answer out of the change array answered 500 on a save
        // that had already been written - the worst shape of failure there is.
        $saved = (array) DB::table('providers')
            ->where('id', $provider)
            ->first(['display_name', 'phone', 'address', 'slogan', 'reminder_hours']);

        return response()->json([
            'provider_id' => $provider,
            'display_name' => $saved['display_name'] ?? null,
            'phone' => $saved['phone'] ?? null,
            'address' => $saved['address'] ?? null,
            'slogan' => $saved['slogan'] ?? null,
            'reminder_hours' => self::reminderHours($saved['reminder_hours'] ?? null),
            // What the save left behind, in the same two shapes the read returns, so a
            // screen that shows what it just saved shows the truth rather than its own
            // copy of the form.
            'opening_hours' => OpeningHours::legacy(self::storedHours($provider)),
            'hours' => OpeningHours::normalised(self::storedHours($provider)),
        ]);
    }

    /** The centre's stored week, as the row holds it, when it has a column to hold it. */
    private static function storedHours(string $provider): mixed
    {
        if (! OpeningHours::centreWeekExists()) {
            return null;
        }

        return DB::table('providers')->where('id', $provider)->value('opening_hours');
    }

    public function show(Request $request, string $provider): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $record = DB::table('providers')->where('id', $provider)->first();

        abort_if($record === null, 404);

        /** @var array<string, mixed> $row */
        $row = (array) $record;
        $branches = DB::table('branches')->where('provider_id', $provider)->count();

        return response()->json([
            'provider' => [
                'id' => $row['id'] ?? null,
                'display_name' => $row['display_name'] ?? null,
                'legal_name' => $row['legal_name'] ?? null,
                'phone' => $row['phone'] ?? null,
                'address' => $row['address'] ?? null,
                'status' => $row['status'] ?? null,
                'branches' => $branches,
                'reminder_hours' => self::reminderHours($row['reminder_hours'] ?? null),
                // The centre's own face: what it is called, the colour it picked, and
                // whether it has a logo. A surface that draws the institution reads these
                // three instead of the deployment's own name.
                'name_ar' => $row['name_ar'] ?? null,
                'name_en' => $row['name_en'] ?? null,
                'brand_color' => $row['brand_color'] ?? null,
                'secondary_color' => $row['secondary_color'] ?? null,
                // The line under the centre's name: null when it has none, so a surface
                // draws nothing rather than an empty line of padding.
                'slogan' => $row['slogan'] ?? null,
                // The logo the upload actually writes, not the older column beside it:
                // `provider_logos` holds the bytes and this is the address they answer on.
                // Reading `logo_path` here told a centre with a logo that it had none.
                'has_logo' => Branding::logoUrl($provider) !== null,
                // The currency the centre bills in. Every amount its screens print is said
                // in this one, so a centre that bills in riyals never reads a pound sign.
                'currency' => $row['default_currency'] ?? null,
                'logo_url' => Branding::logoUrl($provider),
                'logo_transparent_url' => Branding::logoTransparentUrl($provider),
                'pattern_url' => Branding::patternUrl($provider),
                // The centre's own week: the default every branch inherits. Returned in
                // the two shapes a branch is returned in, so one screen reads both the
                // same way - `opening_hours` as one string per day, `hours` with all
                // seven days named. Without this a settings screen could write the
                // centre's week and never read it back.
                // Nothing stored is nothing to say: a screen told "seven days, all
                // closed" sends that week back on the next save, and a centre that never
                // set hours would be stored as closed every day.
                'opening_hours' => self::storedHours($provider) === null ? null : OpeningHours::legacy($row['opening_hours'] ?? null),
                'hours' => self::storedHours($provider) === null ? null : OpeningHours::normalised($row['opening_hours'] ?? null),
            ],
            'viewer' => ['id' => $user->id],
        ]);
    }
}
