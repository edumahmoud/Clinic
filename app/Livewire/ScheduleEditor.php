<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Booking\BranchTime;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Scheduling\ScheduleLeaves;
use App\Scheduling\ScheduleRefused;
use App\Services\ProviderCatalogue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One offering's working week, and the days off inside it.
 *
 * Publishing is ProviderCatalogue::publishSchedule, which retires the previous version
 * and closes its future slots; opening the slots is the same generator the API calls; a
 * leave is ScheduleLeaves, which refuses to strand a patient and blocks the slots it
 * covers. The screen owns no rule of its own.
 */
#[Layout('components.layouts.app')]
final class ScheduleEditor extends Component
{
    use GuardsRepeatedSubmission;

    public string $provider = '';

    public string $offering = '';

    public string $timezone = 'Africa/Cairo';

    /**
     * Seven rows, one per weekday, in the order the state machine counts them.
     *
     * @var array<int, array{open: bool, start: string, end: string, break_start: string, break_end: string}>
     */
    public array $rules = [];

    public string $leaveDate = '';

    public string $leaveReason = '';

    public ?string $notice = null;

    public ?string $refusal = null;

    public function mount(string $provider, string $offering): void
    {
        $this->provider = $provider;
        $this->offering = $offering;

        Gate::authorize('provider_staff', [$provider]);

        $branchId = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('id', $offering)
            ->value('branch_id');

        $this->timezone = is_string($branchId)
            ? BranchTime::timezone($provider, $branchId)
            : 'Africa/Cairo';

        $this->rules = $this->blankWeek();
        $this->leaveDate = CarbonImmutable::now($this->timezone)->addDay()->toDateString();
    }

    public function publish(ProviderCatalogue $catalogue): void
    {
        if (! $this->claimOnce('publish-schedule')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $rules = [];

        foreach ($this->rules as $weekday => $rule) {
            if ($rule['open'] !== true) {
                continue;
            }

            $rules[] = [
                'weekday' => $weekday,
                'local_start' => $rule['start'],
                'local_end' => $rule['end'],
                'break_start' => $rule['break_start'] === '' ? null : $rule['break_start'],
                'break_end' => $rule['break_end'] === '' ? null : $rule['break_end'],
            ];
        }

        if ($rules === []) {
            $this->refusal = __('app.schedule.no_days');

            return;
        }

        $this->validate([
            'timezone' => ['required', 'string', 'max:64'],
            'rules.*.start' => ['required', 'date_format:H:i'],
            'rules.*.end' => ['required', 'date_format:H:i'],
        ]);

        try {
            $catalogue->publishSchedule($this->provider, $this->offering, $this->actorId(), $this->timezone, $rules);
        } catch (\InvalidArgumentException $refused) {
            $this->refusal = __('app.schedule.refusals.'.$refused->getMessage());

            return;
        }

        // A published week with no slots is not bookable, so the slots the week describes
        // are opened in the same action, through the same generator the API uses.
        $from = CarbonImmutable::now($this->timezone)->toDateString();
        $to = CarbonImmutable::now($this->timezone)->addDays(28)->toDateString();

        $catalogue->generateSlots($this->provider, $this->offering, $from, $to);

        $this->notice = __('app.schedule.published');
    }

    public function addLeave(ScheduleLeaves $leaves): void
    {
        if (! $this->claimOnce('add-leave')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validate([
            'leaveDate' => ['required', 'date'],
            'leaveReason' => ['nullable', 'string', 'max:255'],
        ]);

        $start = CarbonImmutable::parse($this->leaveDate, $this->timezone)->startOfDay();

        try {
            $leaves->create(
                $this->provider,
                $this->offering,
                $this->actorId(),
                $start->utc(),
                $start->endOfDay()->utc(),
                $this->leaveReason === '' ? null : $this->leaveReason,
            );
        } catch (ScheduleRefused $refused) {
            $this->refusal = __('app.schedule.refusals.'.$refused->reason);

            return;
        }

        $this->notice = __('app.schedule.leave_added');
        $this->leaveReason = '';
    }

    public function deleteLeave(ScheduleLeaves $leaves, string $leaveId): void
    {
        if (! $this->claimOnce('delete-leave')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        try {
            $leaves->delete($this->provider, $leaveId);
        } catch (ScheduleRefused $refused) {
            $this->refusal = __('app.schedule.refusals.'.$refused->reason);

            return;
        }

        $this->notice = __('app.schedule.leave_deleted');
    }

    public function render(): mixed
    {
        $schedule = DB::table('doctor_schedules')
            ->where('provider_id', $this->provider)
            ->where('offering_id', $this->offering)
            ->where('status', 'published')
            ->orderByDesc('schedule_version')
            ->first();

        $current = [];

        if ($schedule !== null) {
            /** @var array<string, mixed> $row */
            $row = (array) $schedule;

            $current = DB::table('doctor_schedule_rules')
                ->where('provider_id', $this->provider)
                ->where('schedule_id', (string) $row['id'])
                ->orderBy('weekday')
                ->get()
                ->map(static fn (object $rule): array => [
                    'weekday' => (int) ((array) $rule)['weekday'],
                    'start' => substr((string) ((array) $rule)['local_start'], 0, 5),
                    'end' => substr((string) ((array) $rule)['local_end'], 0, 5),
                    'break_start' => ((array) $rule)['break_start'] === null ? null : substr((string) ((array) $rule)['break_start'], 0, 5),
                    'break_end' => ((array) $rule)['break_end'] === null ? null : substr((string) ((array) $rule)['break_end'], 0, 5),
                ])
                ->all();
        }

        return view('livewire.schedule-editor', [
            'current' => $current,
            'version' => $schedule === null ? null : (int) ((array) $schedule)['schedule_version'],
            'leaves' => (new ScheduleLeaves)->list($this->provider, $this->offering),
            'weekdays' => __('app.schedule.weekdays'),
        ]);
    }

    /**
     * @return array<int, array{open: bool, start: string, end: string, break_start: string, break_end: string}>
     */
    private function blankWeek(): array
    {
        $week = [];

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $week[$weekday] = [
                'open' => false,
                'start' => '09:00',
                'end' => '17:00',
                'break_start' => '',
                'break_end' => '',
            ];
        }

        return $week;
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
