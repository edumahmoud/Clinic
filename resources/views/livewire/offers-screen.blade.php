<div>
    <x-shell :heading="__('app.offers.title')" :sub="__('app.offers.sub')">
        <style>
            .offer-card { background: #fff; border-radius: 14px; padding: 18px; box-shadow: 0 1px 3px rgba(20,16,14,.06); margin-bottom: 16px; }
            .offer-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
            .offer-card .field { margin-bottom: 12px; }
            .offer-card label { display: block; font-size: 13px; color: #6c6a70; margin-bottom: 6px; }
            .offer-card input, .offer-card select { width: 100%; border: 1px solid #e3e0dd; border-radius: 10px; padding: 10px 12px; font: inherit; font-size: 14px; background: #fcfbfa; }
            .offer-table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 14px; overflow: hidden; }
            .offer-table th, .offer-table td { padding: 10px 12px; font-size: 13.5px; text-align: start; border-top: 1px solid #f0edeb; }
            .offer-table thead th { background: #fbf9f7; color: #6c6a70; font-weight: 500; }
            .offer-pill { font-size: 12px; padding: 3px 9px; border-radius: 999px; background: #f1efec; color: #4a4744; }
            .offer-pill.on { background: #e7f4ec; color: #1f6b3f; }
            @media (max-width: 700px) {
                .offer-card { padding: 14px; }
                .offer-table th:nth-child(4), .offer-table td:nth-child(4) { display: none; }
            }
        </style>

        @if ($notice !== null)<p class="notice">{{ $notice }}</p>@endif
        @if ($refusal !== null)<p class="error">{{ $refusal }}</p>@endif

        <form class="offer-card" wire:submit="create">
            <div class="offer-grid">
                <div class="field">
                    <label for="name">{{ __('app.offers.field_name') }}</label>
                    <input id="name" wire:model="name" maxlength="120">
                    @error('name') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="field">
                    <label for="kind">{{ __('app.offers.field_kind') }}</label>
                    <select id="kind" wire:model.live="kind">
                        <option value="percent">{{ __('app.offers.kinds.percent') }}</option>
                        <option value="amount">{{ __('app.offers.kinds.amount') }}</option>
                    </select>
                </div>
                @if ($kind === 'percent')
                    <div class="field">
                        <label for="percent">{{ __('app.offers.field_percent') }}</label>
                        <input id="percent" type="number" min="1" max="99" wire:model="percent">
                    </div>
                @else
                    <div class="field">
                        <label for="amount">{{ __('app.offers.field_amount') }}</label>
                        <input id="amount" type="number" min="1" wire:model="amount">
                    </div>
                @endif
                <div class="field">
                    <label for="scope">{{ __('app.offers.field_scope') }}</label>
                    <select id="scope" wire:model.live="scope">
                        <option value="all">{{ __('app.offers.scopes.all') }}</option>
                        <option value="service">{{ __('app.offers.scopes.service') }}</option>
                        <option value="doctor">{{ __('app.offers.scopes.doctor') }}</option>
                        <option value="branch">{{ __('app.offers.scopes.branch') }}</option>
                    </select>
                </div>
                @if ($scope === 'service')
                    <div class="field">
                        <label for="service">{{ __('app.offers.field_service') }}</label>
                        <select id="service" wire:model="service">
                            @foreach ($services as $option)
                                <option value="{{ $option->id }}">{{ $option->name_ar }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($scope === 'doctor')
                    <div class="field">
                        <label for="doctor">{{ __('app.offers.field_doctor') }}</label>
                        <select id="doctor" wire:model="doctor">
                            @foreach ($doctors as $option)
                                <option value="{{ $option->id }}">{{ $option->name ?? '—' }}</option>
                            @endforeach
                        </select>
                    </div>
                @elseif ($scope === 'branch')
                    <div class="field">
                        <label for="branch">{{ __('app.offers.field_branch') }}</label>
                        <select id="branch" wire:model="branch">
                            @foreach ($branches as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="field @if ($errors->has('startsOn') || $errors->has('startsAt')) has-error @endif">
                    <label for="starts">{{ __('app.offers.field_from') }} <span class="hint">{{ __('app.offers.date_hint') }}</span></label>
                    <input id="starts" type="text" dir="ltr" inputmode="numeric" autocomplete="off" placeholder="31/12/2026" wire:model="startsOn">
                    @error('startsOn') <span class="error">{{ $message }}</span> @enderror
                    @error('startsAt') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="field @if ($errors->has('endsOn') || $errors->has('endsAt')) has-error @endif">
                    <label for="ends">{{ __('app.offers.field_to') }} <span class="hint">{{ __('app.offers.date_hint') }}</span></label>
                    <input id="ends" type="text" dir="ltr" inputmode="numeric" autocomplete="off" placeholder="31/01/2027" wire:model="endsOn">
                    @error('endsOn') <span class="error">{{ $message }}</span> @enderror
                    @error('endsAt') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div class="field">
                    <label for="max">{{ __('app.offers.field_max') }}</label>
                    <input id="max" type="number" min="1" wire:model="maxUses">
                </div>
            </div>

            <button type="submit" class="btn btn-primary" data-guard wire:target="create">{{ __('app.offers.create') }}</button>
        </form>

        @if ($offers === [])
            <x-ui.empty icon="○" :title="__('app.offers.empty')" />
        @else
            <table class="offer-table">
                <thead>
                    <tr>
                        <th>{{ __('app.offers.col_name') }}</th>
                        <th>{{ __('app.offers.col_value') }}</th>
                        <th>{{ __('app.offers.col_window') }}</th>
                        <th>{{ __('app.offers.col_uses') }}</th>
                        <th>{{ __('app.offers.col_status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($offers as $offer)
                        <tr wire:key="offer-{{ $offer->id }}">
                            <td>{{ $offer->name }}</td>
                            <td>
                                @if ($offer->kind === 'percent')
                                    {{ __('app.offers.percent_value', ['value' => $offer->percent_off]) }}
                                @else
                                    {{ __('app.offers.amount_value', ['value' => \App\Support\Display::money((int) $offer->amount_off_minor)]) }}
                                @endif
                            </td>
                            <td>{{ \App\Support\Display::date((string) $offer->starts_at) }} — {{ \App\Support\Display::date((string) $offer->ends_at) }}</td>
                            <td>{{ \App\Support\Display::number((int) $offer->used_count) }}{{ $offer->max_uses === null ? '' : ' / '.\App\Support\Display::number((int) $offer->max_uses) }}</td>
                            <td>
                                <button type="button" class="offer-pill {{ $offer->status === 'active' ? 'on' : '' }}"
                                        wire:click="toggle('{{ $offer->id }}')" data-guard wire:target="toggle">
                                    {{ __('app.offers.statuses.'.$offer->status) }}
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-shell>
</div>
