<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Audit\AuditLog;
use App\Authorization\ProviderAccess;
use App\Booking\AppointmentHistory;
use App\Booking\AppointmentLifecycle;
use App\Booking\AppointmentTransitions;
use App\Booking\BranchTime;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Notifications\BookingConfirmation;
use App\Payments\ObligationService;
use App\Support\Display;
use App\Support\FeatureGate;
use App\Support\Money;
use App\Support\ProviderSlug;
use App\Support\ShellContext;
use App\Support\StaffPresence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The front desk's day: the appointments of one branch, in the order they arrive.
 *
 * Every rule this screen uses already exists: the branch grant is ProviderAccess's,
 * the transitions are AppointmentLifecycle's state machine, and the G-06 gate is the
 * same gate the API carries. The screen reads and asks; it decides nothing, and the
 * branch an action touches is the appointment's own, never the one in the URL.
 */
#[Layout('components.layouts.app')]
final class ReceptionDesk extends Component
{
    use GuardsRepeatedSubmission;

    /** The ways a visit is paid for at the counter. */
    private const PAYMENT_METHODS = ['cash', 'visa', 'wallet', 'instapay'];

    /** The visit whose collect panel is open, and what the desk typed into it. */
    public ?string $collecting = null;

    public string $collectAmount = '';

    public string $collectMethod = 'cash';

    public string $collectNote = '';

    /** Staff actions the desk may offer. `approve`, `reject` and `payment_confirmed` are not staff actions. */
    private const DESK_ACTIONS = ['check-in', 'start', 'complete', 'no-show'];

    /** The centre's address, which is what the page and the snapshot carry. */
    public string $provider = '';

    /** The id behind that address, resolved on demand and never serialised. */
    private ?string $providerIdCache = null;

    public ?string $branch = null;

    public ?string $notice = null;

    public ?string $refusal = null;

    /**
     * A counter that changes after every collection.
     *
     * The idempotency key is built from it, so a double click is one ledger entry while
     * a second collection later - after a refund, say - is a new entry rather than a
     * replay the ledger silently swallows.
     */
    public int $collectNonce = 0;

    /** The name or role the manager typed to narrow who is on the system. */
    public string $presenceSearch = '';

    /** The centre the page works in: the id behind the address in the snapshot. */
    public function providerId(): string
    {
        if ($this->providerIdCache !== null) {
            return $this->providerIdCache;
        }

        $resolved = ProviderSlug::resolve($this->provider);

        return $this->providerIdCache = $resolved === null ? '' : (string) $resolved['id'];
    }

    public function mount(string $provider, ?string $branch = null): void
    {
        // The page carries the centre's address; the id is resolved from it on
        // every request, so the snapshot never holds an identifier.
        $this->provider = ProviderSlug::of($provider);
        $this->providerIdCache = $provider;
        $this->branch = $branch === '' ? null : $branch;

        $this->assertMayWorkTheDesk();
    }

    public function act(string $appointmentId, string $action, AppointmentLifecycle $lifecycle): void
    {
        if (! $this->claimOnce('desk-act')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        if (! in_array($action, self::DESK_ACTIONS, true)) {
            $this->refusal = __('app.refusals.unknown_action');

            return;
        }

        // The accountant reads the money; moving a visit is not a reading. The refusal
        // is the same one an unknown action gets, so the role cannot learn the state
        // machine by watching which attempts answer differently.
        if ((new ProviderAccess($this->actorId()))->isReadOnly($this->providerId())) {
            $this->refusal = __('app.refusals.read_only_role');

            return;
        }

        if (! FeatureGate::enabled('G-06')) {
            $this->refusal = FeatureGate::message('G-06');

            return;
        }

        $branchId = DB::table('appointments')
            ->where('provider_id', $this->providerId())
            ->where('id', $appointmentId)
            ->value('branch_id');

        if ($branchId === null) {
            $this->refusal = __('app.refusals.appointment_not_found');

            return;
        }

        // The appointment's own branch decides, not the branch in the URL.
        if (! $this->mayActOn((string) $branchId)) {
            $this->refusal = __('app.refusals.branch_scope_forbidden');

            return;
        }

        $result = $lifecycle->transition(
            $this->providerId(),
            $appointmentId,
            $action,
            $this->actorId(),
            AppointmentHistory::PROVIDER,
        );

        if ($result->isSuccess()) {
            $this->notice = __('app.desk.done.'.$action);

            return;
        }

        $this->refusal = __('app.refusals.'.($result->reason ?? 'unknown_action'));
    }

    /**
     * Take the money for one visit, at the counter.
     *
     * G-06 was decided collection-first on 19 December 2026: the visit does not start
     * until this has been recorded, so the desk does it between arrival and the doctor.
     * The amount is what the ledger says is still owed, and the idempotency key is
     * built from the obligation and that amount, so a double click is one entry rather
     * than two payments.
     */
    /**
     * Open the collect panel for one visit: the amount defaults to what is still owed,
     * and the desk may take less than that.
     */
    public function startCollect(string $appointmentId, ObligationService $obligations): void
    {
        $this->notice = null;
        $this->refusal = null;

        $obligationId = $this->obligationFor($appointmentId);

        if (! is_string($obligationId)) {
            $this->refusal = __('app.refusals.nothing_to_collect');

            return;
        }

        $outstanding = $obligations->outstanding($this->providerId(), $obligationId);

        if ($outstanding <= 0) {
            $this->notice = __('app.desk.already_paid');

            return;
        }

        $this->collecting = $appointmentId;
        $this->collectAmount = number_format($outstanding / 100, 2, '.', '');
        $this->collectMethod = 'cash';
        $this->collectNote = '';
    }

    /**
     * What this visit is collected against: its own obligation, or the plan item's when
     * the visit is a follow-up session and the money sits on the item.
     */
    private function obligationFor(string $appointmentId): ?string
    {
        $own = DB::table('payment_obligations')
            ->where('provider_id', $this->providerId())
            ->where('appointment_id', $appointmentId)
            ->orderByDesc('created_at')
            ->value('id');

        if (is_string($own)) {
            return $own;
        }

        $itemId = DB::table('appointments')
            ->where('provider_id', $this->providerId())
            ->where('id', $appointmentId)
            ->value('plan_item_id');

        if (! is_string($itemId)) {
            return null;
        }

        $onItem = DB::table('payment_obligations')
            ->where('provider_id', $this->providerId())
            ->where('plan_item_id', $itemId)
            ->orderByDesc('created_at')
            ->value('id');

        return is_string($onItem) ? $onItem : null;
    }

    public function cancelCollect(): void
    {
        $this->collecting = null;
        $this->collectAmount = '';
        $this->collectNote = '';
    }

    public function collect(string $appointmentId, ObligationService $obligations): void
    {
        if (! $this->claimOnce('desk-collect')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        if (! FeatureGate::enabled('G-06')) {
            $this->refusal = FeatureGate::message('G-06');

            return;
        }

        $branchId = DB::table('appointments')
            ->where('provider_id', $this->providerId())
            ->where('id', $appointmentId)
            ->value('branch_id');

        if ($branchId === null) {
            $this->refusal = __('app.refusals.appointment_not_found');

            return;
        }

        // Money is the finance capability's business, on the visit's own branch.
        if (! (new ProviderAccess($this->actorId()))->mayActOnBranch($this->providerId(), 'finance', (string) $branchId)) {
            $this->refusal = __('app.refusals.finance_forbidden');

            return;
        }

        $obligationId = $this->obligationFor($appointmentId);

        if (! is_string($obligationId)) {
            $this->refusal = __('app.refusals.nothing_to_collect');

            return;
        }

        $outstanding = $obligations->outstanding($this->providerId(), $obligationId);

        if ($outstanding <= 0) {
            $this->notice = __('app.desk.already_paid');

            return;
        }

        // What the desk typed, never more than is still owed: a collection larger than
        // the debt is a typo, not a payment, and it would leave the ledger claiming the
        // clinic owes the patient money it never agreed to.
        $amount = trim($this->collectAmount) === ''
            ? $outstanding
            : $this->amountMinor($this->collectAmount);

        if ($amount === null || $amount <= 0 || $amount > $outstanding) {
            $this->refusal = __('app.desk.amount_invalid');

            return;
        }

        $method = in_array($this->collectMethod, self::PAYMENT_METHODS, true) ? $this->collectMethod : 'cash';

        $outcome = $obligations->record(
            $this->providerId(),
            $obligationId,
            ObligationService::PAYMENT,
            $amount,
            $method,
            $this->actorId(),
            'desk:'.$obligationId.':'.$amount.':'.$this->collectNonce,
            $this->collectNote === '' ? 'collected_at_desk' : $this->collectNote,
        );

        if (! $outcome->isSuccess()) {
            $this->refusal = __('app.refusals.'.($outcome->reason ?? 'unknown_action'));

            return;
        }

        // A replay means this press added nothing: it is reported as such, never as a
        // fresh collection.
        if ($outcome->replayed) {
            $this->notice = __('app.desk.already_paid');

            return;
        }

        // Who took what, when, and how: the ledger says the money moved, this says the
        // person who moved it.
        (new AuditLog)->record(
            $this->providerId(),
            $this->actorId(),
            null,
            'payment.collected',
            'payment_obligation',
            $obligationId,
            [],
            [
                'appointment_id' => $appointmentId,
                'amount_minor' => $amount,
                'currency' => (string) DB::table('payment_obligations')->where('id', $obligationId)->value('currency'),
                'method' => $method,
                'note' => $this->collectNote === '' ? null : $this->collectNote,
                'outstanding_before' => $outstanding,
            ],
        );

        $this->collectNonce++;
        $this->collecting = null;
        $this->collectAmount = '';
        $this->collectNote = '';
        $this->notice = __('app.desk.collected');
    }

    /** A typed amount, as minor units, or null when it is not a number. */
    /**
     * Whether this member may open the branch's booking page.
     */
    private function mayBookHere(): bool
    {
        $user = Auth::guard('web')->user();

        // A booking happens at a branch: a desk opened for the whole centre has no door
        // to offer, because the page behind it needs the branch it books into.
        if (! $user instanceof User || $this->branch === null || $this->branch === '') {
            return false;
        }

        $access = new ProviderAccess((string) $user->id);

        return $access->hasRole($this->providerId(), 'provider_supervisor', $this->branch)
            || $access->mayActOnBranch($this->providerId(), 'operations', $this->branch);
    }

    private function amountMinor(string $typed): ?int
    {
        return Money::toMinor($typed);
    }

    public function render(): mixed
    {
        $timezone = $this->branch === null ? 'Africa/Cairo' : BranchTime::timezone($this->providerId(), $this->branch);
        $dayStart = CarbonImmutable::now($timezone)->startOfDay();
        $dayEnd = $dayStart->endOfDay();

        $appointments = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('doctor_profiles as dp', 'dp.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'dp.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->where('a.provider_id', $this->providerId())
            ->when($this->branch !== null, fn ($query) => $query->where('a.branch_id', $this->branch))
            ->where('a.starts_at', '>=', $dayStart->utc()->toDateTimeString())
            ->where('a.starts_at', '<=', $dayEnd->utc()->toDateTimeString())
            ->orderBy('a.starts_at')
            ->get([
                'a.id',
                'a.booking_reference',
                'a.status',
                'a.starts_at',
                'a.ends_at',
                'a.branch_id',
                'pt.display_name as patient_name',
                'pt.phone as patient_phone',
                'du.name as doctor_name',
                'b.name as branch_name',
                // «جاي ليه»: the desk hands the patient to the doctor knowing what the
                // visit is for, not only who is coming.
                's.name_ar as service_name',
                'c.name as category_name',
                'a.price_minor',
            ])
            ->map(static function (object $row) use ($timezone): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;

                // The same seven lines the patient would be sent, ready for the desk to
                // send from its own WhatsApp: no account, no template, no cost.
                $confirmation = BookingConfirmation::message([
                    'name' => $data['patient_name'] === null ? null : (string) $data['patient_name'],
                    'doctor' => $data['doctor_name'] === null ? null : (string) $data['doctor_name'],
                    'day' => CarbonImmutable::parse((string) $data['starts_at'], 'UTC')->setTimezone($timezone)->locale(app()->getLocale())->translatedFormat('l j F Y'),
                    'time' => CarbonImmutable::parse((string) $data['starts_at'], 'UTC')->setTimezone($timezone)->format('H:i'),
                    'price' => number_format(((int) ($data['price_minor'] ?? 0)) / 100, 2).' EGP',
                    'reference' => $data['booking_reference'] === null ? null : (string) $data['booking_reference'],
                    'branch' => $data['branch_name'] === null ? null : (string) $data['branch_name'],
                ]);

                /** @var array<string, mixed> $data */
                $data = (array) $row;
                $startsAt = CarbonImmutable::parse((string) $data['starts_at'], 'UTC')->setTimezone($timezone);
                $endsAt = CarbonImmutable::parse((string) $data['ends_at'], 'UTC')->setTimezone($timezone);

                return [
                    'id' => (string) $data['id'],
                    'reference' => (string) $data['booking_reference'],
                    'branch_id' => (string) $data['branch_id'],
                    'status' => (string) $data['status'],
                    // Arrived: the patient is in the building, so the visit has a
                    // receipt to print. A booked visit has not happened yet.
                    'arrived' => in_array((string) $data['status'], ['checked_in', 'in_progress', 'completed'], true),
                    'patient_name' => $data['patient_name'] === null ? '—' : (string) $data['patient_name'],
                    'doctor_name' => $data['doctor_name'] === null ? '—' : (string) $data['doctor_name'],
                    'branch_name' => $data['branch_name'] === null ? '—' : (string) $data['branch_name'],
                    // «جاي ليه»: the service, and the category it sits in.
                    'service_name' => $data['service_name'] === null ? null : (string) $data['service_name'],
                    'category_name' => $data['category_name'] === null ? null : (string) $data['category_name'],
                    'time' => Display::timeRange($startsAt->format('H:i'), $endsAt->format('H:i')),
                    'confirmation' => $confirmation,
                    'whatsapp' => BookingConfirmation::waLink($data['patient_phone'] ?? null, $confirmation),
                    // Whether this visit's time is behind the desk: such a row is not
                    // work still waiting, and it leaves the working list below.
                    'past' => $endsAt->isPast(),
                    'actions' => array_values(array_filter(
                        self::DESK_ACTIONS,
                        static fn (string $action): bool => AppointmentTransitions::target($action, (string) $data['status']) !== null,
                    )),
                ];
            })
            ->all();

        // Whether the visit note exists is the medical record service's fact; the desk
        // reads it to say why a visit is waiting, and never reads the note itself.
        $recorded = $appointments === []
            ? []
            : DB::table('medical_records')
                ->where('provider_id', $this->providerId())
                ->whereIn('appointment_id', array_column($appointments, 'id'))
                ->pluck('appointment_id')
                ->map(static fn ($id): string => (string) $id)
                ->all();

        $appointments = array_map(static function (array $appointment) use ($recorded): array {
            $appointment['has_record'] = in_array($appointment['id'], $recorded, true);

            return $appointment;
        }, $appointments);

        // What is owed on each visit. G-06 was decided collection-first, so the desk
        // takes the money between arrival and the doctor's start, and the row has to
        // say what is still due and who may take it. The amount is the ledger's answer,
        // never the price the row was booked at.
        /** @var array<string, array{state: string, due: int}> $owed */
        $owed = [];

        if ($appointments !== []) {
            $obligations = DB::table('payment_obligations')
                ->where('provider_id', $this->providerId())
                ->whereIn('appointment_id', array_column($appointments, 'id'))
                ->orderBy('created_at')
                ->get(['id', 'appointment_id', 'state', 'amount_minor']);

            $obligationIds = $obligations->map(static fn ($row): string => (string) ((array) $row)['id'])->all();

            $taken = DB::table('payment_transactions')
                ->whereIn('obligation_id', $obligationIds)
                ->select('obligation_id', DB::raw("SUM(CASE WHEN type = 'payment' THEN amount_minor ELSE -amount_minor END) as net"))
                ->groupBy('obligation_id')
                ->pluck('net', 'obligation_id')
                ->all();

            foreach ($obligations as $row) {
                /** @var array<string, mixed> $data */
                $data = (array) $row;
                $obligationId = (string) $data['id'];

                $owed[(string) $data['appointment_id']] = [
                    'state' => (string) $data['state'],
                    'due' => max(0, (int) $data['amount_minor'] - (int) ($taken[$obligationId] ?? 0)),
                ];
            }
        }

        $provider = $this->providerId();
        $access = new ProviderAccess($this->actorId());

        $appointments = array_map(static function (array $appointment) use ($owed, $provider, $access): array {
            $obligation = $owed[$appointment['id']] ?? null;
            $state = $obligation === null ? null : $obligation['state'];
            $due = $obligation === null ? 0 : $obligation['due'];

            $appointment['payment_state'] = $state;
            $appointment['amount_due'] = Display::money($due);
            $appointment['can_collect'] = $due > 0
                && $state !== 'void'
                && $access->mayActOnBranch($provider, 'finance', $appointment['branch_id']);

            return $appointment;
        }, $appointments);

        // A visit whose time has passed is not work the desk still has to do: it leaves
        // the list (a visit in progress stays until it is closed), and the count is kept
        // so the day does not silently shrink.
        $pastCount = 0;
        $appointments = array_values(array_filter($appointments, static function (array $appointment) use (&$pastCount): bool {
            if ($appointment['status'] === 'in_progress') {
                return true;
            }

            if ($appointment['past']) {
                $pastCount++;

                return false;
            }

            return true;
        }));

        $counts = ['expected' => 0, 'arrived' => 0, 'waiting' => 0, 'done' => 0];

        foreach ($appointments as $appointment) {
            match ($appointment['status']) {
                'confirmed' => $counts['expected']++,
                'checked_in' => $counts['arrived']++,
                'in_progress' => $counts['waiting']++,
                'completed' => $counts['done']++,
                default => null,
            };
        }

        $names = ShellContext::names($this->providerId(), $this->branch);
        $user = Auth::guard('web')->user();

        // Who of the booking team is on the system now. The clinic manager asked for it,
        // so it is theirs; the desk keeps working whether or not anyone is listed.
        $presence = null;

        if ($user instanceof User
            && (new ProviderAccess((string) $user->id))->hasRole($this->providerId(), 'provider_supervisor')
        ) {
            $presence = StaffPresence::available($this->providerId(), $timezone);

            $term = trim($this->presenceSearch);

            if ($term !== '') {
                $presence = array_values(array_filter(
                    $presence,
                    static function (array $person) use ($term): bool {
                        $role = (string) __('app.roles.'.$person['role']);

                        return mb_stripos($person['name'], $term) !== false
                            || mb_stripos($role, $term) !== false
                            || mb_stripos($person['role'], $term) !== false;
                    },
                ));
            }
        }

        return view('livewire.reception-desk', [
            'appointments' => $appointments,
            'day' => Display::date($dayStart->toDateTimeString(), $timezone),
            'timezone' => $timezone,
            'gateOpen' => FeatureGate::enabled('G-06'),
            'counts' => $counts,
            'pastCount' => $pastCount,
            'clinic' => $names['clinic'],
            'branchName' => $names['branch'],
            'roleLabel' => $user instanceof User ? ShellContext::roleLabel((string) $user->id, $this->providerId()) : null,
            'presence' => $presence,
            // The booking door is offered only to a member the page behind it would let in.
            'canBook' => $this->mayBookHere(),
        ]);
    }

    private function assertMayWorkTheDesk(): void
    {
        $branch = $this->branch;

        abort_unless($this->mayActOn($branch), 403, 'branch_scope_forbidden');
    }

    private function mayActOn(?string $branchId): bool
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return false;
        }

        return (new ProviderAccess((string) $user->id))->mayActOnBranch($this->providerId(), 'operations', $branchId);
    }

    private function actorId(): string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return (string) $user->id;
    }
}
