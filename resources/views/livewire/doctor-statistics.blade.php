<div>
    <x-shell :provider="$provider" :heading="__('app.stats.title')" :sub="$doctorName">
        <style>
            .stats-filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; margin-bottom: 16px; }
            .stats-filters .field { margin: 0; }
            .stats-filters input, .stats-filters select { height: 40px; border: 1px solid #e3e0dd; border-radius: 10px; padding: 0 12px; font: inherit; font-size: 14px; background: #fff; }
            .stats-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 16px; }
            .stats-card { background: #fff; border-radius: 14px; padding: 16px 18px; box-shadow: 0 1px 3px rgba(20,16,14,.06); }
            .stats-card .label { font-size: 13px; color: #6c6a70; }
            .stats-card .value { font-size: 24px; font-weight: 800; margin-top: 6px; font-variant-numeric: tabular-nums; }
            .stats-table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 14px; overflow: hidden; }
            .stats-table thead th { position: sticky; top: 0; background: #fbf9f7; z-index: 1; text-align: right; font-size: 13px; color: #6c6a70; padding: 12px 14px; }
            .stats-table td { padding: 12px 14px; border-top: 1px solid #f0edeb; font-size: 14px; }
            .stats-table td.num { font-variant-numeric: tabular-nums; }
            .stats-empty { background: #fff; border-radius: 14px; padding: 40px 20px; text-align: center; color: #6c6a70; }
            @media (max-width: 700px) {
                .stats-table thead th, .stats-table td { padding: 10px 8px; font-size: 13px; }
                .stats-table th:first-child, .stats-table td:first-child { max-width: 46vw; }
            }
        </style>

        <div class="stats-filters">
            <div class="field">
                <label for="period">{{ __('app.stats.period') }}</label>
                <select id="period" wire:model="period" wire:change="setPeriod($event.target.value)">
                    <option value="day">{{ __('app.stats.periods.day') }}</option>
                    <option value="week">{{ __('app.stats.periods.week') }}</option>
                    <option value="month">{{ __('app.stats.periods.month') }}</option>
                    <option value="custom">{{ __('app.stats.periods.custom') }}</option>
                </select>
            </div>
            <div class="field @if ($errors->has('fromOn') || $errors->has('from')) has-error @endif">
                <label for="from">{{ __('app.stats.from') }} <span class="hint">{{ __('app.dates.hint') }}</span></label>
                <input id="from" type="text" dir="ltr" inputmode="numeric" autocomplete="off" placeholder="31/12/2026" wire:model="fromOn">
                @error('fromOn') <span class="error">{{ $message }}</span> @enderror
                @error('from') <span class="error">{{ $message }}</span> @enderror
            </div>
            <div class="field @if ($errors->has('toOn') || $errors->has('to')) has-error @endif">
                <label for="to">{{ __('app.stats.to') }} <span class="hint">{{ __('app.dates.hint') }}</span></label>
                <input id="to" type="text" dir="ltr" inputmode="numeric" autocomplete="off" placeholder="31/12/2026" wire:model="toOn">
                @error('toOn') <span class="error">{{ $message }}</span> @enderror
                @error('to') <span class="error">{{ $message }}</span> @enderror
            </div>

            @if ($isSupervisor)
                <div class="field">
                    <label for="doctor">{{ __('app.stats.doctor') }}</label>
                    <select id="doctor" wire:model="doctor">
                        @foreach ($doctors as $option)
                            <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="field">
                <label for="branch">{{ __('app.stats.branch') }}</label>
                <select id="branch" wire:model="branch">
                    <option value="">{{ __('app.stats.all_branches') }}</option>
                    @foreach ($branches as $option)
                        <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="stats-summary">
            <div class="stats-card">
                <div class="label">{{ __('app.stats.total_visits') }}</div>
                <div class="value" data-visits>{{ number_format($stats['totals']['visits']) }}</div>
            </div>
            <div class="stats-card">
                <div class="label">{{ __('app.stats.total_collected') }}</div>
                <div class="value" data-collected>{{ \App\Support\Display::money($stats['totals']['net_minor']) }} {{ $currency }}</div>
            </div>
        </div>

        @if ($stats['by_service'] === [])
            <div class="stats-empty">
                <strong>{{ __('app.stats.empty_title') }}</strong>
                <p>{{ __('app.stats.empty_hint') }}</p>
            </div>
        @else
            <div class="table-wrap">
                <table class="stats-table">
                    <thead>
                        <tr>
                            <th>{{ __('app.stats.service') }}</th>
                            <th>{{ __('app.stats.visits') }}</th>
                            <th>{{ __('app.stats.collected') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($stats['by_service'] as $row)
                            <tr wire:key="service-{{ md5($row['service']) }}">
                                <td>{{ $row['service'] }}</td>
                                <td class="num">{{ number_format($row['visits']) }}</td>
                                <td class="num">{{ \App\Support\Display::money($row['net_minor']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-shell>
</div>
