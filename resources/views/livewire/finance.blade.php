<div>
    <div class="card">
        <h1>{{ __('app.finance.title') }}</h1>
        <p class="muted"><span dir="ltr">{{ $range['from'] ?? '' }} – {{ $range['to'] ?? '' }}</span></p>

        <form wire:submit="refresh" novalidate>
            <div class="row">
                <div>
                    <label for="from">{{ __('app.finance.from') }}</label>
                    <input id="from" type="text" dir="ltr" maxlength="10" placeholder="YYYY-MM-DD" wire:model="from">
                </div>
                <div>
                    <label for="to">{{ __('app.finance.to') }}</label>
                    <input id="to" type="text" dir="ltr" maxlength="10" placeholder="YYYY-MM-DD" wire:model="to">
                </div>
            </div>
            <button type="submit" wire:loading.attr="disabled">{{ __('app.finance.show') }}</button>
        </form>
    </div>

    <div class="card">
        <h2>{{ __('app.finance.totals') }}</h2>

        @if ($totals === [])
            <p class="empty">{{ __('app.finance.empty') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.finance.currency') }}</th>
                        <th>{{ __('app.finance.collected') }}</th>
                        <th>{{ __('app.finance.refunded') }}</th>
                        <th>{{ __('app.finance.net') }}</th>
                        <th>{{ __('app.finance.entries') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($totals as $total)
                        <tr wire:key="total-{{ $total['currency'] }}">
                            <td>{{ $total['currency'] }}</td>
                            <td>{{ number_format($total['collected_minor'] / 100, 2) }}</td>
                            <td>{{ number_format($total['refunded_minor'] / 100, 2) }}</td>
                            <td>{{ number_format($total['net_minor'] / 100, 2) }}</td>
                            <td>{{ $total['entries'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($rows !== [])
        <div class="card">
            <h2>{{ __('app.finance.by_day') }}</h2>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.finance.day') }}</th>
                        <th>{{ __('app.desk.branch') }}</th>
                        <th>{{ __('app.finance.currency') }}</th>
                        <th>{{ __('app.finance.collected') }}</th>
                        <th>{{ __('app.finance.refunded') }}</th>
                        <th>{{ __('app.finance.net') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr wire:key="row-{{ $row['day'] }}-{{ $row['branch_id'] }}-{{ $row['currency'] }}">
                            <td dir="ltr">{{ $row['day'] }}</td>
                            <td>{{ $branchNames[$row['branch_id']] ?? $row['branch_id'] }}</td>
                            <td>{{ $row['currency'] }}</td>
                            <td>{{ number_format($row['collected_minor'] / 100, 2) }}</td>
                            <td>{{ number_format($row['refunded_minor'] / 100, 2) }}</td>
                            <td>{{ number_format($row['net_minor'] / 100, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
