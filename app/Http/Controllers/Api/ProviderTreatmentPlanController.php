<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TreatmentPlans;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The doctor's side of a treatment plan: opening one, adding what it will take, and
 * hanging a visit on one of its items.
 *
 * A plan is the doctor's decision about a patient he is treating, so the authority is his
 * and the owner's - never a delegate's, and never another doctor's. The service underneath
 * already refuses a plan for a stranger, a second link to one visit and a closed plan; this
 * controller only decides who may ask, and turns the service's refusals into answers the
 * console can say.
 */
final class ProviderTreatmentPlanController extends Controller
{
    public function __construct(private readonly TreatmentPlans $plans) {}

    public function open(Request $request, string $provider): JsonResponse
    {
        $data = $request->validate([
            'patient_id' => ['required', 'string'],
            'doctor_profile_id' => ['required', 'string'],
            'branch_id' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $user = $this->user($request);
        $this->assertThePlansDoctor($provider, (string) $data['doctor_profile_id'], (string) $user->id);

        try {
            $id = $this->plans->open(
                $provider,
                (string) $data['patient_id'],
                (string) $data['doctor_profile_id'],
                ($data['branch_id'] ?? null) === null ? null : (string) $data['branch_id'],
                (string) $user->id,
                ($data['notes'] ?? null) === null ? null : (string) $data['notes'],
            );
        } catch (InvalidArgumentException $refusal) {
            return $this->refused($refusal);
        }

        return response()->json(['id' => $id], 201);
    }

    /**
     * The plan, its items and how far each one has got.
     *
     * A session is an appointment hanging on the item, so the counter is read from the
     * visits themselves: booked is every visit that is still standing, completed is the
     * ones the doctor finished. Nothing is stored twice.
     */
    public function show(string $provider, string $plan): JsonResponse
    {
        $planRow = DB::table('treatment_plans as p')
            ->leftJoin('patients as pt', 'pt.id', '=', 'p.patient_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'p.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'd.user_id')
            ->where('p.provider_id', $provider)
            ->where('p.id', $plan)
            ->first([
                'p.id',
                'p.patient_id',
                'p.doctor_profile_id',
                'p.branch_id',
                'p.status',
                'p.notes',
                'p.opened_at',
                'pt.display_name as patient_name',
                'du.name as doctor_name',
            ]);

        if ($planRow === null) {
            return response()->json(['reason' => 'plan_not_found'], 404);
        }

        /** @var array<string, mixed> $planData */
        $planData = (array) $planRow;

        $items = DB::table('treatment_plan_items as i')
            ->leftJoin('provider_services as s', 's.id', '=', 'i.provider_service_id')
            ->where('i.provider_id', $provider)
            ->where('i.plan_id', $plan)
            ->orderBy('i.sort_order')
            ->get([
                'i.id',
                'i.provider_service_id',
                'i.sessions',
                'i.price_minor',
                'i.currency',
                'i.status',
                'i.sort_order',
                's.name_ar',
                's.name_en',
                's.kind',
            ])
            ->all();

        // One query for the visits of every item, so the counter costs no statement per row.
        $visits = DB::table('appointments')
            ->where('provider_id', $provider)
            ->whereIn('plan_item_id', array_map(static fn (object $row): string => (string) $row->id, $items))
            ->get(['id', 'plan_item_id', 'status', 'starts_at'])
            ->all();

        $byItem = [];
        foreach ($visits as $visit) {
            /** @var array<string, mixed> $row */
            $row = (array) $visit;
            $key = (string) $row['plan_item_id'];
            $byItem[$key] ??= ['booked' => 0, 'completed' => 0];
            $byItem[$key]['booked']++;
            if ((string) $row['status'] === 'completed') {
                $byItem[$key]['completed']++;
            }
        }

        return response()->json([
            'id' => (string) $planData['id'],
            'patient_id' => (string) $planData['patient_id'],
            'patient_name' => (string) ($planData['patient_name'] ?? ''),
            'doctor_profile_id' => (string) $planData['doctor_profile_id'],
            'doctor_name' => (string) ($planData['doctor_name'] ?? ''),
            'branch_id' => $planData['branch_id'],
            'status' => (string) $planData['status'],
            'notes' => $planData['notes'],
            'opened_at' => $planData['opened_at'],
            'items' => array_map(static function (object $row) use ($byItem): array {
                /** @var array<string, mixed> $item */
                $item = (array) $row;
                $counts = $byItem[(string) $item['id']] ?? ['booked' => 0, 'completed' => 0];

                return [
                    'id' => (string) $item['id'],
                    'provider_service_id' => (string) $item['provider_service_id'],
                    'name_ar' => $item['name_ar'],
                    'name_en' => $item['name_en'],
                    'kind' => (string) ($item['kind'] ?? 'direct'),
                    'sessions' => (int) $item['sessions'],
                    'booked' => $counts['booked'],
                    'completed' => $counts['completed'],
                    'price_minor' => $item['price_minor'] === null ? null : (int) $item['price_minor'],
                    'currency' => $item['currency'],
                    'status' => (string) $item['status'],
                    'sort_order' => (int) $item['sort_order'],
                ];
            }, $items),
        ]);
    }

    /**
     * The plans of one patient, newest first: what the visit screen reads to say that
     * this patient is on a plan and how far it has got.
     */
    public function forPatient(string $provider, string $patient): JsonResponse
    {
        $plans = DB::table('treatment_plans')
            ->where('provider_id', $provider)
            ->where('patient_id', $patient)
            ->orderByDesc('opened_at')
            ->get(['id'])
            ->all();

        return response()->json([
            'data' => array_map(fn (object $row): array => $this->show($provider, (string) $row->id)->getData(true), $plans),
        ]);
    }

    public function addItem(Request $request, string $provider, string $plan): JsonResponse
    {
        $data = $request->validate([
            'provider_service_id' => ['required', 'string'],
            'sessions' => ['nullable', 'integer', 'min:1', 'max:60'],
            'price_minor' => ['nullable', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $doctorId = DB::table('treatment_plans')
            ->where('provider_id', $provider)
            ->where('id', $plan)
            ->value('doctor_profile_id');

        if ($doctorId === null) {
            return response()->json(['reason' => 'plan_not_found'], 404);
        }

        $this->assertThePlansDoctor($provider, (string) $doctorId, (string) $this->user($request)->id);

        try {
            $id = $this->plans->addItem($provider, $plan, array_filter($data, static fn ($value): bool => $value !== null));
        } catch (InvalidArgumentException $refusal) {
            return $this->refused($refusal);
        }

        return response()->json(['id' => $id], 201);
    }

    /**
     * One visit becomes a session of one item.
     *
     * The service refuses a visit of another patient or another doctor, and a visit that
     * already carries an item, so this is the whole of the rule: the doctor says which
     * session of his plan this visit is.
     */
    public function attach(Request $request, string $provider, string $appointment): JsonResponse
    {
        $data = $request->validate([
            'plan_item_id' => ['required', 'string'],
        ]);

        $doctorId = DB::table('treatment_plan_items as i')
            ->join('treatment_plans as p', 'p.id', '=', 'i.plan_id')
            ->where('i.provider_id', $provider)
            ->where('i.id', (string) $data['plan_item_id'])
            ->value('p.doctor_profile_id');

        if ($doctorId === null) {
            return response()->json(['reason' => 'plan_item_not_found'], 404);
        }

        $this->assertThePlansDoctor($provider, (string) $doctorId, (string) $this->user($request)->id);

        try {
            $this->plans->attachAppointment($provider, $appointment, (string) $data['plan_item_id']);
        } catch (InvalidArgumentException $refusal) {
            return $this->refused($refusal);
        }

        return response()->json(['attached' => true]);
    }

    private function assertThePlansDoctor(string $provider, string $doctorProfileId, string $userId): void
    {
        $isTheDoctor = DB::table('doctor_profiles')
            ->where('id', $doctorProfileId)
            ->where('user_id', $userId)
            ->exists();

        // The owner runs the centre and may record on the doctor's behalf; a delegate
        // holding clinical may not - this is the doctor's own decision about his patient.
        $isOwner = (new ProviderAccess($userId))->hasRole($provider, 'provider_supervisor');

        abort_unless($isTheDoctor || $isOwner, 403, 'not_the_plan_doctor');
    }

    private function refused(InvalidArgumentException $refusal): JsonResponse
    {
        return response()->json(['reason' => $refusal->getMessage()], 422);
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return $user;
    }
}
