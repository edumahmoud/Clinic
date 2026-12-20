<div>
    <x-shell
        :provider="$provider"
        :heading="__('app.booking.title')"
        :sub="__('app.booking.hint')"
    >
        @if ($notice !== null)
            <p class="notice" role="status">
                {{ $notice }} @if ($reference !== null) <span class="num code">{{ $reference }}</span> @endif
            </p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        <div class="split">
        <div class="stack">
        <div class="card">
            <div class="card-head"><h2>{{ __('app.booking.title') }}</h2></div>

            @if ($offerings === [])
                <x-ui.empty
                    icon="○"
                    :title="__('app.booking.empty')"
                    :text="__('app.booking.hint')"
                />
            @else
                <div class="table-wrap"><table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.booking.service') }}</th>
                            <th>{{ __('app.desk.doctor') }}</th>
                            <th>{{ __('app.desk.branch') }}</th>
                            <th>{{ __('app.admin.duration') }}</th>
                            <th>{{ __('app.booking.price') }}</th>
                            <th class="cell-actions">{{ __('app.next_step') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($offerings as $offering)
                            <tr wire:key="offering-{{ $offering['id'] }}">
                                <td>{{ $offering['service_name'] ?? $offering['service_ar'] ?? '—' }}</td>
                                <td>{{ $offering['doctor_name'] ?? $offering['doctor'] ?? '—' }}</td>
                                <td>{{ $offering['branch_name'] ?? $offering['branch'] ?? '—' }}</td>
                                <td class="num">{{ $offering['duration'] ?? '—' }}</td>
                                <td class="money">
                                    @if (($offering['offer'] ?? null) !== null)
                                        {{-- The price after the offer, with the catalogue price
                                             struck through and the offer named. --}}
                                        <strong>{{ number_format($offering['offer']['final_minor'] / 100, 2) }}</strong>
                                        <span class="muted small">{{ $offering['currency'] }}</span>
                                        <s class="muted small">{{ $offering['price'] }}</s>
                                        <span class="offer-tag">{{ $offering['offer']['label'] }}</span>
                                    @else
                                        {{ $offering['price'] ?? '—' }} @if (isset($offering['currency']))<span class="muted small">{{ $offering['currency'] }}</span>@endif
                                    @endif
                                </td>
                                <td class="cell-actions">
                                    <button data-guard wire:target="selectOffering"
                                        type="button"
                                        class="btn btn-primary btn-sm"
                                        wire:click="selectOffering('{{ $offering['id'] }}')"
                                        wire:loading.attr="disabled"
                                    >{{ __('app.booking.show_times') }}</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        @if ($branches !== [])
            <div class="card">
                <div class="card-head"><h2>{{ __('app.patient.branches') }}</h2></div>
                <div class="card-body">
                    <div class="stack" style="gap:10px;">
                        @foreach ($branches as $branch)
                            <div>
                                <p class="small" style="margin:0;font-weight:600;">{{ $branch['name'] }}</p>
                                <p class="muted small" style="margin:0;">{{ $branch['address'] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        @if ($offeringId !== null)
            <div class="card">
                <div class="card-head"><h2>{{ __('app.booking.times') }}</h2></div>

                @if ($slots === [])
                    <div class="card-body">
                        <p class="muted small">{{ __('app.booking.no_times') }}</p>
                    </div>
                @else
                    <div class="card-body">
                        <div class="chips">
                            @foreach ($slots as $slot)
                                {{-- A time already taken keeps its place and goes dark, so the
                                     day reads as full rather than as empty. --}}
                                @if (($slot['state'] ?? 'available') === 'booked')
                                    <button type="button" class="chip chip-slot is-booked"
                                        wire:key="slot-{{ $slot['id'] }}"
                                        disabled aria-disabled="true"
                                    >{{ $slot['label'] ?? $slot['starts_at'] ?? $slot['id'] }}
                                        <span class="tag">{{ __('app.booking.state_booked') }}</span></button>
                                @else
                                    <button data-guard wire:target="selectSlot"
                                        type="button"
                                        @class(['chip', 'chip-slot', 'is-on' => $selectedSlot === $slot['id']])
                                        wire:key="slot-{{ $slot['id'] }}"
                                        wire:click="selectSlot('{{ $slot['id'] }}')"
                                        wire:loading.attr="disabled"
                                    >{{ $slot['label'] ?? $slot['starts_at'] ?? $slot['id'] }}</button>
                                @endif
                            @endforeach
                        </div>

                        {{-- The one brand-coloured control on the page: the press that
                             turns a picked hour into a booking. --}}
                        <div class="form-actions" style="margin-top:14px;">
                            <button data-guard wire:target="book"
                                type="button"
                                class="btn btn-primary"
                                wire:click="book"
                                @if ($selectedSlot === null) disabled @endif
                                wire:loading.attr="disabled"
                            >{{ __('app.booking.confirm_time') }}</button>
                        </div>
                    </div>
                @endif
            </div>
        @endif
        </div>

        <aside class="stack">
            <div class="card">
                <div class="card-head"><h2>{{ __('app.booking.how') }}</h2></div>
                <div class="card-body">
                    <div class="next-list">
                        <div class="next-item"><span class="n">١</span><div><p>{{ __('app.booking.how_1') }}</p></div></div>
                        <div class="next-item"><span class="n">٢</span><div><p>{{ __('app.booking.how_2') }}</p></div></div>
                        <div class="next-item"><span class="n">٣</span><div><p>{{ __('app.booking.how_3') }}</p></div></div>
                        <div class="next-item"><span class="n">٤</span><div><p>{{ __('app.booking.how_4') }}</p></div></div>
                    </div>
                </div>
            </div>
        </aside>
        </div>
    </x-shell>
</div>
