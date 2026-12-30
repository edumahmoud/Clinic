<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Display\DisplayTokens;
use App\Http\Controllers\Controller;
use App\Support\Branding;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The one thing a wall screen's link opens: its own branch's day.
 *
 * No session, so the monitor survives the night; and nothing else, so a link on a wall is
 * not a way into the clinic. What leaves here is the booking reference, the doctor's
 * display name, the state of the visit and its times - the four things the room reads.
 * No patient name, no phone, no price, no service, no other branch, no other day.
 *
 * A token that is unknown, revoked, or points at a branch that is no longer active is not
 * a token: the answer is 404 and it says nothing about which of the three it was.
 */
final class DisplayQueueController extends Controller
{
    /**
     * One instant, in the only form a client can read without guessing: UTC with its Z.
     *
     * The column is UTC and the string carried no zone, so a browser parsed it as local
     * time and the room showed a visit two hours before it happened.
     */
    private static function instant(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return CarbonImmutable::parse((string) $value, 'UTC')->toIso8601ZuluString();
    }

    /** The states that are still somebody's day: everything else has left the room. */
    private const IN_THE_ROOM = ['pending_approval', 'confirmed', 'checked_in', 'in_progress', 'completed'];

    public function __invoke(string $token): JsonResponse
    {
        $screen = DisplayTokens::resolve($token);

        abort_if($screen === null, 404, 'display_link_invalid');

        $branch = DB::table('branches')->where('id', $screen['branch_id'])->first(['name', 'timezone']);
        $provider = DB::table('providers')->where('id', $screen['provider_id'])->first(['name_ar', 'display_name', 'brand_color']);

        abort_if($branch === null || $provider === null, 404, 'display_link_invalid');

        $timezone = trim((string) ($branch->timezone ?? '')) === '' ? 'Africa/Cairo' : (string) $branch->timezone;
        $day = CarbonImmutable::now($timezone)->toDateString();

        $rows = DB::table('appointments as a')
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->where('a.provider_id', $screen['provider_id'])
            ->where('a.branch_id', $screen['branch_id'])
            ->whereBetween('a.starts_at', [$day.' 00:00:00', $day.' 23:59:59'])
            ->whereIn('a.status', self::IN_THE_ROOM)
            ->orderBy('a.starts_at')
            ->limit(200)
            ->get([
                'a.booking_reference',
                'a.status',
                'a.starts_at',
                'du.name as doctor_name',
                // When the patient arrived, and when the doctor began: the two times the
                // room is actually reading on the serving row.
                DB::raw("(select max(h.occurred_at) from appointment_status_history h where h.appointment_id = a.id and h.to_status = 'checked_in') as checked_in_at"),
                DB::raw("(select max(h.occurred_at) from appointment_status_history h where h.appointment_id = a.id and h.to_status = 'in_progress') as started_at"),
            ])
            ->map(static fn (object $row): array => [
                'reference' => (string) $row->booking_reference,
                'doctor' => $row->doctor_name === null ? null : (string) $row->doctor_name,
                'state' => (string) $row->status,
                // Every instant leaves as ISO 8601 in UTC, with its Z. The database holds
                // UTC without a zone, and a browser reads a bare "2026-12-30 19:59:36" as
                // its own local time: the room read a visit two hours early because of it.
                'starts_at' => self::instant($row->starts_at),
                'checked_in_at' => self::instant($row->checked_in_at),
                'started_at' => self::instant($row->started_at),
            ])
            ->all();

        // The screen is alive; the manager can see that much without seeing the room.
        DisplayTokens::seen($screen['id']);

        return response()
            ->json([
                'provider' => [
                    'name' => $provider->name_ar !== null && trim((string) $provider->name_ar) !== ''
                        ? (string) $provider->name_ar
                        : (string) $provider->display_name,
                    'colour' => $provider->brand_color === null ? null : (string) $provider->brand_color,
                    'logo_url' => Branding::logoUrl($screen['provider_id']),
                ],
                'branch' => ['name' => (string) $branch->name, 'timezone' => $timezone],
                'date' => $day,
                'rows' => $rows,
                'read_at' => now()->toIso8601String(),
            ])
            // The token is in this URL. A referrer header would carry it to whatever the
            // screen ever links to, and a cached copy would outlive a revocation.
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store, max-age=0');
    }
}
