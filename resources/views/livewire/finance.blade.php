<div>
    <x-shell
        :provider="$provider"
        :branch="$branch"
        :heading="__('app.finance.title')"
        :sub="$range['from'].' – '.$range['to']"
    >
        <x-slot:actions>
            <form class="inline-form" wire:submit="refresh" novalidate>
                <div class="field @error('from') has-error @enderror">
                    <label for="from">{{ __('app.finance.from') }}</label>
                    <input id="from" type="text" dir="ltr" maxlength="10" placeholder="YYYY-MM-DD" wire:model="from">
                    @error('from') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="field @error('to') has-error @enderror">
                    <label for="to">{{ __('app.finance.to') }}</label>
                    <input id="to" type="text" dir="ltr" maxlength="10" placeholder="YYYY-MM-DD" wire:model="to">
                    @error('to') <span class="error">{{ $message }}</span> @enderror
                </div>
                <button class="btn btn-primary btn-sm" type="submit" wire:loading.attr="disabled">{{ __('app.finance.show') }}</button>
            </form>
        </x-slot:actions>

        @if ($totals === [])
            <div class="card">
                <x-ui.empty
                    icon="○"
                    :title="__('app.finance.empty')"
                    :text="__('app.finance.totals')"
                />
            </div>
        @else
            <div class="stats">
                @foreach ($totals as $total)
                    <x-ui.stat
                        :label="__('app.finance.net').' · '.$total['currency']"
                        :value="number_format($total['net_minor'] / 100, 2)"
                        :foot="__('app.finance.entries').': '.$total['entries']"
                    />
                @endforeach
            </div>

            <div class="card">
                <div class="card-head"><h2>{{ __('app.finance.totals') }}</h2></div>
                <table class="table">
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
                                <td class="money">{{ number_format($total['collected_minor'] / 100, 2) }}</td>
                                <td class="money">{{ number_format($total['refunded_minor'] / 100, 2) }}</td>
                                <td class="money"><strong>{{ number_format($total['net_minor'] / 100, 2) }}</strong></td>
                                <td class="num">{{ $total['entries'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($rows !== [])
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.finance.by_day') }}</h2></div>
                    <table class="table">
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
                                    <td class="num nowrap">{{ $row['day'] }}</td>
                                    <td>{{ $branchNames[$row['branch_id']] ?? $row['branch_id'] }}</td>
                                    <td>{{ $row['currency'] }}</td>
                                    <td class="money">{{ number_format($row['collected_minor'] / 100, 2) }}</td>
                                    <td class="money">{{ number_format($row['refunded_minor'] / 100, 2) }}</td>
                                    <td class="money">{{ number_format($row['net_minor'] / 100, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </x-shell>
</div>
