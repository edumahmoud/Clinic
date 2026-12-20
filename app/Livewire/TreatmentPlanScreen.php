<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Models\User;
use App\Services\TreatmentPlans;
use App\Support\Display;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The doctor's plan for one patient: what was decided after the examination, what each
 * item costs, and which visit belongs to which item.
 *
 * The screen is the doctor's alone. It reads and writes through TreatmentPlans, so the
 * price snapshot, the closed plan and the tenant scoping are the service's rules, not
 * the screen's.
 */
#[Layout('components.layouts.app')]
final class TreatmentPlanScreen extends Component
{
    public string $provider = '';

    public string $patient = '';

    /** The visit the plan was opened from: its reference is what the address carries. */
    public string $appointment = '';

    public ?string $notice = null;

    public ?string $refusal = null;

    public string $itemServiceId = '';

    public string $itemTooth = '';

    public string $itemPrice = '';

    public string $itemSessions = '';

    /**
     * Which item each visit is pointed at, keyed by appointment id.
     *
     * @var array<string, string>
     */
    public array $linkChoice = [];

    public function mount(string $provider, string $appointment): void
    {
        $this->provider = $provider;

        // The plan is reached from a visit, and the visit names its patient: nothing
        // here takes a patient id from the address.
        $patient = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->value('patient_id');

        abort_unless(is_string($patient) && $patient !== '', 404);

        $this->patient = $patient;
        $this->appointment = $appointment;

        $user = Auth::guard('web')->user();
        $doctorId = $this->doctorProfileId();

        if (! $user instanceof User || $doctorId === null) {
            abort(403, 'doctor_profile_required');
        }

        // The plan is one centre's: a doctor reads it as a member of that centre, with an
        // active affiliation there, and only for a patient that centre has seen.
        $access = new ProviderAccess((string) $user->id);

        abort_unless($access->isMember($this->provider), 403, 'membership_required');

        abort_unless($this->affiliated($doctorId), 403, 'affiliation_required');

        abort_unless($this->patientIsKnown(), 404);
    }

    public function openPlan(TreatmentPlans $plans): void
    {
        $this->notice = null;
        $this->refusal = null;

        $user = Auth::guard('web')->user();
        $doctorId = $this->doctorProfileId();

        if (! $user instanceof User || $doctorId === null) {
            abort(403);
        }

        try {
            $plans->open($this->provider, $this->patient, $doctorId, $this->branchId(), (string) $user->id);
        } catch (InvalidArgumentException $refused) {
            $this->refusal = __('app.plan.refusals.'.$refused->getMessage());

            return;
        }

        $this->notice = __('app.plan.opened');
    }

    public function addItem(TreatmentPlans $plans): void
    {
        $this->notice = null;
        $this->refusal = null;

        $this->validate([
            'itemServiceId' => ['required', 'string', 'uuid'],
            'itemTooth' => ['nullable', 'string', 'max:60'],
            'itemPrice' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'itemSessions' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $planId = $this->openPlanId();

        if ($planId === null) {
            $this->refusal = __('app.plan.no_open_plan');

            return;
        }

        try {
            $plans->addItem($this->provider, $planId, [
                'provider_service_id' => $this->itemServiceId,
                'tooth_area' => trim($this->itemTooth) === '' ? null : trim($this->itemTooth),
                'price_minor' => trim($this->itemPrice) === '' ? null : Money::toMinor($this->itemPrice),
                'sessions' => trim($this->itemSessions) === '' ? null : (int) $this->itemSessions,
            ]);
        } catch (InvalidArgumentException $refused) {
            $this->refusal = __('app.plan.refusals.'.$refused->getMessage());

            return;
        }

        $this->notice = __('app.plan.item_added');
        $this->itemServiceId = '';
        $this->itemTooth = '';
        $this->itemPrice = '';
        $this->itemSessions = '';
    }

    public function setItemStatus(string $itemId, string $status, TreatmentPlans $plans): void
    {
        $this->notice = null;
        $this->refusal = null;

        try {
            $plans->setItemStatus($this->provider, $itemId, $status, $this->doctorProfileId());
        } catch (InvalidArgumentException $refused) {
            $this->refusal = __('app.plan.refusals.'.$refused->getMessage());

            return;
        }

        $this->notice = __('app.plan.item_saved');
    }

    /**
     * A follow-up visit is the item's session: the visit is pointed at the item, and no
     * price is created for it.
     */
    public function linkAppointment(string $appointmentId, TreatmentPlans $plans): void
    {
        $this->notice = null;
        $this->refusal = null;

        $itemId = $this->linkChoice[$appointmentId] ?? '';

        if ($itemId === '') {
            $this->refusal = __('app.plan.pick_item');

            return;
        }

        try {
            $plans->attachAppointment($this->provider, $appointmentId, $itemId);
        } catch (InvalidArgumentException $refused) {
            $this->refusal = __('app.plan.refusals.'.$refused->getMessage());

            return;
        }

        $this->notice = __('app.plan.visit_linked');
    }

    public function render(): mixed
    {
        $doctorId = $this->doctorProfileId();
        $timezone = $this->branchTimezone();

        // The patient is read through a visit at this centre, never from the table by
        // id: a typed id from another clinic must not draw that patient's name or phone.
        $patientRow = DB::table('patients as pt')
            ->join('appointments as a', 'a.patient_id', '=', 'pt.id')
            ->where('a.provider_id', $this->provider)
            ->where('pt.id', $this->patient)
            ->first(['pt.display_name', 'pt.phone']);
        /** @var array<string, mixed> $patient */
        $patient = $patientRow === null ? [] : (array) $patientRow;

        $planRows = DB::table('treatment_plans')
            ->where('provider_id', $this->provider)
            ->where('patient_id', $this->patient)
            ->where('doctor_profile_id', (string) $doctorId)
            ->orderByDesc('opened_at')
            ->get(['id', 'status', 'opened_at', 'notes'])
            ->all();

        $plans = [];

        foreach ($planRows as $planRow) {
            /** @var array<string, mixed> $row */
            $row = (array) $planRow;

            $itemRows = DB::table('treatment_plan_items as i')
                ->leftJoin('provider_services as s', 's.id', '=', 'i.provider_service_id')
                ->where('i.provider_id', $this->provider)
                ->where('i.plan_id', (string) $row['id'])
                ->orderBy('i.sort_order')
                ->get([
                    'i.id',
                    'i.tooth_area',
                    'i.price_minor',
                    'i.currency',
                    'i.sessions',
                    'i.status',
                    's.name_ar as service_name',
                ])
                ->all();

            $items = [];

            foreach ($itemRows as $itemRow) {
                /** @var array<string, mixed> $item */
                $item = (array) $itemRow;

                $items[] = [
                    'id' => (string) $item['id'],
                    'service' => $item['service_name'] === null ? '—' : (string) $item['service_name'],
                    'tooth' => $item['tooth_area'] === null ? null : (string) $item['tooth_area'],
                    'price' => number_format(((int) $item['price_minor']) / 100, 2).' '.((string) $item['currency']),
                    'sessions' => (int) $item['sessions'],
                    'status' => (string) $item['status'],
                ];
            }

            $plans[] = [
                'id' => (string) $row['id'],
                'status' => (string) $row['status'],
                'opened' => Display::date((string) $row['opened_at'], $timezone),
                'notes' => $row['notes'] === null ? null : (string) $row['notes'],
                'items' => $items,
                'open' => in_array((string) $row['status'], ['draft', 'active'], true),
            ];
        }

        $appointmentRows = DB::table('appointments')
            ->where('provider_id', $this->provider)
            ->where('patient_id', $this->patient)
            ->where('doctor_profile_id', (string) $doctorId)
            ->whereIn('status', ['confirmed', 'checked_in', 'in_progress'])
            ->orderBy('starts_at')
            ->limit(20)
            ->get(['id', 'booking_reference', 'starts_at', 'plan_item_id'])
            ->all();

        $appointments = [];

        foreach ($appointmentRows as $appointmentRow) {
            /** @var array<string, mixed> $data */
            $data = (array) $appointmentRow;

            $appointments[] = [
                'id' => (string) $data['id'],
                'reference' => (string) $data['booking_reference'],
                'date' => Display::date((string) $data['starts_at'], $timezone),
                'item' => $data['plan_item_id'] === null ? null : (string) $data['plan_item_id'],
            ];
        }

        $serviceRows = DB::table('provider_services')
            ->where('provider_id', $this->provider)
            ->where('status', 'active')
            ->orderBy('name_ar')
            ->get(['id', 'name_ar', 'kind', 'list_price_minor', 'default_sessions', 'currency'])
            ->all();

        $services = [];

        foreach ($serviceRows as $serviceRow) {
            /** @var array<string, mixed> $data */
            $data = (array) $serviceRow;

            $services[] = [
                'id' => (string) $data['id'],
                'name' => (string) $data['name_ar'],
                'kind' => (string) $data['kind'],
                'price' => $data['list_price_minor'] === null
                    ? null
                    : number_format(((int) $data['list_price_minor']) / 100, 2).' '.((string) $data['currency']),
                'sessions' => $data['default_sessions'] === null ? null : (int) $data['default_sessions'],
            ];
        }

        return view('livewire.treatment-plan-screen', [
            'patientName' => (string) ($patient['display_name'] ?? '—'),
            'plans' => $plans,
            'appointments' => $appointments,
            'services' => $services,
        ]);
    }

    /**
     * The doctor is on this centre's staff, today.
     */
    private function affiliated(string $doctorId): bool
    {
        return DB::table('doctor_affiliations')
            ->where('provider_id', $this->provider)
            ->where('doctor_profile_id', $doctorId)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * The patient has a visit at this centre, so this centre may show them.
     */
    private function patientIsKnown(): bool
    {
        return DB::table('appointments')
            ->where('provider_id', $this->provider)
            ->where('patient_id', $this->patient)
            ->exists();
    }

    private function doctorProfileId(): ?string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return null;
        }

        $id = DB::table('doctor_profiles')->where('user_id', (string) $user->id)->value('id');

        return is_string($id) ? $id : null;
    }

    private function openPlanId(): ?string
    {
        $doctorId = $this->doctorProfileId();

        if ($doctorId === null) {
            return null;
        }

        $id = DB::table('treatment_plans')
            ->where('provider_id', $this->provider)
            ->where('patient_id', $this->patient)
            ->where('doctor_profile_id', $doctorId)
            ->whereIn('status', ['draft', 'active'])
            ->orderByDesc('opened_at')
            ->value('id');

        return is_string($id) ? $id : null;
    }

    private function branchId(): ?string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return null;
        }

        $doctorId = DB::table('doctor_profiles')->where('user_id', (string) $user->id)->value('id');

        if (is_string($doctorId)) {
            $branch = DB::table('doctor_affiliations')
                ->where('provider_id', $this->provider)
                ->where('doctor_profile_id', $doctorId)
                ->value('branch_id');

            if (is_string($branch)) {
                return $branch;
            }
        }

        $fallback = DB::table('branches')
            ->where('provider_id', $this->provider)
            ->orderBy('code')
            ->value('id');

        return is_string($fallback) ? $fallback : null;
    }

    private function branchTimezone(): string
    {
        $timezone = DB::table('branches')
            ->where('provider_id', $this->provider)
            ->orderBy('code')
            ->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Africa/Cairo';
    }
}
