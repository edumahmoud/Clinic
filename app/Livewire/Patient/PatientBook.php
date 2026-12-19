<?php

declare(strict_types=1);

namespace App\Livewire\Patient;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Booking\BranchTime;
use App\Models\User;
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
    public ?string $offeringId = null;

    public ?string $slotId = null;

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
        $this->notice = null;
        $this->refusal = null;
    }

    public function chooseSlot(string $slotId): void
    {
        $this->slotId = $slotId;
        $this->notice = null;
        $this->refusal = null;
    }

    public function book(BookingService $bookings): void
    {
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

        // The name and phone the patient confirms are the ones the clinic will see.
        DB::table('patients')->where('id', $patientId)->update([
            'display_name' => $this->patientName,
            'phone' => $this->patientPhone,
            'updated_at' => now(),
        ]);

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
        $slot = null;

        foreach ($slots as $candidate) {
            if ($candidate['id'] === $this->slotId) {
                $slot = $candidate;
            }
        }

        return view('livewire.patient.book', [
            'offerings' => $offerings,
            'chosen' => $chosen,
            'slots' => $slots,
            'slot' => $slot,
        ]);
    }

    /**
     * @param  array<string, mixed>  $offering
     * @return array<int, array{id: string, day: string, time: string}>
     */
    private function slots(array $offering): array
    {
        $timezone = BranchTime::timezone($offering['provider_id'], (string) DB::table('doctor_service_branches')
            ->where('id', $offering['id'])
            ->value('branch_id'));

        $from = CarbonImmutable::now($timezone)->startOfDay();

        return app(Availability::class)
            ->forOffering($offering['provider_id'], $offering['id'], $from->utc(), $from->addDays(7)->endOfDay()->utc())
            ->map(static function (array $slot) use ($timezone): array {
                $start = CarbonImmutable::parse($slot['starts_at'], 'UTC')->setTimezone($timezone);

                return [
                    'id' => $slot['id'],
                    'day' => $start->format('Y-m-d'),
                    'time' => $start->format('H:i'),
                ];
            })
            ->values()
            ->all();
    }
}
