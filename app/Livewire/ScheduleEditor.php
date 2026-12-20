<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Booking\BranchTime;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Scheduling\ScheduleLeaves;
use App\Scheduling\ScheduleRefused;
use App\Scheduling\SlotGenerator;
use App\Scheduling\VisitDuration;
use App\Services\ProviderCatalogue;
use App\Support\Display;
use App\Support\OfferingAddress;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * One offering's working week, and the days off inside it.
 *
 * Publishing is ProviderCatalogue::publishSchedule, which retires the previous version
 * and closes its future slots; opening the slots is the same generator the API calls; a
 * leave is ScheduleLeaves, which refuses to strand a patient and blocks the slots it
 * covers. The screen owns no rule of its own.
 *
 * A doctor who works several services at one branch keeps one week, not several: the
 * whole-doctor press writes the same rules to every other offering at that branch, and
 * leaves a week somebody already published exactly as it was.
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
     * @var array<int, array{open: bool, start: string, end: string, break_start: string, break_end: string, duration: string}>
     */
    public array $rules = [];

    public string $leaveDate = '';

    public string $leaveReason = '';

    /**
     * What each open day of the week would hold, shown before the week is saved.
     *
     * @var array<int, array{day: string, count: int, over_limit: bool}>
     */
    public array $preview = [];

    public bool $confirmingPublish = false;

    /** Publish this same week to every other offering the same doctor works here. */
    public bool $applyToAll = false;

    public ?string $notice = null;

    public ?string $refusal = null;

    public function mount(
        string $provider,
        ?string $offering = null,
        ?string $doctor = null,
        ?string $service = null,
        ?string $branch = null,
    ): void {
        $this->provider = $provider;

        // The address names the place: the doctor, the service, the branch. The offering
        // is what those three point at, and the screen keeps working on that one id.
        if ($offering === null && $doctor !== null && $service !== null && $branch !== null) {
            $offering = OfferingAddress::resolve($provider, $doctor, $service, $branch);
        }

        abort_if($offering === null, 404);

        $this->offering = $offering;

        abort_unless($this->canView(), 403, 'schedule_not_yours');

        $branchId = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('id', $offering)
            ->value('branch_id');

        $this->timezone = is_string($branchId)
            ? BranchTime::timezone($provider, $branchId)
            : 'Africa/Cairo';

        // The form opens on the week that is selling now, so an edit is an edit: a week
        // somebody published is not thrown away by a screen that starts blank.
        $this->rules = $this->publishedWeek() ?? $this->blankWeek();
        $this->leaveDate = CarbonImmutable::now($this->timezone)->addDay()->toDateString();
    }

    /**
     * The count a manager sees before saving: how many visits the hours they typed hold.
     *
     * The arithmetic is the generator's, so the promise and the week cannot disagree. A
     * day whose end is not after its start, or a closed day, is said plainly instead of
     * being counted as zero.
     */
    public function askPublish(ProviderCatalogue $catalogue): void
    {
        if (! $this->mayEdit()) {
            $this->refusal = $this->writeRefusal();

            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->preview = [];
        $this->confirmingPublish = false;

        $this->validate([
            'rules.*.start' => ['required', 'date_format:H:i'],
            'rules.*.end' => ['required', 'date_format:H:i'],
            'rules.*.duration' => ['nullable', 'integer', 'min:5', 'max:240'],
        ]);

        $duration = $this->visitMinutes();
        $limit = $this->dailyLimit();
        $rows = [];
        $open = 0;

        foreach ($this->rules as $weekday => $rule) {
            if ($rule['open'] !== true) {
                continue;
            }

            $open++;

            if (strtotime((string) $rule['end']) <= strtotime((string) $rule['start'])) {
                $this->refusal = __('app.schedule.preview.bad_hours', ['day' => __('app.schedule.weekdays.'.$weekday)]);

                return;
            }

            $count = SlotGenerator::countForDay(
                (string) $rule['start'],
                (string) $rule['end'],
                $rule['break_start'] === '' ? null : (string) $rule['break_start'],
                $rule['break_end'] === '' ? null : (string) $rule['break_end'],
                $duration,
            );

            $rows[] = [
                'day' => __('app.schedule.weekdays.'.$weekday),
                'count' => $count,
                'over_limit' => $limit !== null && $count > $limit,
            ];
        }

        if ($open === 0) {
            $this->refusal = __('app.schedule.no_days');

            return;
        }

        $this->preview = $rows;
        $this->confirmingPublish = true;
    }

    public function cancelPublish(): void
    {
        $this->preview = [];
        $this->confirmingPublish = false;
    }

    /**
     * The visit length the week will be generated at: the doctor's own length, and the
     * service's only when the doctor has none — exactly what the generator reads.
     */
    private function visitMinutes(): int
    {
        return app(VisitDuration::class)->forOffering($this->doctorId(), $this->offeringDuration());
    }

    /**
     * Where the length came from, so the manager knows what to change to change it.
     *
     * The doctor's own consultation time is the source; the service's is what a doctor
     * who never set one falls back to, and the deployment's default is the last resort.
     */
    private function visitMinutesSource(): string
    {
        if ($this->doctorId() !== '') {
            $doctorDuration = DB::table('doctor_profiles')
                ->where('id', $this->doctorId())
                ->value('consultation_duration_minutes');

            if ($doctorDuration !== null) {
                return 'doctor';
            }
        }

        return $this->offeringDuration() === null ? 'default' : 'service';
    }

    private function doctorId(): string
    {
        $doctorId = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $this->offering)
            ->value('doctor_profile_id');

        return $doctorId === null ? '' : (string) $doctorId;
    }

    private function offeringDuration(): ?int
    {
        $minutes = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $this->offering)
            ->value('duration_minutes');

        return $minutes === null ? null : (int) $minutes;
    }

    private function dailyLimit(): ?int
    {
        $doctorId = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $this->offering)
            ->value('doctor_profile_id');

        if ($doctorId === null) {
            return null;
        }

        $limit = DB::table('doctor_profiles')->where('id', (string) $doctorId)->value('daily_appointment_limit');

        return $limit === null ? null : (int) $limit;
    }

    public function publish(ProviderCatalogue $catalogue): void
    {
        if (! $this->mayEdit()) {
            $this->refusal = $this->writeRefusal();

            return;
        }

        if (! $this->claimOnce('publish-schedule')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->preview = [];
        $this->confirmingPublish = false;

        $rules = [];

        foreach ($this->rules as $weekday => $rule) {
            if ($rule['open'] !== true) {
                continue;
            }

            $rules[] = [
                'weekday' => $weekday,
                'local_start' => $rule['start'],
                'local_end' => $rule['end'],
                'duration_minutes' => $this->typedDuration($rule),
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

        // The branch's clock belongs to the clinic: a doctor publishing their own week
        // writes it in the zone the branch already runs on.
        if (! $this->isClinicStaff()) {
            $this->timezone = $this->branchTimezone();
        }

        // A published week with no slots is not bookable, so the slots the week describes
        // are opened in the same action, through the same generator the API uses.
        $from = CarbonImmutable::now($this->timezone)->toDateString();
        $to = CarbonImmutable::now($this->timezone)->addDays(28)->toDateString();

        try {
            $catalogue->publishSchedule($this->provider, $this->offering, $this->actorId(), $this->timezone, $rules);
        } catch (\InvalidArgumentException $refused) {
            $this->refusal = __('app.schedule.refusals.'.$refused->getMessage());

            return;
        }

        $catalogue->generateSlots($this->provider, $this->offering, $from, $to);

        if (! $this->applyToAll) {
            $this->notice = __('app.schedule.published');

            return;
        }

        // The same week, for the same doctor, at the same branch: one press instead of
        // one screen per service. A week that is already published is left alone - it was
        // a decision somebody made, and overwriting it without a word is not this press.
        $applied = 0;
        $skipped = 0;
        $refusedCount = 0;

        foreach ($this->siblingOfferings() as $sibling) {
            if ($sibling['published']) {
                $skipped++;

                continue;
            }

            try {
                $catalogue->publishSchedule($this->provider, $sibling['id'], $this->actorId(), $this->timezone, $rules);
                $catalogue->generateSlots($this->provider, $sibling['id'], $from, $to);
                $applied++;
            } catch (\InvalidArgumentException $refused) {
                $refusedCount++;
                $this->refusal = __('app.schedule.refusals.'.$refused->getMessage());
            }
        }

        if ($applied === 0 && $skipped === 0 && $refusedCount === 0) {
            $this->notice = __('app.schedule.apply_none');

            return;
        }

        $this->notice = __('app.schedule.applied_to_others', [
            'count' => Display::number($applied),
            'skipped' => Display::number($skipped),
            'refused' => Display::number($refusedCount),
        ]);
    }

    /**
     * The doctor's other offerings at this branch: what the whole-doctor press reaches.
     *
     * Read fresh on every render, so the list the manager confirms is the list the press
     * writes, and each row says whether it already carries a published week.
     *
     * @return array<int, array{id: string, service: string, price: string, published: bool}>
     */
    private function siblingOfferings(): array
    {
        $doctorId = $this->doctorId();

        if ($doctorId === '') {
            return [];
        }

        $branchId = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $this->offering)
            ->value('branch_id');

        if (! is_string($branchId)) {
            return [];
        }

        $rows = DB::table('doctor_service_branches as o')
            ->join('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->where('o.provider_id', $this->provider)
            ->where('o.doctor_profile_id', $doctorId)
            ->where('o.branch_id', $branchId)
            ->where('o.id', '!=', $this->offering)
            ->where('o.status', 'active')
            ->orderBy('s.name_ar')
            ->get(['o.id', 's.name_ar', 'o.price_minor', 'o.currency']);

        $siblings = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $id = (string) $data['id'];

            $siblings[] = [
                'id' => $id,
                'service' => (string) $data['name_ar'],
                'price' => number_format(((int) $data['price_minor']) / 100, 2).' '.((string) $data['currency']),
                'published' => DB::table('doctor_schedules')
                    ->where('provider_id', $this->provider)
                    ->where('offering_id', $id)
                    ->where('status', 'published')
                    ->exists(),
            ];
        }

        return $siblings;
    }

    public function addLeave(ScheduleLeaves $leaves): void
    {
        if (! $this->mayEdit()) {
            $this->refusal = $this->writeRefusal();

            return;
        }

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
        if (! $this->mayEdit()) {
            $this->refusal = $this->writeRefusal();

            return;
        }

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
            // The length the week is generated at, said on the screen: a manager who
            // wants 20-minute visits needs to know which setting decides it.
            'visitMinutes' => $this->visitMinutes(),
            'visitSource' => $this->visitMinutesSource(),
            'current' => $current,
            'version' => $schedule === null ? null : (int) ((array) $schedule)['schedule_version'],
            'leaves' => (new ScheduleLeaves)->list($this->provider, $this->offering),
            'weekdays' => __('app.schedule.weekdays'),
            'siblings' => $this->siblingOfferings(),
            'hasPublished' => $schedule !== null,
            'changedDays' => $this->changedDays(),
            'canEdit' => $this->mayEdit(),
            // What each open day will be cut at, and which number decided it.
            'lengths' => $this->dayLengths(),
        ]);
    }

    /**
     * The week that is published now, held the way the form holds a week.
     *
     * Null when this offering has never been published: the form then starts blank, which
     * is the truth for an offering nobody has given hours to yet.
     *
     * @return array<int, array{open: bool, start: string, end: string, break_start: string, break_end: string, duration: string}>|null
     */
    private function publishedWeek(): ?array
    {
        $scheduleId = DB::table('doctor_schedules')
            ->where('provider_id', $this->provider)
            ->where('offering_id', $this->offering)
            ->where('status', 'published')
            ->orderByDesc('schedule_version')
            ->value('id');

        if (! is_string($scheduleId)) {
            return null;
        }

        $week = $this->blankWeek();

        $rules = DB::table('doctor_schedule_rules')
            ->where('provider_id', $this->provider)
            ->where('schedule_id', $scheduleId)
            ->get(['weekday', 'local_start', 'local_end', 'break_start', 'break_end', 'duration_minutes']);

        foreach ($rules as $rule) {
            /** @var array<string, mixed> $data */
            $data = (array) $rule;
            $day = (int) $data['weekday'];

            $week[$day] = [
                'open' => true,
                'start' => substr((string) $data['local_start'], 0, 5),
                'end' => substr((string) $data['local_end'], 0, 5),
                'break_start' => $data['break_start'] === null ? '' : substr((string) $data['break_start'], 0, 5),
                'break_end' => $data['break_end'] === null ? '' : substr((string) $data['break_end'], 0, 5),
                'duration' => $data['duration_minutes'] === null ? '' : (string) $data['duration_minutes'],
            ];
        }

        return $week;
    }

    /**
     * The days the form disagrees with the published week on.
     *
     * Publishing is a replacement, not a patch, so the screen says which days the person
     * has actually touched before they replace a week the clinic is selling.
     *
     * @return array<int, string>
     */
    /**
     * What each open day will be cut at, and which number decided it.
     *
     * The screen says the answer out loud before anything is saved: the length the day
     * names, or the inherited one with the source beside it, so nobody has to guess what
     * an empty field will do.
     *
     * @return array<int, array{minutes: int, source: string, inherited: bool}>
     */
    public function dayLengths(): array
    {
        $durations = app(VisitDuration::class);
        $offeringDuration = $this->offeringDuration();
        $doctorId = $this->doctorId();

        $lengths = [];

        for ($day = 0; $day <= 6; $day++) {
            $rule = $this->rules[$day] ?? null;

            if ($rule === null || $rule['open'] !== true) {
                continue;
            }

            $typed = $this->typedDuration($rule);
            $resolved = $durations->resolve($doctorId, $offeringDuration, $typed);

            $lengths[$day] = [
                'minutes' => $resolved['minutes'],
                'source' => $resolved['source'],
                'inherited' => $typed === null,
            ];
        }

        return $lengths;
    }

    /**
     * The length the person typed on a day, when they typed one.
     *
     * @param  array<string, mixed>  $rule
     */
    private function typedDuration(array $rule): ?int
    {
        $typed = array_key_exists('duration', $rule) ? (string) $rule['duration'] : '';

        return $typed === '' ? null : (int) $typed;
    }

    /**
     * @return array<int, string>
     */
    private function changedDays(): array
    {
        $published = $this->publishedWeek();
        $changed = [];

        for ($day = 0; $day <= 6; $day++) {
            $now = $this->rules[$day] ?? null;

            if ($now === null) {
                continue;
            }

            $then = $published[$day] ?? null;

            $same = $then !== null
                && $now['open'] === $then['open']
                && ($now['open'] === false || (
                    $now['start'] === $then['start']
                    && $now['end'] === $then['end']
                    && $now['break_start'] === $then['break_start']
                    && $now['break_end'] === $then['break_end']
                ));

            if (! $same) {
                $changed[] = __('app.schedule.weekdays.'.$day);
            }
        }

        return $changed;
    }

    /**
     * @return array<int, array{open: bool, start: string, end: string, break_start: string, break_end: string, duration: string}>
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
                'duration' => '',
            ];
        }

        return $week;
    }

    /**
     * Whether this person may write this offering's week.
     *
     * The clinic decides when a doctor works: a supervisor, or a member holding the
     * `staff` grant - the same door the API's publish route keeps with `provider.staff`.
     * A doctor reads their week; the pen is the clinic's.
     */
    private function mayEdit(): bool
    {
        return $this->isClinicStaff();
    }

    /**
     * What a write that got past the mount is told: a doctor who may read this week is
     * told the clinic sets it, and anyone else is told the week is not theirs.
     */
    private function writeRefusal(): string
    {
        return $this->canView()
            ? __('app.schedule.refusals.managed_by_admin')
            : __('app.schedule.refusals.not_yours');
    }

    /**
     * Whether this person may open the screen at all: the clinic's staff, or the doctor
     * whose week it is. The doctor's door is a window, not a pen.
     */
    private function canView(): bool
    {
        if ($this->isClinicStaff()) {
            return true;
        }

        $doctorId = $this->doctorId();

        return $doctorId !== '' && $doctorId === $this->ownDoctorProfileId();
    }

    private function isClinicStaff(): bool
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return false;
        }

        $access = new ProviderAccess((string) $user->id);

        // The hours are one branch's, so the grant that publishes them is that branch's:
        // a manager of one branch sets that branch, and nobody sets another's.
        $branch = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $this->offering)
            ->value('branch_id');

        if (is_string($branch) && $branch !== '') {
            return $access->hasRole($this->provider, 'provider_supervisor', $branch)
                || $access->mayActOnBranch($this->provider, 'staff', $branch);
        }

        return $access->hasRole($this->provider, 'provider_supervisor')
            || $access->hasCapability($this->provider, 'staff');
    }

    private function ownDoctorProfileId(): ?string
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
        $branchId = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->where('id', $this->offering)
            ->value('branch_id');

        return is_string($branchId) ? BranchTime::timezone($this->provider, $branchId) : 'Africa/Cairo';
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
