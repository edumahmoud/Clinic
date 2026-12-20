<div>
    <x-shell
        :provider="$provider"
        :heading="__('app.plan.title')"
        :sub="__('app.plan.hint')"
    >
        @if ($notice !== null)
            <p class="notice" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        <div class="card">
            <div class="card-head"><h2>{{ $patientName }}</h2></div>
            <div class="card-body">
                <p class="muted small">{{ __('app.plan.hint') }}</p>
                <div class="form-actions">
                    <button data-guard class="btn btn-secondary btn-sm" type="button"
                            wire:click="openPlan" wire:loading.attr="disabled">{{ __('app.plan.open') }}</button>
                </div>
            </div>
        </div>

        @forelse ($plans as $plan)
            <div class="card" wire:key="plan-{{ $plan['id'] }}">
                <div class="card-head">
                    <h2>{{ __('app.plan.one') }} · {{ $plan['opened'] }}</h2>
                    <x-ui.badge :variant="$plan['open'] ? 'info' : 'ok'">
                        {{ __('app.plan.statuses.'.$plan['status']) }}
                    </x-ui.badge>
                </div>

                @if ($plan['items'] === [])
                    <div class="card-body"><p class="muted small">{{ __('app.plan.no_items') }}</p></div>
                @else
                    <div class="table-wrap"><table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('app.plan.service') }}</th>
                                <th>{{ __('app.plan.tooth') }}</th>
                                <th>{{ __('app.plan.price') }}</th>
                                <th>{{ __('app.plan.sessions') }}</th>
                                <th>{{ __('app.status') }}</th>
                                <th class="cell-actions">{{ __('app.next_step') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($plan['items'] as $item)
                                <tr wire:key="item-{{ $item['id'] }}">
                                    <td>{{ $item['service'] }}</td>
                                    <td>{{ $item['tooth'] ?? '—' }}</td>
                                    <td class="num nowrap">{{ $item['price'] }}</td>
                                    <td class="num">{{ $item['sessions'] }}</td>
                                    <td>
                                        <x-ui.badge variant="neutral">{{ __('app.plan.item_statuses.'.$item['status']) }}</x-ui.badge>
                                    </td>
                                    <td class="cell-actions">
                                        @if ($item['status'] === 'planned')
                                            <button class="btn btn-secondary btn-sm" type="button"
                                                    wire:click="setItemStatus('{{ $item['id'] }}', 'in_progress')">{{ __('app.plan.start') }}</button>
                                        @elseif ($item['status'] === 'in_progress')
                                            <button class="btn btn-secondary btn-sm" type="button"
                                                    wire:click="setItemStatus('{{ $item['id'] }}', 'completed')">{{ __('app.plan.finish') }}</button>
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif

                @if ($plan['open'])
                    <form class="card-body" wire:submit="addItem" novalidate>
                        <div class="form-grid">
                            <div class="field @error('itemServiceId') has-error @enderror">
                                <label for="itemServiceId">{{ __('app.plan.service') }}</label>
                                <select id="itemServiceId" wire:model="itemServiceId">
                                    <option value="">{{ __('app.plan.pick_service') }}</option>
                                    @foreach ($services as $service)
                                        <option value="{{ $service['id'] }}">{{ $service['name'] }}@if ($service['price'] !== null) — {{ $service['price'] }}@endif</option>
                                    @endforeach
                                </select>
                                @error('itemServiceId') <span class="error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field @error('itemTooth') has-error @enderror">
                                <label for="itemTooth">{{ __('app.plan.tooth') }}</label>
                                <input id="itemTooth" type="text" wire:model="itemTooth" maxlength="60">
                                @error('itemTooth') <span class="error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field @error('itemPrice') has-error @enderror">
                                <label for="itemPrice">{{ __('app.plan.price') }}</label>
                                <input id="itemPrice" type="number" step="0.01" min="0" wire:model="itemPrice">
                                @error('itemPrice') <span class="error">{{ $message }}</span> @enderror
                            </div>
                            <div class="field @error('itemSessions') has-error @enderror">
                                <label for="itemSessions">{{ __('app.plan.sessions') }}</label>
                                <input id="itemSessions" type="number" min="1" max="60" wire:model="itemSessions">
                                @error('itemSessions') <span class="error">{{ $message }}</span> @enderror
                            </div>
                        </div>
                        <div class="form-actions">
                            <button data-guard class="btn btn-secondary btn-sm" type="submit" wire:loading.attr="disabled">{{ __('app.plan.add_item') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        @empty
            <div class="card">
                <div class="card-body"><p class="muted">{{ __('app.plan.empty') }}</p></div>
            </div>
        @endforelse

        <div class="card">
            <div class="card-head"><h2>{{ __('app.plan.visits') }}</h2></div>

            @if ($appointments === [])
                <div class="card-body"><p class="muted small">{{ __('app.plan.no_visits') }}</p></div>
            @else
                <div class="table-wrap"><table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.plan.visit_date') }}</th>
                            <th>{{ __('app.desk.reference') }}</th>
                            <th>{{ __('app.plan.item') }}</th>
                            <th class="cell-actions">{{ __('app.next_step') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($appointments as $appointment)
                            <tr wire:key="visit-{{ $appointment['id'] }}">
                                <td class="num nowrap">{{ $appointment['date'] }}</td>
                                <td class="num nowrap"><span class="code">{{ $appointment['reference'] }}</span></td>
                                <td>
                                    @if ($appointment['item'] !== null)
                                        <span class="muted small">{{ __('app.plan.linked') }}</span>
                                    @else
                                        <select wire:model="linkChoice.{{ $appointment['id'] }}">
                                            <option value="">{{ __('app.plan.pick_item') }}</option>
                                            @foreach ($plans as $plan)
                                                @foreach ($plan['items'] as $item)
                                                    <option value="{{ $item['id'] }}">{{ $item['service'] }}@if ($item['tooth'] !== null) · {{ $item['tooth'] }}@endif</option>
                                                @endforeach
                                            @endforeach
                                        </select>
                                    @endif
                                </td>
                                <td class="cell-actions">
                                    @if ($appointment['item'] === null)
                                        <button class="btn btn-secondary btn-sm" type="button"
                                                wire:click="linkAppointment('{{ $appointment['id'] }}')">{{ __('app.plan.link') }}</button>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>
    </x-shell>
</div>
