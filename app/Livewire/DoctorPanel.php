<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use App\Support\Display;
use App\Support\FeatureGate;
use App\Support\PatientNoShows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * A doctor's own list: their appointments at one clinic, from today onwards.
 *
 * The list is filtered by the doctor profile that belongs to the signed-in account, so
 * it cannot show another doctor's patients; opening a record goes through the medical
 * record service, which applies its own read and write rules.
 */
#[Layout('components.layouts.app')]
final class DoctorPanel extends Component
{
    public string $provider = '';

    public function mount(string $provider): void
    {
        $this->provider = $provider;

        if ($this->doctorProfileId() === null) {
            abort(403, 'doctor_profile_required');
        }
    }

    public function render(): mixed
    {
        $doctorId = $this->doctorProfileId();
        $timezone = $this->branchTimezone();
        $from = CarbonImmutable::now($timezone)->startOfDay()->utc();

        // The count the doctor decides on, read once for the whole list.
        $doctorPatients = DB::table('appointments')
            ->where('provider_id', $this->provider)
            ->where('doctor_profile_id', $doctorId)
            ->where('starts_at', '>=', $from->toDateTimeString())
            ->pluck('patient_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        $noShows = app(PatientNoShows::class)->counts($this->provider, $doctorPatients);

        $appointments = DB::table('appointments as a')
            ->leftJoin('patients as pt', 'pt.id', '=', 'a.patient_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('doctor_service_branches as o', 'o.id', '=', 'a.offering_id')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', 'c.id', '=', 's.category_id')
            ->where('a.provider_id', $this->provider)
            ->where('a.doctor_profile_id', $doctorId)
            ->where('a.starts_at', '>=', $from->toDateTimeString())
            // The doctor's list is a work list: a cancelled or no-show visit is not work.
            ->whereIn('a.status', ['confirmed', 'checked_in', 'in_progress', 'completed'])
            ->orderBy('a.starts_at')
            ->limit(100)
            ->get([
                'a.id',
                'a.patient_id',
                'a.booking_reference',
                'a.status',
                'a.starts_at',
                'a.ends_at',
                'pt.display_name as patient_name',
                'b.name as branch_name',
                's.name_ar as service_name',
                'c.name as category_name',
            ])
            ->map(static function (object $row) use ($timezone, $noShows): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;
                $startsAt = CarbonImmutable::parse((string) $data['starts_at'], 'UTC')->setTimezone($timezone);
                $endsAt = CarbonImmutable::parse((string) $data['ends_at'], 'UTC')->setTimezone($timezone);

                return [
                    'id' => (string) $data['id'],
                    'patient_id' => (string) $data['patient_id'],
                    'reference' => (string) $data['booking_reference'],
                    'status' => (string) $data['status'],
                    'patient_name' => $data['patient_name'] === null ? '—' : (string) $data['patient_name'],
                    // What the doctor decides on when the visit is booked or moved.
                    'no_shows' => $noShows[(string) ($data['patient_id'] ?? '')] ?? 0,
                    'branch_name' => $data['branch_name'] === null ? '—' : (string) $data['branch_name'],
                    'service_name' => $data['service_name'] === null ? null : (string) $data['service_name'],
                    'category_name' => $data['category_name'] === null ? null : (string) $data['category_name'],
                    'date' => Display::date((string) $data['starts_at'], $timezone),
                    'time' => Display::timeRange($startsAt->format('H:i'), $endsAt->format('H:i')),
                ];
            })
            ->all();

        return view('livewire.doctor-panel', [
            'appointments' => $appointments,
            'gateOpen' => FeatureGate::enabled('G-05'),
        ]);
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

    private function branchTimezone(): string
    {
        $timezone = DB::table('branches')
            ->where('provider_id', $this->provider)
            ->orderBy('code')
            ->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Africa/Cairo';
    }
}
