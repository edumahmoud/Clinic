<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Booking\BranchTime;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Scheduling\Availability;
use App\Support\PatientNoShows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The front desk books a visit for a patient standing at the counter.
 *
 * A patient never opens the web, so this is the only place on the web where a visit is
 * booked: the desk searches its own patients, picks the service, and takes a time from
 * the same answer the app gets - available or booked, nothing else - then books through
 * BookingService, the one path the API uses. The screen decides nothing: the branch
 * grant is ProviderAccess's, the slot's state is Availability's, and the booking is the
 * service's, so a desk booking and an app booking are the same booking.
 */
#[Layout('components.layouts.app')]
final class ReceptionBooking extends Component
{
    use GuardsRepeatedSubmission;

    public string $provider = '';

    /** The branch the desk is booking into, when it is a branch desk. */
    public ?string $branch = null;

    /** What the desk typed into the patient search. */
    public string $search = '';

    /** @var array<int, array{id: string, name: string, phone: string|null}> */
    public array $patients = [];

    public ?string $patientId = null;

    /** How many visits this patient did not turn up for at this centre. */
    public int $patientNoShows = 0;

    public ?string $patientLabel = null;

    /** @var array<int, array{id: string, service: string, doctor: string, branch: string|null, price: string}> */
    public array $offerings = [];

    public ?string $offeringId = null;

    /** @var array<int, array{id: string, label: string, state: string}> */
    public array $slots = [];

    public ?string $selectedSlot = null;

    public ?string $notice = null;

    public ?string $refusal = null;

    public ?string $reference = null;

    public function mount(string $provider, ?string $branch = null): void
    {
        $this->provider = $provider;
        $this->branch = $branch === '' ? null : $branch;

        abort_unless($this->mayBook(), 403, 'branch_scope_forbidden');

        $this->offerings = $this->activeOfferings();
    }

    /**
     * The provider's own patients, by name or phone.
     *
     * A patient belongs to a centre through a visit it already holds there, so the list
     * is the centre's own and never the whole patients table.
     */
    public function searchPatients(): void
    {
        $this->notice = null;
        $this->refusal = null;

        $term = trim($this->search);

        if ($term === '') {
            $this->patients = [];

            return;
        }

        $like = '%'.addcslashes($term, '\\%_').'%';

        $this->patients = DB::table('appointments as a')
            ->join('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->where('a.provider_id', $this->provider)
            ->where(function ($query) use ($like): void {
                $query->where('pt.display_name', 'like', $like)
                    ->orWhere('pt.phone', 'like', $like)
                    ->orWhere('pu.phone', 'like', $like);
            })
            ->groupBy('pt.id', 'pt.display_name', 'pt.phone', 'pu.phone')
            ->orderBy('pt.display_name')
            ->limit(20)
            ->get(['pt.id', 'pt.display_name', 'pt.phone as patient_phone', 'pu.phone as user_phone'])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;
                $phone = $data['patient_phone'] ?? $data['user_phone'] ?? null;

                return [
                    'id' => (string) $data['id'],
                    'name' => (string) $data['display_name'],
                    'phone' => is_string($phone) ? $phone : null,
                ];
            })
            ->all();
    }

    public function choosePatient(string $patientId): void
    {
        // A patient id from the street is not a patient of this centre. The id is read
        // through this provider's own visits, exactly as the search reads it, so the
        // screen cannot name someone another clinic has seen.
        $patient = DB::table('patients as pt')
            ->join('appointments as a', 'a.patient_id', '=', 'pt.id')
            ->where('a.provider_id', $this->provider)
            ->where('pt.id', $patientId)
            ->first(['pt.id', 'pt.display_name', 'pt.phone']);

        if ($patient === null) {
            $this->refusal = __('errors.not_found.patient');

            return;
        }

        /** @var array<string, mixed> $row */
        $row = (array) $patient;

        $this->patientId = (string) $row['id'];
        $this->patientLabel = (string) $row['display_name'];
        // The desk books with the number in front of it, and decides what to do.
        $this->patientNoShows = app(PatientNoShows::class)->count($this->provider, $this->patientId);
        $this->selectedSlot = null;
        $this->notice = null;
        $this->refusal = null;
    }

    public function chooseOffering(string $offeringId): void
    {
        // An offering id is not a permission: the offering carries the branch, and the
        // grant has to cover that branch, not just the one in the URL.
        $this->assertMayActOnOffering($offeringId);

        $this->offeringId = $offeringId;
        $this->selectedSlot = null;
        $this->notice = null;
        $this->refusal = null;

        $this->slots = $this->timesFor($offeringId);
    }

    /**
     * Refresh the times while the desk sits on the screen.
     *
     * A visit booked in the app is the row this screen reads, so a time the app takes
     * must go grey here on its own, without the desk reloading the page. A time the desk
     * had picked but not yet booked is dropped the moment it is gone, so the desk is
     * told rather than booking into a slot someone else now holds.
     */
    public function refreshTimes(): void
    {
        if ($this->offeringId === null) {
            return;
        }

        $this->slots = $this->timesFor((string) $this->offeringId);

        if ($this->selectedSlot === null) {
            return;
        }

        foreach ($this->slots as $slot) {
            if ($slot['id'] !== $this->selectedSlot) {
                continue;
            }

            if ($slot['state'] === Availability::STATE_BOOKED) {
                $this->selectedSlot = null;
                $this->refusal = __('app.desk_booking.taken');
            }

            return;
        }

        // The time left the doctor's week entirely.
        $this->selectedSlot = null;
        $this->refusal = __('app.desk_booking.taken');
    }

    public function selectSlot(string $slotId): void
    {
        $this->selectedSlot = $slotId;
        $this->notice = null;
        $this->refusal = null;
    }

    public function book(BookingService $bookings): void
    {
        $this->notice = null;
        $this->refusal = null;
        $this->reference = null;

        if ($this->patientId === null || $this->selectedSlot === null) {
            $this->refusal = __('app.booking.pick_patient_and_time');

            return;
        }

        if (! $this->claimOnce('desk-booking')) {
            return;
        }

        // Mount checked the branch in the URL; the action checks the branch of the slot
        // that will actually be booked, because a Livewire action can be called on a
        // component that was mounted for someone else.
        $this->assertMayActOnSlot($this->selectedSlot);

        $result = $bookings->book(
            $this->provider,
            $this->selectedSlot,
            $this->patientId,
            $this->actorId(),
            'desk-'.now()->format('YmdHis').'-'.$this->selectedSlot,
            'web',
            AppointmentHistory::PROVIDER,
        );

        if (! $result->isSuccess()) {
            $this->refusal = __('app.booking.refusals.'.($result->reason ?? 'slot_unavailable'));
            $this->slots = $this->timesFor((string) $this->offeringId);

            return;
        }

        $this->notice = __('app.booking.booked');
        $this->reference = $result->reference;
        $this->selectedSlot = null;
        $this->slots = $this->timesFor((string) $this->offeringId);
    }

    /**
     * The offering's next seven days, as the app sees them: available or booked.
     *
     * @return array<int, array{id: string, label: string, state: string}>
     */
    private function timesFor(string $offeringId): array
    {
        $timezone = $this->timezoneFor($offeringId);
        $from = CarbonImmutable::now($timezone)->startOfDay();
        $to = $from->addDays(7)->endOfDay();

        return app(Availability::class)
            ->timesFor($this->provider, $offeringId, $from->utc(), $to->utc())
            // The desk sees what exists and what is taken; a time outside the doctor's
            // week is not a greyed choice, it is not a time.
            ->reject(static fn (array $slot): bool => $slot['state'] === Availability::STATE_UNAVAILABLE)
            ->map(static function (array $slot) use ($timezone): array {
                $start = CarbonImmutable::parse($slot['starts_at'], 'UTC')->setTimezone($timezone);

                return [
                    'id' => $slot['id'],
                    'label' => $start->format('D d/m H:i'),
                    'state' => $slot['state'],
                ];
            })
            ->values()
            ->all();
    }

    private function timezoneFor(string $offeringId): string
    {
        $branchId = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $offeringId)
            ->value('branch_id');

        return is_string($branchId) && $branchId !== ''
            ? BranchTime::timezone($this->provider, $branchId)
            : 'Africa/Cairo';
    }

    /**
     * @return array<int, array{id: string, service: string, doctor: string, branch: string|null, price: string}>
     */
    private function activeOfferings(): array
    {
        return DB::table('doctor_service_branches as o')
            ->join('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'o.doctor_profile_id')
            ->leftJoin('users as du', 'du.id', '=', 'd.user_id')
            ->where('o.provider_id', $this->provider)
            ->where('o.status', 'active')
            // A branch desk is offered its own branch's services, not the centre's.
            ->when($this->branch !== null, fn ($query) => $query->where('o.branch_id', $this->branch))
            ->orderBy('s.name_ar')
            ->get([
                'o.id',
                's.name_ar as service_name',
                'du.name as doctor_name',
                'b.name as branch_name',
                'o.price_minor',
                'o.currency',
            ])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;

                return [
                    'id' => (string) $data['id'],
                    'service' => (string) $data['service_name'],
                    'doctor' => $data['doctor_name'] === null ? '—' : (string) $data['doctor_name'],
                    'branch' => $data['branch_name'] === null ? null : (string) $data['branch_name'],
                    'price' => number_format(((int) $data['price_minor']) / 100, 2).' '.(string) $data['currency'],
                ];
            })
            ->all();
    }

    /**
     * The offering's own branch, against the caller's grant.
     */
    private function assertMayActOnOffering(string $offeringId): void
    {
        $branch = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $offeringId)
            ->value('branch_id');

        abort_unless(
            is_string($branch) && $this->access()->mayActOnBranch($this->provider, 'operations', $branch),
            403,
            'branch_scope_forbidden',
        );
    }

    /**
     * The slot's own branch, against the caller's grant.
     */
    private function assertMayActOnSlot(string $slotId): void
    {
        $branch = DB::table('appointment_slots')
            ->where('provider_id', $this->provider)
            ->where('id', $slotId)
            ->value('branch_id');

        abort_unless(
            is_string($branch) && $this->access()->mayActOnBranch($this->provider, 'operations', $branch),
            403,
            'branch_scope_forbidden',
        );
    }

    private function access(): ProviderAccess
    {
        $user = Auth::guard('web')->user();

        return new ProviderAccess($user instanceof User ? (string) $user->id : '');
    }

    private function mayBook(): bool
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return false;
        }

        $access = new ProviderAccess((string) $user->id);

        // The branch is part of the question: a branch receptionist may book into their
        // own branch and not another, and a provider-wide member is checked the same way
        // rather than skipped.
        return $access->mayActOnBranch($this->provider, 'operations', $this->branch);
    }

    private function actorId(): string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return (string) $user->id;
    }

    public function render(): mixed
    {
        return view('livewire.reception-booking', [
            'offerings' => $this->offerings,
        ]);
    }
}
