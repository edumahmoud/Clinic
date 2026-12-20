<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Booking\BranchTime;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Scheduling\DoctorApology;
use App\Scheduling\ScheduleLeaves;
use App\Scheduling\ScheduleRefused;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * A doctor's own diary: the services they work, the week each one runs, and the days
 * they cannot work them.
 *
 * The screen is the doctor's, not the clinic's. Every offering it lists is filtered by
 * the doctor profile that belongs to the signed-in account, and every action re-reads
 * that profile before it writes, so a tampered request names an offering the person does
 * not hold and is refused. The hours are edited on the same schedule screen the manager
 * uses, and the apology is DoctorApology - the one path that answers for the patients
 * already inside the window before it closes the window.
 *
 * What the doctor does not decide here: which branch the offering sells at, and how many
 * visits a day it may hold. Those stay the clinic's.
 */
#[Layout('components.layouts.app')]
final class DoctorAvailability extends Component
{
    use GuardsRepeatedSubmission;

    public string $provider = '';

    public string $timezone = 'Africa/Cairo';

    /** The offering the apology is being typed for. Empty until the doctor starts one. */
    public string $apologyOffering = '';

    public string $apologyFrom = '';

    public string $apologyTo = '';

    public string $apologyReason = '';

    public bool $confirmingApology = false;

    public ?string $notice = null;

    public ?string $refusal = null;

    public function mount(string $provider): void
    {
        $this->provider = $provider;

        if ($this->doctorProfileId() === null) {
            abort(403, 'doctor_profile_required');
        }

        $this->timezone = $this->branchTimezone();

        $today = CarbonImmutable::now($this->timezone)->toDateString();
        $this->apologyFrom = $today;
        $this->apologyTo = $today;
    }

    /** Open the window, and say what closing it will do before it is done. */
    public function askApology(string $offering): void
    {
        $this->notice = null;
        $this->refusal = null;
        $this->confirmingApology = false;

        if (! $this->ownsOffering($offering)) {
            $this->refusal = __('app.availability.not_yours');

            return;
        }

        $this->validate([
            'apologyFrom' => ['required', 'date'],
            'apologyTo' => ['required', 'date'],
            'apologyReason' => ['nullable', 'string', 'max:255'],
        ]);

        $from = CarbonImmutable::parse($this->apologyFrom, $this->timezone)->startOfDay();
        $to = CarbonImmutable::parse($this->apologyTo, $this->timezone)->endOfDay();

        if ($to <= $from) {
            $this->refusal = __('app.availability.apology_window_invalid');

            return;
        }

        $this->apologyOffering = $offering;
        $this->confirmingApology = true;
    }

    public function cancelApology(): void
    {
        $this->confirmingApology = false;
        $this->apologyOffering = '';
    }

    /**
     * Close the window and answer for the people inside it.
     *
     * The count that comes back is what the screen says: how many visits were cancelled
     * on the clinic's account, and how many of them were already paid and so wait for the
     * desk to give the money back.
     */
    public function confirmApology(DoctorApology $apology): void
    {
        if (! $this->claimOnce('doctor-apology')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        if (! $this->ownsOffering($this->apologyOffering)) {
            $this->refusal = __('app.availability.not_yours');

            return;
        }

        $this->validate([
            'apologyFrom' => ['required', 'date'],
            'apologyTo' => ['required', 'date'],
            'apologyReason' => ['nullable', 'string', 'max:255'],
        ]);

        $from = CarbonImmutable::parse($this->apologyFrom, $this->timezone)->startOfDay();
        $to = CarbonImmutable::parse($this->apologyTo, $this->timezone)->endOfDay();

        try {
            // The window is typed on the clock of the branch the offering is worked at,
            // not of whichever branch the centre lists first.
            $offeringBranch = DB::table('doctor_service_branches')
                ->where('provider_id', $this->provider)
                ->where('id', $this->apologyOffering)
                ->value('branch_id');

            $clock = is_string($offeringBranch) ? BranchTime::timezone($this->provider, $offeringBranch) : $this->timezone;

            $from = CarbonImmutable::parse($this->apologyFrom, $clock)->startOfDay();
            $to = CarbonImmutable::parse($this->apologyTo, $clock)->endOfDay();

            $result = $apology->record(
                $this->provider,
                $this->apologyOffering,
                $this->actorId(),
                'doctor',
                $from,
                $to,
                $this->apologyReason === '' ? null : $this->apologyReason,
            );
        } catch (ScheduleRefused $refused) {
            $this->refusal = __('app.schedule.refusals.'.$refused->reason);

            return;
        }

        $this->confirmingApology = false;
        $this->apologyOffering = '';
        $this->apologyReason = '';

        $this->notice = __('app.availability.apology_recorded', [
            'cancelled' => Display::number(count($result['cancelled'])),
            'refunds' => Display::number(count($result['needs_refund'])),
        ]);
    }

    public function render(): mixed
    {
        $offerings = [];

        foreach ($this->offerings() as $row) {
            $offerings[] = [
                'id' => $row['id'],
                'service' => $row['service'],
                'branch' => $row['branch'],
                'limit' => $row['limit'],
                'week' => $this->week($row['id']),
                'leaves' => (new ScheduleLeaves)->list($this->provider, $row['id']),
            ];
        }

        return view('livewire.doctor-availability', [
            'offerings' => $offerings,
            'weekdays' => __('app.schedule.weekdays'),
        ]);
    }

    /**
     * The services this doctor sells at this clinic, with the branch each one sells at.
     *
     * @return array<int, array{id: string, service: string, branch: string, limit: int|null}>
     */
    private function offerings(): array
    {
        $doctorId = $this->doctorProfileId();

        if ($doctorId === null) {
            return [];
        }

        $rows = DB::table('doctor_service_branches as o')
            ->join('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->where('o.provider_id', $this->provider)
            ->where('o.doctor_profile_id', $doctorId)
            ->where('o.status', 'active')
            ->orderBy('s.name_ar')
            ->get(['o.id', 's.name_ar', 'b.name as branch_name']);

        $limit = DB::table('doctor_profiles')->where('id', $doctorId)->value('daily_appointment_limit');

        $offerings = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;

            $offerings[] = [
                'id' => (string) $data['id'],
                'service' => (string) ($data['name_ar'] ?? '—'),
                'branch' => (string) ($data['branch_name'] ?? '—'),
                'limit' => $limit === null ? null : (int) $limit,
            ];
        }

        return $offerings;
    }

    /**
     * The week an offering currently sells, by weekday, or nothing when it never ran.
     *
     * @return array<int, array{start: string, end: string, break_start: string|null, break_end: string|null}>
     */
    private function week(string $offeringId): array
    {
        $scheduleId = DB::table('doctor_schedules')
            ->where('provider_id', $this->provider)
            ->where('offering_id', $offeringId)
            ->where('status', 'published')
            ->orderByDesc('schedule_version')
            ->value('id');

        if (! is_string($scheduleId)) {
            return [];
        }

        $week = [];

        $rules = DB::table('doctor_schedule_rules')
            ->where('provider_id', $this->provider)
            ->where('schedule_id', $scheduleId)
            ->orderBy('weekday')
            ->get(['weekday', 'local_start', 'local_end', 'break_start', 'break_end']);

        foreach ($rules as $rule) {
            /** @var array<string, mixed> $data */
            $data = (array) $rule;

            $week[(int) $data['weekday']] = [
                'start' => substr((string) $data['local_start'], 0, 5),
                'end' => substr((string) $data['local_end'], 0, 5),
                'break_start' => $data['break_start'] === null ? null : substr((string) $data['break_start'], 0, 5),
                'break_end' => $data['break_end'] === null ? null : substr((string) $data['break_end'], 0, 5),
            ];
        }

        return $week;
    }

    /** Whether this offering is one the signed-in doctor works, read fresh every time. */
    private function ownsOffering(string $offeringId): bool
    {
        $doctorId = $this->doctorProfileId();

        if ($doctorId === null || $offeringId === '') {
            return false;
        }

        return DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $offeringId)
            ->where('doctor_profile_id', $doctorId)
            ->exists();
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

    private function actorId(): string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return (string) $user->id;
    }
}
