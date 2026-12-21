<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Booking\BranchTime;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Notifications\BookingConfirmation;
use App\Scheduling\Availability;
use App\Support\ProviderSlug;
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

    /** The centre's address, which is what the page and the snapshot carry. */
    public string $provider = '';

    /** The id behind that address, resolved on demand and never serialised. */
    private ?string $providerIdCache = null;

    /** The branch the desk is standing at: the page, the services and the times are its. */
    public string $branch = '';

    /** What the desk typed into the patient search. */
    public string $search = '';

    /** @var array<int, array{id: string, name: string, phone: string|null}> */
    public array $patients = [];

    public ?string $patientId = null;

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

    /** The confirmation written for the booking just made, and the link that sends it. */
    public ?string $whatsapp = null;

    public ?string $confirmationText = null;

    /** The centre the page works in: the id behind the address in the snapshot. */
    public function providerId(): string
    {
        if ($this->providerIdCache !== null) {
            return $this->providerIdCache;
        }

        $resolved = ProviderSlug::resolve($this->provider);

        return $this->providerIdCache = $resolved === null ? '' : (string) $resolved['id'];
    }

    public function mount(string $provider, string $branch): void
    {
        // The page carries the centre's address; the id is resolved from it on
        // every request, so the snapshot never holds an identifier.
        $this->provider = ProviderSlug::of($provider);
        $this->providerIdCache = $provider;
        $this->branch = $branch;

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
            ->where('a.provider_id', $this->providerId())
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
        // The centre's own patient only: the same join the search uses, so an id typed
        // by hand cannot pull a stranger's name and number onto the counter's screen.
        $patient = DB::table('patients as pt')
            ->join('appointments as a', 'a.patient_id', '=', 'pt.id')
            ->where('a.provider_id', $this->providerId())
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
        $this->selectedSlot = null;
        $this->notice = null;
        $this->refusal = null;
    }

    public function chooseOffering(string $offeringId): void
    {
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

        $result = $bookings->book(
            $this->providerId(),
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

        // The desk tells the patient what they booked. No account and no template: the
        // link opens WhatsApp with the words ready, and the staff member sends it.
        $confirmation = $result->appointmentId === null
            ? null
            : BookingConfirmation::for($this->providerId(), $result->appointmentId);

        if ($confirmation !== null) {
            $this->confirmationText = (string) $confirmation['text'];
            $this->whatsapp = BookingConfirmation::waLink($this->patientPhone(), $this->confirmationText);
        }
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

        $times = app(Availability::class)
            ->timesFor($this->providerId(), $offeringId, $from->utc(), $to->utc());

        // The slots of this branch, not of every branch the doctor works: a time the
        // desk cannot put a patient into is not a time it offers.
        $ids = $times->pluck('id')->map(static fn ($id): string => (string) $id)->all();

        $here = DB::table('appointment_slots')
            ->where('provider_id', $this->providerId())
            ->where('branch_id', $this->branch)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->all();

        $here = array_map(static fn ($id): string => (string) $id, $here);

        return $times
            ->filter(static fn (array $slot): bool => in_array((string) $slot['id'], $here, true))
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

    /**
     * The patient's number, from the record or the account behind it.
     */
    private function patientPhone(): ?string
    {
        if ($this->patientId === null) {
            return null;
        }

        $row = DB::table('patients as pt')
            ->leftJoin('users as pu', 'pu.id', '=', 'pt.user_id')
            ->where('pt.id', $this->patientId)
            ->first(['pt.phone as patient_phone', 'pu.phone as user_phone']);

        if ($row === null) {
            return null;
        }

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        foreach ([$data['patient_phone'] ?? null, $data['user_phone'] ?? null] as $phone) {
            if (is_string($phone) && $phone !== '') {
                return $phone;
            }
        }

        return null;
    }

    private function timezoneFor(string $offeringId): string
    {
        $branchId = DB::table('doctor_service_branches')
            ->where('provider_id', $this->providerId())
            ->where('id', $offeringId)
            ->value('branch_id');

        return is_string($branchId) && $branchId !== ''
            ? BranchTime::timezone($this->providerId(), $branchId)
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
            ->where('o.provider_id', $this->providerId())
            ->where('o.branch_id', $this->branch)
            ->where('o.status', 'active')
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

    private function mayBook(): bool
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return false;
        }

        $access = new ProviderAccess((string) $user->id);

        // The grant is the branch's: a manager of one branch books there, not anywhere.
        return $access->hasRole($this->providerId(), 'provider_supervisor', $this->branch)
            || $access->mayActOnBranch($this->providerId(), 'operations', $this->branch);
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
