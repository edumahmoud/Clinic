<?php

declare(strict_types=1);

namespace App\Livewire\Patient;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Booking\BranchTime;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Patient\PatientContactRefused;
use App\Patient\PatientProfile;
use App\Scheduling\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * A patient books their own visit: a service with a doctor in a branch, then a time.
 *
 * The listing is the marketplace's query and the booking is BookingService::book, the
 * same path the desk and the API take: the same guard rows, daily limit and state
 * machine. The page decides nothing; it asks.
 */
#[Layout('components.layouts.app')]
final class PatientBook extends Component
{
    use GuardsRepeatedSubmission;

    public ?string $offeringId = null;

    public ?string $slotId = null;

    public ?string $dayKey = null;

    #[Validate('required|string|max:255')]
    public string $patientName = '';

    #[Validate('required|string|max:20')]
    public string $patientPhone = '';

    public ?string $notice = null;

    public ?string $refusal = null;

    public ?string $reference = null;

    public string $idempotencyKey = '';

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $patient = DB::table('patients')->where('user_id', (string) $user->id)->first();

        $this->patientName = $patient === null ? (string) $user->name : (string) $patient->display_name;
        $this->patientPhone = $patient === null || $patient->phone === null
            ? (string) $user->phone
            : (string) $patient->phone;
    }

    public function selectOffering(string $offeringId): void
    {
        $this->offeringId = $offeringId;
        $this->slotId = null;
        $this->dayKey = null;
        $this->notice = null;
        $this->refusal = null;
    }

    public function chooseDay(string $day): void
    {
        $this->dayKey = $day;
        $this->slotId = null;
        $this->notice = null;
        $this->refusal = null;
    }

    public function chooseSlot(string $slotId): void
    {
        $this->slotId = $slotId;
        $this->notice = null;
        $this->refusal = null;
    }

    public function book(BookingService $bookings, PatientProfile $profiles): void
    {
        if (! $this->claimOnce('patient-book')) {
            return;
        }

        $this->validate();
        $this->notice = null;
        $this->refusal = null;

        if ($this->offeringId === null || $this->slotId === null) {
            $this->refusal = __('app.booking.refusals.slot_not_found');

            return;
        }

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $patientId = DB::table('patients')->where('user_id', (string) $user->id)->value('id');

        if (! is_string($patientId)) {
            $this->refusal = __('app.booking.no_patient_profile');

            return;
        }

        // The name and phone the patient confirms are the ones the clinic will see, and
        // they are written the same way the profile screen writes them: a trimmed name
        // and a number in one shape that does not belong to another account.
        try {
            $profiles->saveContact((string) $user->id, $this->patientName, $this->patientPhone);
        } catch (PatientContactRefused $refused) {
            $this->refusal = __('app.booking.refusals.'.$refused->reason);

            return;
        }

        $providerId = (string) DB::table('doctor_service_branches')
            ->where('id', $this->offeringId)
            ->value('provider_id');

        $result = $bookings->book(
            $providerId,
            $this->slotId,
            $patientId,
            (string) $user->id,
            $this->idempotencyKey,
            'web',
            AppointmentHistory::PATIENT,
        );

        if ($result->isSuccess()) {
            $this->reference = $result->reference;
            $this->notice = __('app.booking.booked');
            $this->slotId = null;
            $this->offeringId = null;
            $this->dayKey = null;

            return;
        }

        $this->refusal = __('app.booking.refusals.'.($result->reason ?? 'slot_unavailable'));
    }

    public function render(): mixed
    {
        $offerings = DB::table('doctor_service_branches as o')
            ->join('providers as pr', 'pr.id', '=', 'o.provider_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'o.doctor_profile_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->where('o.status', 'active')
            ->where('pr.status', 'active')
            ->orderBy('pr.display_name')
            ->orderBy('s.name_ar')
            ->get([
                'o.id',
                'o.provider_id',
                'o.duration_minutes',
                'o.price_minor',
                'o.currency',
                'pr.display_name as provider_name',
                's.name_ar as service_name',
                'b.name as branch_name',
                'b.timezone as branch_timezone',
                'u.name as doctor_name',
            ])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'provider_id' => (string) $row->provider_id,
                'provider' => (string) $row->provider_name,
                'service' => $row->service_name === null ? '—' : (string) $row->service_name,
                'doctor' => $row->doctor_name === null ? '—' : (string) $row->doctor_name,
                'branch' => $row->branch_name === null ? '—' : (string) $row->branch_name,
                'duration' => (int) $row->duration_minutes,
                'price' => number_format(((int) $row->price_minor) / 100, 2).' '.((string) $row->currency),
                'currency' => (string) $row->currency,
            ])
            ->all();

        $chosen = null;

        foreach ($offerings as $offering) {
            if ($offering['id'] === $this->offeringId) {
                $chosen = $offering;
            }
        }

        $slots = $chosen === null ? [] : $this->slots($chosen);
        $activeDay = null;

        foreach ($slots as $day) {
            if ($activeDay === null || $day['day'] === $this->dayKey) {
                $activeDay = $day;
            }
        }

        $slot = null;

        foreach ($slots as $day) {
            foreach ($day['slots'] as $candidate) {
                if ($candidate['id'] === $this->slotId) {
                    $slot = $candidate;
                }
            }
        }

        $branches = DB::table('branches as b')
            ->join('providers as pr', 'pr.id', '=', 'b.provider_id')
            ->where('b.status', 'active')
            ->where('pr.status', 'active')
            ->orderBy('pr.display_name')
            ->orderBy('b.name')
            ->get(['b.name', 'b.address_line', 'b.city', 'pr.display_name as provider_name'])
            ->map(static fn (object $row): array => [
                'name' => (string) $row->name,
                'address' => trim(((string) $row->address_line).' · '.((string) $row->city), ' ·'),
                'provider' => (string) $row->provider_name,
            ])
            ->all();

        return view('livewire.patient.book', [
            'offerings' => $offerings,
            'branches' => $branches,
            'chosen' => $chosen,
            'slots' => $slots,
            'activeDay' => $activeDay,
            'slot' => $slot,
        ]);
    }

    /**
     * The next seven days of the doctor's times, grouped by day so the page shows a
     * day at a time instead of one long run of timestamps.
     *
     * A taken time stays on the page and is drawn dark: a day that looks empty when it
     * is full sends the patient back to the same time twice.
     *
     * @param  array<string, mixed>  $offering
     * @return array<int, array{day: string, label: string, slots: array<int, array{id: string, time: string, label: string, state: string, reason: string|null}>}>
     */
    private function slots(array $offering): array
    {
        $timezone = BranchTime::timezone($offering['provider_id'], (string) DB::table('doctor_service_branches')
            ->where('id', $offering['id'])
            ->value('branch_id'));

        $from = CarbonImmutable::now($timezone)->startOfDay();

        $grouped = [];

        $candidates = app(Availability::class)
            ->timesFor($offering['provider_id'], $offering['id'], $from->utc(), $from->addDays(7)->endOfDay()->utc())
            // Only what exists and what is taken: a time outside the doctor's week is
            // not a greyed choice, it is not on the page.
            ->reject(static fn (array $slot): bool => $slot['state'] === Availability::STATE_UNAVAILABLE);

        foreach ($candidates as $slot) {
            $start = CarbonImmutable::parse($slot['starts_at'], 'UTC')->setTimezone($timezone);
            $key = $start->format('Y-m-d');
            $label = $this->dayLabel($start);

            $grouped[$key] ??= ['day' => $key, 'label' => $label, 'slots' => []];
            $grouped[$key]['slots'][] = [
                'id' => (string) $slot['id'],
                'time' => $start->format('H:i'),
                'label' => $label,
                'state' => $slot['state'],
                'reason' => $slot['reason'],
            ];
        }

        return array_values($grouped);
    }

    /**
     * A day written the way the rest of the product writes it: weekday, day, month.
     */
    private function dayLabel(CarbonImmutable $day): string
    {
        /** @var array<int, string> $weekdays */
        $weekdays = (array) __('app.schedule.weekdays');
        /** @var array<int, string> $months */
        $months = (array) __('app.patient.months');

        return $weekdays[(int) $day->dayOfWeek].' '.$day->day.' '.$months[(int) $day->month - 1];
    }
}
