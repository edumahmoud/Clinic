<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Medical\MedicalRecords;
use App\Medical\MedicalRefused;
use App\Models\User;
use App\Support\Display;
use App\Support\FeatureGate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * One visit's clinical note, as the API serves it.
 *
 * Reading goes through MedicalRecords::forStaff, which records the read and applies the
 * clinical-capability rule; writing goes through MedicalRecords::write, which refuses
 * anyone who is not the appointment's doctor and appends a new row rather than editing
 * the old one. The G-05 gate closes the write exactly as it closes the API route.
 */
#[Layout('components.layouts.app')]
final class MedicalRecordScreen extends Component
{
    use GuardsRepeatedSubmission;

    public string $provider = '';

    public string $appointment = '';

    #[Validate('nullable|string|max:4000')]
    public string $diagnosis = '';

    #[Validate('nullable|string|max:20000')]
    public string $notes = '';

    public ?string $refusal = null;

    public ?string $notice = null;

    public ?string $label = null;

    /** @var array<string, string>|null */
    public ?array $visit = null;

    /** @var array<string, mixed>|null */
    public ?array $record = null;

    /** The newest row of the chain: what a correction has to point at. */
    public ?string $currentId = null;

    public function mount(string $provider, string $appointment): void
    {
        $this->provider = $provider;
        $this->appointment = $appointment;

        $row = DB::table('appointments as a')
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->where('a.provider_id', $provider)
            ->where('a.id', $appointment)
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'a.doctor_profile_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->first([
                'a.booking_reference',
                'a.status',
                'a.starts_at',
                'a.ends_at',
                'p.display_name',
                'p.user_id as patient_user_id',
                'd.user_id as doctor_user_id',
                'u.name as doctor_name',
                'b.name as branch_name',
            ]);

        // The visit itself is only shown to the two people it belongs to: the patient on
        // it, and the clinic - its doctor, or a member holding the clinical capability.
        // Anyone else gets the same answer as a visit that does not exist.
        abort_unless($row !== null && $this->mayReadVisit($provider, (array) $row), 404);

        /** @var array<string, mixed> $data */
        $data = (array) $row;
        $this->label = (string) $data['booking_reference']
            .($data['display_name'] === null ? '' : ' · '.(string) $data['display_name']);

        $starts = CarbonImmutable::parse((string) $data['starts_at'], 'UTC')->setTimezone('Africa/Cairo');
        $ends = CarbonImmutable::parse((string) $data['ends_at'], 'UTC')->setTimezone('Africa/Cairo');

        $this->visit = [
            'patient' => $data['display_name'] === null ? '—' : (string) $data['display_name'],
            'doctor' => $data['doctor_name'] === null ? '—' : (string) $data['doctor_name'],
            'branch' => $data['branch_name'] === null ? '—' : (string) $data['branch_name'],
            'time' => Display::date((string) $data['starts_at'])
                .' · '.Display::timeRange($starts->format('H:i'), $ends->format('H:i')),
            'status' => (string) $data['status'],
        ];

        $this->load();
    }

    /**
     * Who may see this visit at all: the patient it belongs to, or the clinic that owns
     * it - the appointment's own doctor, or a member with the clinical capability.
     *
     * @param  array<string, mixed>  $row
     */
    private function mayReadVisit(string $provider, array $row): bool
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return false;
        }

        $userId = (string) $user->id;
        $patientUserId = $row['patient_user_id'] ?? null;
        $doctorUserId = $row['doctor_user_id'] ?? null;

        if (is_string($patientUserId) && $patientUserId === $userId) {
            return true;
        }

        $access = new ProviderAccess($userId);

        if (! $access->isMember($provider)) {
            return false;
        }

        if (is_string($doctorUserId) && $doctorUserId === $userId) {
            return true;
        }

        return $access->hasCapability($provider, 'clinical');
    }

    public function save(MedicalRecords $records): void
    {
        if (! $this->claimOnce('save-record')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        if (! FeatureGate::enabled('G-05')) {
            $this->refusal = FeatureGate::message('G-05');

            return;
        }

        $this->validate();

        $attributes = [
            'diagnosis' => $this->diagnosis === '' ? null : $this->diagnosis,
            'notes' => $this->notes === '' ? null : $this->notes,
        ];

        try {
            // The note is append-only: the first save writes it, every later one is a
            // correction that points at the newest row.
            if ($this->currentId === null) {
                $records->write($this->provider, $this->appointment, $this->actorId(), $attributes);
                $this->notice = __('app.record.saved');
            } else {
                $records->correct($this->provider, $this->currentId, $this->actorId(), $attributes);
                $this->notice = __('app.record.corrected');
            }

            $this->diagnosis = '';
            $this->notes = '';
            $this->load();
        } catch (MedicalRefused $refused) {
            $this->refusal = __('app.record.refusals.'.$refused->reason);
        }
    }

    public function render(): mixed
    {
        return view('livewire.medical-record', [
            'gateOpen' => FeatureGate::enabled('G-05'),
        ]);
    }

    private function load(): void
    {
        try {
            $this->record = app(MedicalRecords::class)->forStaff($this->provider, $this->appointment, $this->actorId());
            $this->currentId = is_array($this->record['current'] ?? null) ? (string) $this->record['current']['id'] : null;
            $this->refusal = null;
        } catch (MedicalRefused $refused) {
            $this->record = null;
            $this->currentId = null;

            // No note yet is the normal state before a doctor writes one, not a refusal.
            $this->refusal = $refused->reason === 'medical_record_not_found'
                ? null
                : __('app.record.refusals.'.$refused->reason);
        }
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
