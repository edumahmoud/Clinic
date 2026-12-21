<div wire:poll.15s="refreshTimes">
    <x-shell :provider="$this->providerId()" :heading="__('app.desk_booking.title')" :sub="__('app.desk_booking.hint')">
        @if ($notice !== null)
            <p class="notice" role="status">
                {{ $notice }} @if ($reference !== null) <span class="num code">{{ $reference }}</span> @endif
            </p>
        @endif

        @if ($whatsapp !== null)
            <div class="form-actions" style="margin: 10px 0 4px;">
                <a class="btn btn-teal btn-sm" href="{{ $whatsapp }}" target="_blank" rel="noopener">
                    {{ __('app.confirmation.send') }}
                </a>
                <button type="button" class="btn btn-secondary btn-sm"
                        data-copy="{{ $confirmationText }}"
                        data-label="{{ __('app.confirmation.copy') }}"
                        data-copied="{{ __('app.confirmation.copied') }}"
                >{{ __('app.confirmation.copy') }}</button>
            </div>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        <div class="stack">
            {{-- ١) المريض --}}
            <div class="card">
                <div class="card-head"><h2>{{ __('app.desk_booking.patient') }}</h2></div>
                <div class="card-body">
                    <form wire:submit="searchPatients" novalidate>
                        <div class="inline-form">
                            <div class="field">
                                <label for="patientSearch">{{ __('app.desk_booking.search_label') }}</label>
                                <input id="patientSearch" type="text" wire:model="search"
                                       placeholder="{{ __('app.desk_booking.search_hint') }}">
                            </div>
                            <button data-guard wire:target="searchPatients" class="btn btn-secondary btn-sm"
                                    type="submit" wire:loading.attr="disabled">{{ __('app.desk_booking.search') }}</button>
                        </div>
                    </form>

                    @if ($patientLabel !== null)
                        <p class="small" style="margin-top:12px;">
                            <strong>{{ $patientLabel }}</strong>
                            <span class="muted">— {{ __('app.desk_booking.chosen') }}</span>
                        </p>
                    @endif

                    @if ($patients !== [])
                        <div class="table-wrap" style="margin-top:12px;"><table class="table">
                            <thead>
                                <tr>
                                    <th>{{ __('app.desk.patient') }}</th>
                                    <th>{{ __('app.patient.phone') }}</th>
                                    <th class="cell-actions">{{ __('app.next_step') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($patients as $patient)
                                    <tr wire:key="patient-{{ $patient['id'] }}">
                                        <td>{{ $patient['name'] }}</td>
                                        <td class="num" dir="ltr">{{ $patient['phone'] ?? '—' }}</td>
                                        <td class="cell-actions">
                                            <button data-guard wire:target="choosePatient" type="button"
                                                    class="btn btn-secondary btn-sm"
                                                    wire:click="choosePatient('{{ $patient['id'] }}')"
                                                    wire:loading.attr="disabled">{{ __('app.desk_booking.choose') }}</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @elseif ($search !== '')
                        <p class="muted small" style="margin-top:12px;">{{ __('app.desk_booking.no_patients') }}</p>
                    @endif
                </div>
            </div>

            {{-- ٢) الخدمة --}}
            <div class="card">
                <div class="card-head"><h2>{{ __('app.desk_booking.service') }}</h2></div>
                @if ($offerings === [])
                    <div class="card-body"><p class="muted small">{{ __('app.booking.empty') }}</p></div>
                @else
                    <div class="table-wrap"><table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('app.booking.service') }}</th>
                                <th>{{ __('app.desk.doctor') }}</th>
                                <th>{{ __('app.desk.branch') }}</th>
                                <th>{{ __('app.booking.price') }}</th>
                                <th class="cell-actions">{{ __('app.next_step') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($offerings as $offering)
                                <tr wire:key="offering-{{ $offering['id'] }}">
                                    <td>{{ $offering['service'] }}</td>
                                    <td>{{ $offering['doctor'] }}</td>
                                    <td>{{ $offering['branch'] ?? '—' }}</td>
                                    <td class="money">{{ $offering['price'] }}</td>
                                    <td class="cell-actions">
                                        <button data-guard wire:target="chooseOffering" type="button"
                                                class="btn btn-secondary btn-sm"
                                                wire:click="chooseOffering('{{ $offering['id'] }}')"
                                                wire:loading.attr="disabled">{{ __('app.booking.show_times') }}</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </div>

            {{-- ٣) الميعاد --}}
            @if ($offeringId !== null)
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.booking.times') }}</h2></div>
                    <div class="card-body">
                        @if ($slots === [])
                            <p class="muted small">{{ __('app.booking.no_times') }}</p>
                        @else
                            <div class="chips">
                                @foreach ($slots as $slot)
                                    @if ($slot['state'] === 'booked')
                                        <button type="button" class="chip chip-slot is-booked"
                                            wire:key="slot-{{ $slot['id'] }}"
                                            disabled aria-disabled="true"
                                        >{{ $slot['label'] }}
                                            <span class="tag">{{ __('app.booking.state_booked') }}</span></button>
                                    @else
                                        <button data-guard wire:target="selectSlot" type="button"
                                            @class(['chip', 'chip-slot', 'is-on' => $selectedSlot === $slot['id']])
                                            wire:key="slot-{{ $slot['id'] }}"
                                            wire:click="selectSlot('{{ $slot['id'] }}')"
                                            wire:loading.attr="disabled"
                                        >{{ $slot['label'] }}</button>
                                    @endif
                                @endforeach
                            </div>

                            <div class="form-actions" style="margin-top:14px;">
                                <button data-guard wire:target="book" type="button" class="btn btn-primary"
                                        wire:click="book"
                                        @if ($selectedSlot === null || $patientId === null) disabled @endif
                                        wire:loading.attr="disabled">{{ __('app.desk_booking.book') }}</button>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </x-shell>
</div>
