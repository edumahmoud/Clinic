<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Reports\ProviderReports;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * What the clinic collected, from the ledger.
 *
 * The numbers come from ProviderReports::revenue, the same query the API's report route
 * serves, so the screen and the export cannot disagree. The screen adds nothing to the
 * money: it asks for a range and prints what the ledger says. Opening it is the
 * `provider_reports` gate's decision.
 */
#[Layout('components.layouts.app')]
final class FinanceScreen extends Component
{
    public string $provider = '';

    public ?string $branch = null;

    #[Validate('required|date')]
    public string $from = '';

    #[Validate('required|date|after_or_equal:from')]
    public string $to = '';

    public function mount(string $provider, ?string $branch = null): void
    {
        $this->provider = $provider;
        $this->branch = $branch === '' ? null : $branch;
        $this->from = CarbonImmutable::now('Africa/Cairo')->startOfMonth()->toDateString();
        $this->to = CarbonImmutable::now('Africa/Cairo')->toDateString();

        Gate::authorize('provider_reports', [$provider]);
    }

    /**
     * The range is bound to the inputs; the button only checks it before the re-render.
     */
    public function refresh(): void
    {
        $this->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);
    }

    public function render(): mixed
    {
        /** @var array<string, mixed> $report */
        $report = (new ProviderReports)->revenue($this->provider, array_filter([
            'from' => $this->from,
            'to' => $this->to,
            'branch_id' => $this->branch,
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        $branchNames = $report['rows'] === []
            ? []
            : DB::table('branches')
                ->where('provider_id', $this->provider)
                ->pluck('name', 'id')
                ->all();

        return view('livewire.finance', [
            'totals' => $report['totals'],
            'rows' => $report['rows'],
            'range' => $report['range'],
            'branchNames' => $branchNames,
        ]);
    }
}
