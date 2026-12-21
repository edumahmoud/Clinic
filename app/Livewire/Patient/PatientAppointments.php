<?php

declare(strict_types=1);

namespace App\Livewire\Patient;

use App\Booking\PatientCancellation;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The patient's own appointments: the coming ones, the past ones, one visit's details,
 * and the cancellation the portal promises up to six hours before the visit.
 *
 * Ownership is `patients.user_id`, the same rule the API's patient routes use.
 */
#[Layout('components.layouts.app')]
final class PatientAppointments extends Component
{
    use GuardsRepeatedSubmission;

    public ?string $selectedId = null;

    public ?string $notice = null;

    public ?string $refusal = null;

    public function select(string $appointmentId): void
    {
        $this->selectedId = $appointmentId;
        $this->notice = null;
        $this->refusal = null;
    }

    public function cancel(string $appointmentId, PatientCancellation $cancellation): void
    {
        if (! $this->claimOnce('patient-cancel')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $result = $cancellation->cancel($user, $appointmentId);

        if ($result->isSuccess()) {
            $this->notice = __('app.patient.cancelled');
            $this->selectedId = null;

            return;
        }

        $this->refusal = __('app.patient.refusals.'.($result->reason ?? 'appointment_not_found'));
    }

    public function render(): mixed
    {
        $user = Auth::guard('web')->user();
        $rows = $user instanceof User ? $this->rows((string) $user->id) : ['upcoming' => [], 'past' => []];

        $selected = null;

        foreach ([...$rows['upcoming'], ...$rows['past']] as $row) {
            if ($row['id'] === $this->selectedId) {
                $selected = $row;
            }
        }

        return view('livewire.patient.appointments', [
            'cancelledCount' => count(array_filter(
                [...$rows['upcoming'], ...$rows['past']],
                static fn (array $row): bool => in_array((string) $row['status'], ['cancelled', 'no_show'], true),
            )),
            'upcoming' => $rows['upcoming'],
            'past' => $rows['past'],
            'selected' => $selected,
            'patientName' => $user instanceof User ? (string) $user->name : '',
            'patientPhone' => $user instanceof User ? (string) $user->phone : '',
        ]);
    }

    /**
     * @return array{upcoming: array<int, array<string, mixed>>, past: array<int, array<string, mixed>>}
     */
    private function rows(string $userId): array
    {
        $patientIds = DB::table('patients')->where('user_id', $userId)->pluck('id')->all();

        if ($patientIds === []) {
            return ['upcoming' => [], 'past' => []];
        }

        $records = DB::table('appointments as a')
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->whereIn('a.patient_id', $patientIds)
            ->orderBy('a.starts_at')
            ->get([
                'a.id',
                'a.status',
                'a.starts_at',
                'a.ends_at',
                'a.booking_reference',
                'a.price_minor',
                'a.currency',
                'b.name as branch_name',
                'b.timezone as branch_timezone',
                'u.name as doctor_name',
                's.name_ar as service_name',
            ])
            ->map(static function (object $row): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;
                $timezone = $data['branch_timezone'] === null ? 'Africa/Cairo' : (string) $data['branch_timezone'];
                $starts = CarbonImmutable::parse((string) $data['starts_at'], 'UTC')->setTimezone($timezone);
                $ends = CarbonImmutable::parse((string) $data['ends_at'], 'UTC')->setTimezone($timezone);

                return [
                    'id' => (string) $data['id'],
                    'status' => (string) $data['status'],
                    'reference' => (string) $data['booking_reference'],
                    'service' => $data['service_name'] === null ? '—' : (string) $data['service_name'],
                    'doctor' => $data['doctor_name'] === null ? '—' : (string) $data['doctor_name'],
                    'branch' => $data['branch_name'] === null ? '—' : (string) $data['branch_name'],
                    'timezone' => $timezone,
                    'date' => $starts->format('Y-m-d'),
                    'time' => $starts->format('H:i').' – '.$ends->format('H:i'),
                    'price' => number_format(((int) $data['price_minor']) / 100, 2).' '.((string) $data['currency']),
                    'starts_at' => $starts,
                    'cancellable' => in_array((string) $data['status'], ['pending_approval', 'awaiting_payment', 'confirmed'], true)
                        && $starts->subHours(PatientCancellation::windowHours())->isFuture(),
                ];
            })
            ->all();

        $now = CarbonImmutable::now();

        return [
            'upcoming' => array_values(array_filter($records, static fn (array $row): bool => $row['starts_at']->greaterThanOrEqualTo($now))),
            'past' => array_values(array_reverse(array_filter($records, static fn (array $row): bool => $row['starts_at']->lessThan($now)))),
        ];
    }
}
