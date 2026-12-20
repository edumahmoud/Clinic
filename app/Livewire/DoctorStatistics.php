<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Models\User;
use App\Reports\DoctorStats;
use App\Support\DateField;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * What a doctor did in a period, on the doctor's own screen and the manager's.
 *
 * The numbers are the report's, not the screen's: one query answers both screens, so a
 * doctor and the manager reading the same week read the same figures. The screen adds
 * only the period and the filters.
 */
#[Layout('components.layouts.app')]
final class DoctorStatistics extends Component
{
    use DateField;

    public string $provider = '';

    /** The doctor whose figures are shown; a doctor's own profile is fixed. */
    public string $doctor = '';

    public string $branch = '';

    /** day | week | month | custom */
    public string $period = 'month';

    public string $from = '';

    public string $to = '';

    /** The same two dates as the screen shows them: day/month/year. */
    public string $fromOn = '';

    public string $toOn = '';

    public function mount(string $provider, ?string $doctor = null): void
    {
        $this->provider = $provider;

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $own = DB::table('doctor_profiles')->where('user_id', (string) $user->id)->value('id');
        $access = new ProviderAccess((string) $user->id);

        // A doctor reads their own figures; a supervisor reads anyone's in the centre.
        if (is_string($own)) {
            $this->doctor = (string) $own;
        } elseif ($doctor !== null && $access->hasRole($provider, 'provider_supervisor')) {
            $this->doctor = $doctor;
        } elseif ($access->hasRole($provider, 'provider_supervisor')) {
            // A doctor's centre lives in the affiliation, not on the profile.
            $first = DB::table('doctor_affiliations')
                ->where('provider_id', $provider)
                ->orderBy('created_at')
                ->value('doctor_profile_id');

            $this->doctor = is_string($first) ? $first : '';
        } else {
            abort(403);
        }

        $today = CarbonImmutable::now($this->timezone());
        $this->from = $today->startOfMonth()->toDateString();
        $this->to = $today->toDateString();
        $this->fromOn = self::shownDate($this->from);
        $this->toOn = self::shownDate($this->to);
    }

    public function updatedFromOn(string $value): void
    {
        $this->from = self::readDate($value) ?? '';

        $this->reportDate('fromOn', $value);
    }

    public function updatedToOn(string $value): void
    {
        $this->to = self::readDate($value) ?? '';

        $this->reportDate('toOn', $value);
    }

    public function setPeriod(string $period): void
    {
        $this->period = in_array($period, ['day', 'week', 'month', 'custom'], true) ? $period : 'month';

        $today = CarbonImmutable::now($this->timezone());

        $this->from = match ($this->period) {
            'day' => $today->toDateString(),
            'week' => $today->startOfWeek()->toDateString(),
            'month' => $today->startOfMonth()->toDateString(),
            default => $this->from,
        };

        $this->to = $today->toDateString();

        $this->fromOn = self::shownDate($this->from);
        $this->toOn = self::shownDate($this->to);
    }

    /** Say, on the field itself, that what was typed is not a date. */
    private function reportDate(string $field, string $value): void
    {
        $message = self::dateFieldMessage($value);

        if ($message === null) {
            $this->resetErrorBag($field);

            return;
        }

        $this->addError($field, $message);
    }

    public function render(): mixed
    {
        $timezone = $this->timezone();

        $fromUtc = CarbonImmutable::parse($this->from === '' ? 'today' : $this->from, $timezone)->startOfDay()->utc();
        $toUtc = CarbonImmutable::parse($this->to === '' ? 'today' : $this->to, $timezone)->addDay()->startOfDay()->utc();

        $stats = $this->doctor === ''
            ? ['totals' => ['visits' => 0, 'collected_minor' => 0, 'refunded_minor' => 0, 'net_minor' => 0], 'by_service' => [], 'currency' => 'EGP']
            : app(DoctorStats::class)->forDoctor(
                $this->provider,
                $this->doctor,
                $fromUtc->toDateTimeString(),
                $toUtc->toDateTimeString(),
                $this->branch === '' ? null : $this->branch,
            );

        $user = Auth::guard('web')->user();
        $isSupervisor = $user instanceof User
            && (new ProviderAccess((string) $user->id))->hasRole($this->provider, 'provider_supervisor');

        return view('livewire.doctor-statistics', [
            'stats' => $stats,
            'isSupervisor' => $isSupervisor,
            'doctors' => $isSupervisor
                ? DB::table('doctor_profiles as d')
                    ->join('doctor_affiliations as a', 'a.doctor_profile_id', '=', 'd.id')
                    ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
                    ->where('a.provider_id', $this->provider)
                    ->distinct()
                    ->orderBy('u.name')
                    ->get(['d.id', 'u.name'])
                    ->map(static fn (object $row): array => [
                        'id' => (string) ((array) $row)['id'],
                        'name' => (string) (((array) $row)['name'] ?? '—'),
                    ])
                    ->all()
                : [],
            'branches' => DB::table('branches')
                ->where('provider_id', $this->provider)
                ->orderBy('code')
                ->get(['id', 'name'])
                ->map(static fn (object $row): array => [
                    'id' => (string) ((array) $row)['id'],
                    'name' => (string) ((array) $row)['name'],
                ])
                ->all(),
            'doctorName' => $this->doctorName(),
            'currency' => $stats['currency'],
        ]);
    }

    private function doctorName(): string
    {
        if ($this->doctor === '') {
            return '';
        }

        $name = DB::table('doctor_profiles as d')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.id', $this->doctor)
            ->value('u.name');

        return is_string($name) ? $name : '';
    }

    private function timezone(): string
    {
        $timezone = $this->branch !== ''
            ? DB::table('branches')->where('provider_id', $this->provider)->where('id', $this->branch)->value('timezone')
            : DB::table('branches')->where('provider_id', $this->provider)->orderBy('code')->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Africa/Cairo';
    }
}
