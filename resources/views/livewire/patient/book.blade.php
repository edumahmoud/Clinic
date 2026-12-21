<div>
    <x-shell :patient="true" :heading="__('app.patient.book_title')" :sub="__('app.patient.book_hint')">
        @if ($notice !== null)
            <p class="notice" role="status">
                {{ $notice }} @if ($reference !== null) <span class="num" dir="ltr">{{ $reference }}</span> @endif
            </p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        @if ($notice !== null && $reference !== null)
            <div class="card">
                <div class="card-body">
                    <div class="row wrap">
                        <a class="btn btn-primary btn-sm" href="{{ route('patient.appointments') }}">{{ __('app.patient.nav_appointments') }}</a>
                        <button class="btn btn-secondary btn-sm" type="button" wire:click="$refresh">{{ __('app.patient.book_another') }}</button>
                    </div>
                </div>
            </div>
        @endif

        @if ($offerings === [])
            <div class="card">
                <x-ui.empty icon="○" :title="__('app.booking.empty')" :text="__('app.patient.book_hint')" />
            </div>
        @else
            <div class="split">
                <div class="stack">
                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.patient.step_service') }}</h2></div>
                        <div class="card-body">
                            <div class="stack">
                                @foreach ($offerings as $offering)
                                    <div class="list-item" wire:key="offering-{{ $offering['id'] }}"
                                         style="display:grid;grid-template-columns:24px 1fr auto;align-items:center;gap:12px;padding:14px 16px;@if ($offeringId === $offering['id']) border-color:var(--brand); @endif">
                                        <span class="n" style="@if ($offeringId === $offering['id']) background:var(--brand);color:#fff; @endif">{{ $offeringId === $offering['id'] ? '✓' : $loop->iteration }}</span>
                                        <div style="min-width:0;">
                                            <p style="font-weight:600;">{{ $offering['service'] }} — {{ $offering['doctor'] }}</p>
                                            <small class="muted">{{ $offering['provider'] }} · {{ $offering['branch'] }} · {{ $offering['duration'] }} {{ __('app.patient.minutes') }}</small>
                                        </div>
                                        <div style="text-align:end;white-space:nowrap;">
                                            <p class="money" style="font-weight:600;">{{ $offering['price'] }}</p>
                                            <button data-guard wire:target="selectOffering" class="btn btn-ghost btn-sm" type="button" wire:click="selectOffering('{{ $offering['id'] }}')">
                                                {{ $offeringId === $offering['id'] ? __('app.patient.chosen') : __('app.patient.choose') }}
                                            </button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    @if ($chosen !== null)
                        <div class="card">
                            <div class="card-head"><h2>{{ __('app.patient.step_time') }}</h2></div>
                            <div class="card-body">
                                @if ($slots === [])
                                    <p class="muted small">{{ __('app.booking.no_times') }}</p>
                                @else
                                    <div class="chips" style="margin-bottom:14px;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));">
                                        @foreach ($slots as $day)
                                            <button data-guard wire:target="chooseDay" type="button"
                                                    @class(['chip', 'chip-slot', 'is-on' => $activeDay !== null && $activeDay['day'] === $day['day']])
                                                    style="white-space:nowrap;justify-content:center;"
                                                    wire:key="day-{{ $day['day'] }}"
                                                    wire:click="chooseDay('{{ $day['day'] }}')">
                                                {{ $day['label'] }}
                                            </button>
                                        @endforeach
                                    </div>
                                    @if ($activeDay !== null)
                                        <div class="chips" style="display:grid;grid-template-columns:repeat(8,minmax(0,1fr));">
                                            @foreach ($activeDay['slots'] as $candidate)
                                                {{-- A time already taken keeps its place on the grid and goes
                                                     dark: the day reads as full, not as empty. --}}
                                                @if ($candidate['state'] === 'booked')
                                                    <button type="button" class="chip chip-slot is-booked"
                                                            style="justify-content:center;"
                                                            wire:key="slot-{{ $candidate['id'] }}"
                                                            disabled aria-disabled="true">
                                                        <span class="num">{{ $candidate['time'] }}</span>
                                                        <span class="tag">{{ __('app.booking.state_booked') }}</span>
                                                    </button>
                                                @else
                                                    <button data-guard wire:target="chooseSlot" type="button"
                                                            @class(['chip', 'chip-slot', 'is-on' => $slotId === $candidate['id']])
                                                            style="justify-content:center;"
                                                            wire:key="slot-{{ $candidate['id'] }}"
                                                            wire:click="chooseSlot('{{ $candidate['id'] }}')">
                                                        <span class="num">{{ $candidate['time'] }}</span>
                                                    </button>
                                                @endif
                                            @endforeach
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @endif

                    @if ($slot !== null)
                        <div class="card">
                            <div class="card-head"><h2>{{ __('app.patient.step_details') }}</h2></div>
                            <form class="card-body" wire:submit="book" novalidate>
                                <div class="form-grid">
                                    <div class="field @error('patientName') has-error @enderror">
                                        <label for="patientName">{{ __('app.patient.name') }}</label>
                                        <input id="patientName" type="text" wire:model="patientName">
                                        @error('patientName') <span class="error">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="field @error('patientPhone') has-error @enderror">
                                        <label for="patientPhone">{{ __('app.patient.phone') }}</label>
                                        <input id="patientPhone" type="tel" dir="ltr" wire:model="patientPhone">
                                        @error('patientPhone') <span class="error">{{ $message }}</span> @enderror
                                    </div>
                                </div>
                                <div class="form-actions">
                                    <button data-guard wire:target="book" class="btn btn-primary" type="submit" wire:loading.attr="disabled">{{ __('app.patient.confirm') }}</button>
                                </div>
                            </form>
                        </div>
                    @endif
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
                </div>

                <aside class="stack">
                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.patient.summary') }}</h2></div>
                        <div class="card-body">
                            <dl class="record" style="grid-template-columns:88px 1fr;">
                                <dt>{{ __('app.booking.service') }}</dt>
                                <dd>{{ $chosen['service'] ?? '—' }}</dd>
                                <dt>{{ __('app.desk.doctor') }}</dt>
                                <dd>{{ $chosen['doctor'] ?? '—' }}</dd>
                                <dt>{{ __('app.desk.branch') }}</dt>
                                <dd>{{ $chosen['branch'] ?? '—' }}</dd>
                                <dt>{{ __('app.patient.time') }}</dt>
                                <dd>{{ $slot === null ? '—' : $slot['label'].' · ' }}@if ($slot !== null)<span class="num">{{ $slot['time'] }}</span>@endif</dd>
                                <dt>{{ __('app.patient.price') }}</dt>
                                <dd class="money">{{ $chosen['price'] ?? '—' }}</dd>
                            </dl>
                            <p class="muted small" style="margin-top:12px;">{{ __('app.patient.next_hint') }}</p>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.patient.after_booking') }}</h2></div>
                        <div class="card-body">
                            <div class="stack" style="gap:10px;">
                                <p class="small" style="margin:0;">{{ __('app.patient.after_1') }}</p>
                                <p class="small" style="margin:0;">{{ __('app.patient.after_2') }}</p>
                                <p class="small" style="margin:0;">{{ __('app.patient.after_3') }}</p>
                            </div>
                        </div>
                    </div>

                </aside>
            </div>
        @endif
    </x-shell>
</div>
