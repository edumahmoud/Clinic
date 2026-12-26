<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\BranchTime;
use App\Http\Controllers\Concerns\AnswersRefusals;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Scheduling\DoctorApology;
use App\Scheduling\DoctorWeekScope;
use App\Scheduling\ScheduleLeaves;
use App\Scheduling\ScheduleRefused;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The doctor's own diary, as the web reads it.
 *
 * The clinic administers the working days; what the doctor keeps is the apology. This
 * controller is the second half of that rule: it shows the week the clinic published
 * (read-only, so the doctor can see what he is apologising for) and records the apology
 * through `DoctorApology`, the same service the Livewire screen uses, so the visits
 * inside the window are answered for exactly as they are there.
 *
 * Everything is scoped to the signed-in doctor's own profile: an offering that belongs
 * to another doctor is refused, and no provider membership is consulted.
 */
final class MeDoctorDiaryController extends Controller
{
    use AnswersRefusals;

    public function __construct(private readonly ScheduleLeaves $leaves) {}

    public function show(Request $request): JsonResponse
    {
        $doctorId = $this->doctorProfileId($request);

        $rows = DB::table('doctor_service_branches as o')
            ->join('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.doctor_profile_id', $doctorId)
            ->where('o.status', 'active')
            ->orderBy('s.name_ar')
            ->get([
                'o.id',
                'o.provider_id',
                'o.branch_id',
                's.name_ar',
                's.name_en',
                'b.name as branch_name',
            ]);

        $offerings = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $offering */
            $offering = (array) $row;
            $providerId = (string) $offering['provider_id'];
            $offeringId = (string) $offering['id'];
            $timezone = $offering['branch_id'] === null
                ? $this->scheduleTimezone($providerId, $offeringId)
                : BranchTime::timezone($providerId, (string) $offering['branch_id']);

            $offerings[] = [
                'id' => $offeringId,
                'provider_id' => $providerId,
                'service_ar' => $offering['name_ar'] === null ? null : (string) $offering['name_ar'],
                'service_en' => $offering['name_en'] === null ? null : (string) $offering['name_en'],
                'branch_name' => $offering['branch_name'] === null ? null : (string) $offering['branch_name'],
                'timezone' => $timezone,
                'schedule' => $this->publishedSchedule($providerId, $offeringId),
                'leaves' => $this->leaves->list($providerId, $offeringId),
            ];
        }

        return response()->json([
            'doctor_profile_id' => $doctorId,
            'offerings' => $offerings,
        ]);
    }

    public function apologise(Request $request, DoctorApology $apology, string $offering): JsonResponse
    {
        $doctorId = $this->doctorProfileId($request);

        $record = DB::table('doctor_service_branches')->where('id', $offering)->first();

        if ($record === null) {
            return response()->json(['reason' => 'offering_not_found'], 404);
        }

        /** @var array<string, mixed> $row */
        $row = (array) $record;

        // A window on another doctor's diary is not this doctor's to close.
        abort_unless((string) $row['doctor_profile_id'] === $doctorId, 403, 'not_yours');

        $payload = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $providerId = (string) $row['provider_id'];
        $timezone = $row['branch_id'] === null
            ? $this->scheduleTimezone($providerId, $offering)
            : BranchTime::timezone($providerId, (string) $row['branch_id']);

        $from = CarbonImmutable::createFromFormat('Y-m-d', (string) $payload['from'], $timezone)?->startOfDay();
        $to = CarbonImmutable::createFromFormat('Y-m-d', (string) $payload['to'], $timezone)?->endOfDay();

        abort_if($from === null || $to === null, 422, 'apology_window_invalid');

        /** @var User $user */
        $user = $request->user();

        try {
            $result = $apology->record(
                $providerId,
                $offering,
                (string) $user->id,
                'doctor',
                $from,
                $to,
                isset($payload['reason']) ? (string) $payload['reason'] : null,
            );
        } catch (ScheduleRefused $refused) {
            return $this->refusal($refused);
        }

        // The counts are the point of the answer: how many visits were cancelled on the
        // clinic's account, and how many of those wait for the desk to give money back.
        return response()->json([
            'cancelled' => count($result['cancelled']),
            'voided' => count($result['voided']),
            'needs_refund' => count($result['needs_refund']),
            'leave' => $result['leave'],
        ], 201);
    }

    private function doctorProfileId(Request $request): string
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $profile = DB::table('doctor_profiles')->where('user_id', (string) $user->id)->value('id');

        abort_if($profile === null, 403, 'doctor_profile_required');

        return (string) $profile;
    }

    /**
     * The published week of one offering, and only that: a draft says nothing about when
     * a patient can be seen, so it is not part of what the doctor reads here.
     *
     * @return array{version: int|null, timezone: string|null, rules: array<int, array<string, mixed>>}
     */
    private function publishedSchedule(string $providerId, string $offeringId): array
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id']);

        if ($offering === null) {
            return ['version' => null, 'timezone' => null, 'rules' => []];
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;

        // The week is the doctor's in the branch, not the service's: two services in one
        // branch read the same week, and a week published before he had a service counts.
        $schedule = DoctorWeekScope::published(
            $providerId,
            (string) ($offeringRow['doctor_profile_id'] ?? ''),
            $offeringId,
            (string) ($offeringRow['branch_id'] ?? ''),
        );

        if ($schedule === null) {
            return ['version' => null, 'timezone' => null, 'rules' => []];
        }

        $row = $schedule;

        $rules = DB::table('doctor_schedule_rules')
            ->where('provider_id', $providerId)
            ->where('schedule_id', (string) $row['id'])
            ->orderBy('weekday')
            ->orderBy('local_start')
            ->get()
            ->map(static function (object $rule): array {
                /** @var array<string, mixed> $data */
                $data = (array) $rule;

                return [
                    'weekday' => (int) $data['weekday'],
                    'local_start' => (string) $data['local_start'],
                    'local_end' => (string) $data['local_end'],
                    'break_start' => $data['break_start'] === null ? null : (string) $data['break_start'],
                    'break_end' => $data['break_end'] === null ? null : (string) $data['break_end'],
                    'max_appointments' => $data['max_appointments'] === null ? null : (int) $data['max_appointments'],
                ];
            })
            ->values()
            ->all();

        return [
            'version' => (int) $row['schedule_version'],
            'timezone' => (string) $row['timezone'],
            'rules' => $rules,
        ];
    }

    private function scheduleTimezone(string $providerId, string $offeringId): string
    {
        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $providerId)
            ->where('id', $offeringId)
            ->first(['doctor_profile_id', 'branch_id']);

        if ($offering === null) {
            return 'Africa/Cairo';
        }

        /** @var array<string, mixed> $offeringRow */
        $offeringRow = (array) $offering;

        $week = DoctorWeekScope::published(
            $providerId,
            (string) ($offeringRow['doctor_profile_id'] ?? ''),
            $offeringId,
            (string) ($offeringRow['branch_id'] ?? ''),
        );

        $timezone = $week === null ? null : (string) $week['timezone'];

        return $timezone !== '' ? $timezone : 'Africa/Cairo';
    }
}
