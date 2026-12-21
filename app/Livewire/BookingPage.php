<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Booking\BranchTime;
use App\Models\User;
use App\Pricing\Offers;
use App\Scheduling\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Booking a visit, as a patient does it: pick a doctor's service, then a time.
 *
 * The listing is the marketplace's own query (active provider, active offerings) and the
 * booking is BookingService::book, the one path a booking takes: the same guard rows, the
 * same daily limit, the same state machine, and the same idempotency key so a second
 * click replays the first answer instead of booking twice. The page decides nothing.
 */
#[Layout('components.layouts.app')]
final class BookingPage extends Component
{
    public string $provider = '';

    public ?string $offeringId = null;

    public ?string $notice = null;

    public ?string $refusal = null;

    public ?string $reference = null;

    /** The hour the patient picked, before they confirm it. */
    public ?string $selectedSlot = null;

    /** One key per page load: a retry of the same click is a replay, not a second booking. */
    public string $idempotencyKey = '';

    public function mount(string $provider): void
    {
        $this->provider = $provider;
        $this->idempotencyKey = (string) Str::uuid();

        $this->assertActiveProvider();
    }

    public function selectOffering(string $offeringId): void
    {
        $this->notice = null;
        $this->refusal = null;
        $this->reference = null;

        // A treatment item is decided by a doctor after an examination, so the public
        // page cannot sell it: an old link to one gets a sentence, not a booking.
        $kind = DB::table('doctor_service_branches as o')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->where('o.provider_id', $this->provider)
            ->where('o.id', $offeringId)
            ->value('s.kind');

        if (! is_string($kind) || $kind !== 'direct') {
            $this->offeringId = null;
            $this->refusal = __('app.booking.treatment_only');

            return;
        }

        $this->offeringId = $offeringId;
    }

    /**
     * Pick an hour. Picking is not booking: the chip turns into the selected state and
     * the confirm button books it, so a tap on the wrong time costs nothing.
     */
    public function selectSlot(string $slotId): void
    {
        $this->selectedSlot = $slotId;
        $this->notice = null;
        $this->refusal = null;
    }

    public function book(?string $slotId = null, ?BookingService $bookings = null): void
    {
        $bookings ??= app(BookingService::class);
        $slotId ??= $this->selectedSlot ?? '';

        if ($slotId === '') {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->reference = null;

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $patientId = DB::table('patients')->where('user_id', (string) $user->id)->value('id');

        if (! is_string($patientId)) {
            $this->refusal = __('app.booking.no_patient_profile');

            return;
        }

        $result = $bookings->book(
            $this->provider,
            $slotId,
            $patientId,
            (string) $user->id,
            $this->idempotencyKey,
            'web',
            AppointmentHistory::PATIENT,
        );

        if ($result->isSuccess()) {
            $this->selectedSlot = null;
            $this->reference = $result->reference;
            $this->notice = __('app.booking.booked');

            return;
        }

        $this->refusal = __('app.booking.refusals.'.($result->reason ?? 'slot_unavailable'));
    }

    public function render(): mixed
    {
        $offerings = DB::table('doctor_service_branches as o')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'o.doctor_profile_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->where('o.provider_id', $this->provider)
            ->where('o.status', 'active')
            // Only what a patient may ask for directly. A treatment item lives on the
            // doctor's plan, so it is not on this page at all.
            ->where('s.kind', 'direct')
            ->orderBy('o.created_at')
            ->get([
                'o.id',
                'o.provider_id',
                'o.duration_minutes',
                'o.price_minor',
                'o.provider_service_id',
                'o.doctor_profile_id',
                'o.branch_id',
                'o.currency',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
                'b.name as branch_name',
                'u.name as doctor_name',
            ])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;

                return [
                    'id' => (string) $data['id'],
                    'service_ar' => (string) ($data['service_name_ar'] ?? ''),
                    'service_en' => (string) ($data['service_name_en'] ?? ''),
                    'doctor' => $data['doctor_name'] === null ? '—' : (string) $data['doctor_name'],
                    'branch' => $data['branch_name'] === null ? '—' : (string) $data['branch_name'],
                    'duration' => (int) $data['duration_minutes'],
                    'price' => number_format(((int) $data['price_minor']) / 100, 2),
                    'currency' => (string) $data['currency'],
                    // What the patient will actually be charged today, and why: the
                    // offer the booking will apply is the one quoted here.
                    'offer' => app(Offers::class)->best(
                        (string) $data['provider_id'],
                        (int) $data['price_minor'],
                        $data['provider_service_id'] === null ? null : (string) $data['provider_service_id'],
                        $data['doctor_profile_id'] === null ? null : (string) $data['doctor_profile_id'],
                        $data['branch_id'] === null ? null : (string) $data['branch_id'],
                    ),
                ];
            })
            ->all();

        $branches = DB::table('branches')
            ->where('provider_id', $this->provider)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['name', 'address_line', 'city'])
            ->map(static fn (object $row): array => [
                'name' => (string) $row->name,
                'address' => trim(((string) $row->address_line).' · '.((string) $row->city), ' ·'),
            ])
            ->all();

        $slots = $this->offeringId === null ? [] : $this->slots();

        return view('livewire.booking-page', [
            'offerings' => $offerings,
            'branches' => $branches,
            'slots' => $slots,
        ]);
    }

    /**
     * The offering's times for the week ahead, each with the state the API gives it:
     * available, booked, or unavailable with a reason. The page draws the three
     * differently instead of pretending a full day is empty.
     *
     * @return array<int, array{id: string, label: string, state: string, reason: string|null}>
     */
    private function slots(): array
    {
        $branchId = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $this->offeringId)
            ->value('branch_id');

        $timezone = is_string($branchId)
            ? BranchTime::timezone($this->provider, $branchId)
            : 'Africa/Cairo';

        $from = CarbonImmutable::now($timezone)->startOfDay();
        $to = $from->addDays(7)->endOfDay();

        return app(Availability::class)
            ->timesFor($this->provider, (string) $this->offeringId, $from->utc(), $to->utc())
            // The API keeps every state; the picker shows two of them. A time the doctor
            // does not work is not a choice to grey out - it is not a time at all.
            ->reject(static fn (array $slot): bool => $slot['state'] === Availability::STATE_UNAVAILABLE)
            ->map(static function (array $slot) use ($timezone): array {
                $start = CarbonImmutable::parse($slot['starts_at'], 'UTC')->setTimezone($timezone);

                return [
                    'id' => $slot['id'],
                    'label' => $start->format('D d/m H:i'),
                    'state' => $slot['state'],
                    'reason' => $slot['reason'],
                ];
            })
            ->values()
            ->all();
    }

    private function assertActiveProvider(): void
    {
        $status = DB::table('providers')->where('id', $this->provider)->value('status');

        if ($status !== 'active') {
            throw new NotFoundHttpException(__('errors.not_found.provider'));
        }
    }
}
