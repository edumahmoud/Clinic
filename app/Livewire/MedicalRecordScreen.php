<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Medical\MedicalRecords;
use App\Medical\MedicalRefused;
use App\Models\User;
use App\Support\FeatureGate;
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
    public string $provider = '';

    public string $appointment = '';

    #[Validate('nullable|string|max:4000')]
    public string $diagnosis = '';

    #[Validate('nullable|string|max:20000')]
    public string $notes = '';

    public ?string $refusal = null;

    public ?string $notice = null;

    public ?string $label = null;

    /** @var array<string, mixed>|null */
    public ?array $record = null;

    public function mount(string $provider, string $appointment): void
    {
        $this->provider = $provider;
        $this->appointment = $appointment;

        $row = DB::table('appointments as a')
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->where('a.provider_id', $provider)
            ->where('a.id', $appointment)
            ->first(['a.booking_reference', 'p.display_name']);

        if ($row !== null) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $this->label = (string) $data['booking_reference']
                .($data['display_name'] === null ? '' : ' · '.(string) $data['display_name']);
        }

        $this->load();
    }

    public function save(MedicalRecords $records): void
    {
        $this->notice = null;
        $this->refusal = null;

        if (! FeatureGate::enabled('G-05')) {
            $this->refusal = FeatureGate::message('G-05');

            return;
        }

        $this->validate();

        try {
            $records->write($this->provider, $this->appointment, $this->actorId(), [
                'diagnosis' => $this->diagnosis === '' ? null : $this->diagnosis,
                'notes' => $this->notes === '' ? null : $this->notes,
            ]);

            $this->notice = __('app.record.saved');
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
            $this->refusal = null;
        } catch (MedicalRefused $refused) {
            $this->record = null;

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
