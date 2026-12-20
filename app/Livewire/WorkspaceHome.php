<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Membership\Workspace;
use App\Models\User;
use App\Support\CurrentClinic;
use App\Support\Display;
use App\Support\ProviderSlug;
use App\Support\ShellContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The first screen after signing in: where this person works, and how today is going.
 *
 * Every number here is read from the same rows the screens behind it read, and every link
 * is authorised again by the route it points at. Nothing on this screen decides a rule.
 */
#[Layout('components.layouts.app')]
final class WorkspaceHome extends Component
{
    /**
     * The dashboard opens on the one centre this deployment serves.
     *
     * There is no clinic list and no platform screen: the centre comes from
     * configuration, and the person lands on the screen their own grants open. A
     * deployment that names no centre keeps the workspace list it always had.
     */
    public function mount(): void
    {
        $providerId = CurrentClinic::providerId();

        if ($providerId === null) {
            return;
        }

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return;
        }

        // A member of staff lands here: this is their dashboard. A patient has no
        // workspace, and their own visits are where they belong.
        if (! (new ProviderAccess((string) $user->id))->isMember($providerId)) {
            $this->redirect(route('patient.app'));
        }
    }

    public function render(): mixed
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return view('livewire.workspace-home', [
                'cards' => [],
                'stats' => ['today' => 0, 'waiting' => 0, 'notes' => 0, 'done' => 0],
                'latest' => [],
                'nextSteps' => [],
                'deskRoute' => null,
            ]);
        }

        $userId = (string) $user->id;
        $entries = app(Workspace::class)->forUser($userId);
        $cards = $this->cards($entries);
        $providerIds = array_values(array_unique(array_map(static fn (array $card): string => $card['provider_id'], $cards)));

        $day = CarbonImmutable::now('Africa/Cairo')->startOfDay();
        $dayEnd = $day->endOfDay();

        $today = $providerIds === [] ? collect() : DB::table('appointments')
            ->whereIn('provider_id', $providerIds)
            ->where('starts_at', '>=', $day->utc()->toDateTimeString())
            ->where('starts_at', '<=', $dayEnd->utc()->toDateTimeString())
            ->get(['id', 'status']);

        $recorded = $today->isEmpty() ? [] : DB::table('medical_records')
            ->whereIn('provider_id', $providerIds)
            ->whereIn('appointment_id', $today->pluck('id')->all())
            ->pluck('appointment_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();

        $stats = ['today' => $today->count(), 'waiting' => 0, 'notes' => 0, 'done' => 0];

        foreach ($today as $row) {
            match ($row->status) {
                'confirmed', 'checked_in' => $stats['waiting']++,
                'in_progress' => $stats['notes']++,
                'completed' => $stats['done']++,
                default => null,
            };
        }

        $latest = $providerIds === [] ? [] : DB::table('appointment_status_history as h')
            ->leftJoin('appointments as a', function ($join): void {
                $join->on('a.id', '=', 'h.appointment_id')->on('a.provider_id', '=', 'h.provider_id');
            })
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->leftJoin('users as u', 'u.id', '=', 'h.actor_user_id')
            ->whereIn('h.provider_id', $providerIds)
            ->where('h.occurred_at', '>=', $day->utc()->toDateTimeString())
            ->where('h.occurred_at', '<=', $dayEnd->utc()->toDateTimeString())
            ->orderByDesc('h.occurred_at')
            ->limit(6)
            ->get(['h.occurred_at', 'h.to_status', 'p.display_name as patient_name', 'b.name as branch_name', 'u.name as actor_name'])
            ->map(static fn (object $row): array => [
                'time' => Display::time((string) $row->occurred_at),
                'status' => (string) $row->to_status,
                'patient' => $row->patient_name === null ? null : (string) $row->patient_name,
                'branch' => $row->branch_name === null ? null : (string) $row->branch_name,
                'actor' => $row->actor_name === null ? null : (string) $row->actor_name,
            ])
            ->all();

        // Who works here, and how much of the team is actually on: the same rows the
        // people screen reads, counted once for the dashboard.
        $team = ['doctors' => ['total' => 0, 'active' => 0], 'staff' => ['total' => 0, 'active' => 0]];

        if ($providerIds !== []) {
            $rows = DB::table('provider_memberships as m')
                ->join('provider_role_assignments as r', function ($join): void {
                    $join->on('r.membership_id', '=', 'm.id')->on('r.provider_id', '=', 'm.provider_id');
                })
                ->whereIn('m.provider_id', $providerIds)
                ->whereIn('r.role', ['doctor', 'booking_employee'])
                ->where('r.status', 'active')
                ->whereNull('r.revoked_at')
                ->selectRaw('r.role as role, m.status as membership_status, count(distinct m.id) as people')
                ->groupBy('r.role', 'm.status')
                ->get();

            foreach ($rows as $row) {
                /** @var array<string, mixed> $data */
                $data = (array) $row;
                $key = (string) $data['role'] === 'doctor' ? 'doctors' : 'staff';
                $count = (int) $data['people'];

                $team[$key]['total'] += $count;

                if ((string) $data['membership_status'] === 'active') {
                    $team[$key]['active'] += $count;
                }
            }
        }

        return view('livewire.workspace-home', [
            'team' => $team,
            'cards' => $cards,
            'stats' => $stats,
            'latest' => $latest,
            'nextSteps' => $this->nextSteps($providerIds),
            'deskRoute' => $cards === [] ? null : $cards[0]['desk_route'],
        ]);
    }

    /**
     * One card per branch of every clinic the person belongs to.
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @return array<int, array<string, mixed>>
     */
    private function cards(array $entries): array
    {
        $cards = [];

        foreach ($entries as $entry) {
            $providerId = (string) $entry['provider_id'];

            $branches = DB::table('branches')
                ->where('provider_id', $providerId)
                ->when($entry['branch_id'] !== null, fn ($query) => $query->where('id', $entry['branch_id']))
                ->orderBy('name')
                ->get(['id', 'name', 'city', 'timezone']);

            if ($branches->isEmpty()) {
                $cards[] = [
                    'key' => $entry['membership_id'].'-none',
                    'provider_id' => $providerId,
                    'provider_name' => (string) $entry['provider_name'],
                    'branch_name' => null,
                    'place' => null,
                    'timezone' => 'Africa/Cairo',
                    'roles' => $entry['roles'],
                    'capabilities' => $entry['capabilities'],
                    'status' => (string) $entry['membership_status'],
                    'desk_route' => route('desk', ['provider' => $providerId]),
                    'admin_route' => route('team'),
                    'finance_route' => route('finance', ['provider' => $providerId]),
                    'doctor_route' => route('doctor.panel', ['provider' => $providerId]),
                ];

                continue;
            }

            foreach ($branches as $branch) {
                $cards[] = [
                    'key' => $entry['membership_id'].'-'.$branch->id,
                    'provider_id' => $providerId,
                    'provider_name' => (string) $entry['provider_name'],
                    'branch_name' => (string) $branch->name,
                    'place' => trim(implode(' · ', array_unique(array_filter([
                        trim((string) $branch->city),
                        ShellContext::timezoneLabel((string) $branch->timezone),
                    ])))),
                    'timezone' => (string) $branch->timezone,
                    'roles' => $entry['roles'],
                    'capabilities' => $entry['capabilities'],
                    'status' => (string) $entry['membership_status'],
                    'desk_route' => route('desk', ['provider' => ProviderSlug::of($providerId), 'branch' => $branch->id]),
                    'admin_route' => route('team'),
                    'finance_route' => route('finance', ['provider' => ProviderSlug::of($providerId), 'branch' => $branch->id]),
                    'doctor_route' => route('doctor.panel', ['provider' => $providerId]),
                ];
            }
        }

        return $cards;
    }

    /**
     * What stands between this clinic and a working day, read from the setup rows.
     *
     * @param  array<int, string>  $providerIds
     * @return array<int, array{title: string, note: string}>
     */
    private function nextSteps(array $providerIds): array
    {
        if ($providerIds === []) {
            return [];
        }

        $steps = [];

        $offerings = DB::table('provider_services')->whereIn('provider_id', $providerIds)->count();
        if ($offerings === 0) {
            $steps[] = ['title' => __('app.next_steps.offerings'), 'note' => __('app.next_steps.offerings_note')];
        }

        $schedules = DB::table('doctor_schedules')->whereIn('provider_id', $providerIds)->count();
        if ($schedules === 0) {
            $steps[] = ['title' => __('app.next_steps.schedule'), 'note' => __('app.next_steps.schedule_note')];
        }

        $members = DB::table('provider_memberships')->whereIn('provider_id', $providerIds)->count();
        if ($members <= 1) {
            $steps[] = ['title' => __('app.next_steps.team'), 'note' => __('app.next_steps.team_note')];
        }

        return $steps;
    }
}
