<div>
    <x-shell
        :provider="$provider"
        :branch="$branch"
        :heading="__('app.finance.title')"
        :sub="$rangeLabel"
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
                <button data-guard wire:target="refresh" class="btn btn-primary btn-sm" type="submit" wire:loading.attr="disabled">{{ __('app.finance.show') }}</button>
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
                    <x-ui.stat :label="__('app.finance.collected').' · '.$total['currency']" :value="\App\Support\Display::money($total['collected_minor'])" :foot="__('app.finance.entries').': '.\App\Support\Display::number($total['entries'])" />
                    <x-ui.stat :label="__('app.finance.refunded').' · '.$total['currency']" :value="\App\Support\Display::money($total['refunded_minor'])" :foot="$total['currency']" />
                    <x-ui.stat :label="__('app.finance.net').' · '.$total['currency']" :value="\App\Support\Display::money($total['net_minor'])" :foot="$rangeLabel" />
                @endforeach
            </div>

            <div class="card">
                <div class="card-head"><h2>{{ __('app.finance.totals') }}</h2></div>
                <div class="table-wrap"><table class="table">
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
                                <td data-label="{{ __('app.finance.currency') }}">{{ $total['currency'] }}</td>
                                <td class="money" data-label="{{ __('app.finance.collected') }}">{{ \App\Support\Display::money($total['collected_minor']) }}</td>
                                <td class="money" data-label="{{ __('app.finance.refunded') }}">{{ \App\Support\Display::money($total['refunded_minor']) }}</td>
                                <td class="money" data-label="{{ __('app.finance.net') }}"><strong>{{ \App\Support\Display::money($total['net_minor']) }}</strong></td>
                                <td class="num" data-label="{{ __('app.finance.entries') }}">{{ \App\Support\Display::number($total['entries']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>

            @if ($rows !== [])
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.finance.by_day') }}</h2></div>
                    <div class="table-wrap"><table class="table">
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
                                    <td class="num nowrap">{{ \App\Support\Display::date($row['day'].' 12:00:00') }}</td>
                                    <td>{{ $branchNames[$row['branch_id']] ?? $row['branch_id'] }}</td>
                                    <td>{{ $row['currency'] }}</td>
                                    <td class="money">{{ \App\Support\Display::money($row['collected_minor']) }}</td>
                                    <td class="money">{{ \App\Support\Display::money($row['refunded_minor']) }}</td>
                                    <td class="money">{{ \App\Support\Display::money($row['net_minor']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                </div>
            @endif
            <div class="card">
                <div class="card-head"><h2>{{ __('app.finance.latest') }}</h2></div>

                @if ($entries === [])
                    <div class="card-body"><p class="muted small">{{ __('app.finance.empty') }}</p></div>
                @else
                    <div class="table-wrap"><table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('app.desk.time') }}</th>
                                <th>{{ __('app.finance.type') }}</th>
                                <th>{{ __('app.finance.amount') }}</th>
                                <th>{{ __('app.finance.currency') }}</th>
                                <th>{{ __('app.today.by') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($entries as $entry)
                                <tr wire:key="entry-{{ $loop->index }}">
                                    <td class="num nowrap">{{ $entry['time'] }}</td>
                                    <td>
                                        @switch($entry['type'])
                                            @case('payment') {{ __('app.finance.tx.payment') }} @break
                                            @case('refund') {{ __('app.finance.tx.refund') }} @break
                                            @case('adjustment') {{ __('app.finance.tx.adjustment') }} @break
                                            @default {{ $entry['type'] }}
                                        @endswitch
                                    </td>
                                    <td class="money">{{ $entry['amount'] }}</td>
                                    <td>{{ $entry['currency'] }}</td>
                                    <td>{{ $entry['actor'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </div>
        @endif
    </x-shell>
</div>
