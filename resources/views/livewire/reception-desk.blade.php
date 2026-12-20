<div wire:poll.30s>
    <x-shell
        :clinic="$clinic"
        :branch-name="$branchName"
        :heading="__('app.desk.title')"
        :sub="__('app.desk.sub')"
        :role="$roleLabel"
        :provider="$provider"
        :branch="$branch"
    >
        {{-- The only place on the web a visit is booked: the patient is at the counter,
             and the app is where patients book for themselves. --}}
        @if ($canBook)
            <div class="form-actions" style="margin-bottom:14px;">
                <a class="btn btn-primary" href="{{ route('desk.booking', ['provider' => \App\Support\ProviderSlug::of($provider), 'branch' => $branch]) }}">
                    {{ __('app.desk_booking.title') }}
                </a>
            </div>
        @endif

        <div class="stats">
            <x-ui.stat :label="__('app.appointment_status.confirmed')" :value="\App\Support\Display::number($counts['expected'])" :foot="__('app.desk.step.check-in')" />
            <x-ui.stat :label="__('app.appointment_status.checked_in')" :value="\App\Support\Display::number($counts['arrived'])" :foot="__('app.desk.step.start')" />
            <x-ui.stat :label="__('app.appointment_status.in_progress')" :value="\App\Support\Display::number($counts['waiting'])" :foot="__('app.desk.step.record')" />
            <x-ui.stat :label="__('app.appointment_status.completed')" :value="\App\Support\Display::number($counts['done'])" :foot="__('app.desk.step.complete')" />
        </div>

        <div class="split">
            <section class="card">
                <div class="card-head">
                    <h2>{{ __('app.desk.title') }}</h2>
                    <span class="chip"><span class="num">{{ $day }}</span> · {{ \App\Support\ShellContext::timezoneLabel($timezone) }}</span>
                </div>

                @if ($notice !== null)
                    <div class="card-body tight">
                        <p class="notice" role="status">{{ $notice }}</p>
                    </div>
                @endif

                @if ($refusal !== null)
                    <div class="card-body tight">
                        <p class="alert" role="alert">{{ $refusal }}</p>
                    </div>
                @endif

                @if ($pastCount > 0)
                    <div class="card-body tight">
                        <p class="muted">{{ __('app.desk.past_note', ['count' => \App\Support\Display::number($pastCount)]) }}</p>
                    </div>
                @endif

                @if ($appointments === [])
                    <x-ui.empty
                        icon="○"
                        :title="__('app.desk.empty')"
                        :text="__('app.desk.empty_hint')"
                    >
                        <x-slot:action>
                            <a class="btn btn-secondary btn-sm" href="{{ route('app.home') }}">{{ __('app.workspace') }}</a>
                        </x-slot:action>
                    </x-ui.empty>
                @else
                    <div class="table-wrap"><table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('app.desk.time') }}</th>
                                <th>{{ __('app.desk.patient') }}</th>
                                <th>{{ __('app.desk.doctor') }}</th>
                                @if ($branch === null)
                                    <th>{{ __('app.desk.branch') }}</th>
                                @endif
                                <th>{{ __('app.desk.reference') }}</th>
                                <th>{{ __('app.status') }}</th>
                                <th class="cell-actions">{{ __('app.next_step') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($appointments as $appointment)
                                <tr wire:key="appointment-{{ $appointment['id'] }}">
                                    <td class="num nowrap" data-label="{{ __('app.desk.time') }}">{{ $appointment['time'] }}</td>
                                    <td>
                                        {{ $appointment['patient_name'] }}
                                        @if (($appointment['service_name'] ?? null) !== null)
                                            <small class="muted">{{ $appointment['service_name'] }}@if (($appointment['category_name'] ?? null) !== null) · {{ $appointment['category_name'] }}@endif</small>
                                        @endif
                                    </td>
                                    <td data-label="{{ __('app.desk.doctor') }}">{{ $appointment['doctor_name'] }}</td>
                                    @if ($branch === null)
                                        <td data-label="{{ __('app.desk.branch') }}">{{ $appointment['branch_name'] }}</td>
                                    @endif
                                    <td class="num nowrap" data-label="{{ __('app.desk.reference') }}"><span class="code">{{ $appointment['reference'] }}</span></td>
                                    <td>
                                        <x-ui.badge :variant="match ($appointment['status']) {
                                            'confirmed' => 'info',
                                            'checked_in', 'in_progress' => 'warn',
                                            'completed' => 'ok',
                                            default => 'neutral',
                                        }">
                                            {{ __('app.appointment_status.'.$appointment['status']) }}
                                        </x-ui.badge>
                                    </td>
                                    <td class="cell-actions" data-label="{{ __('app.next_step') }}">
                                        @if ($appointment['payment_state'] !== null && ! in_array($appointment['payment_state'], ['paid', 'void'], true))
                                            <span class="who" style="text-align: end; margin-bottom: 6px;">
                                                <strong>{{ __('app.desk.due') }} <span class="num">{{ $appointment['amount_due'] }}</span></strong>
                                                <small>{{ __('app.desk.payment_state.'.$appointment['payment_state']) }}</small>
                                            </span>
                                        @endif

                                        @if ($appointment['status'] === 'in_progress' && ! $appointment['has_record'])
                                            <span class="who" style="text-align: end; margin-bottom: 6px;">
                                                <strong>{{ __('app.desk.waiting_record') }}</strong>
                                                <small>{{ __('app.desk.waiting_record_reason') }}</small>
                                            </span>
                                        @endif

                                        @if ($appointment['whatsapp'] !== null)
                                            <span class="row" style="justify-content: flex-end; margin-bottom: 6px;">
                                                <a class="btn btn-teal btn-sm" href="{{ $appointment['whatsapp'] }}"
                                                   target="_blank" rel="noopener">{{ __('app.confirmation.send') }}</a>
                                                <button type="button" class="btn btn-secondary btn-sm"
                                                        data-copy="{{ $appointment['confirmation'] }}"
                                                        data-label="{{ __('app.confirmation.copy') }}"
                                                        data-copied="{{ __('app.confirmation.copied') }}"
                                                >{{ __('app.confirmation.copy') }}</button>
                                            </span>
                                        @endif

                                        @if ($appointment['actions'] === [])
                                            <span class="muted">—</span>
                                        @endif

                                        <span class="row" style="justify-content: flex-end;">
                                            {{-- A receipt is the record of a visit that happened: before the
                                                 patient arrives there is nothing to print, so the button waits
                                                 for the check-in. --}}
                                            @if ($appointment['arrived'])
                                                <a class="btn btn-secondary btn-sm"
                                                   href="{{ route('receipt.show', ['provider' => \App\Support\ProviderSlug::of($provider), 'appointment' => $appointment['reference']]) }}"
                                                   target="_blank" rel="noopener">{{ __('app.receipt.title') }}</a>
                                            @endif

                                            @if ($appointment['can_collect'])
                                                @if ($collecting === $appointment['id'])
                                                    <span class="row" style="gap:8px;align-items:center;">
                                                        <input type="text" dir="ltr" inputmode="decimal" style="width:110px;"
                                                               wire:model="collectAmount" aria-label="{{ __('app.desk.amount') }}">
                                                        <select wire:model="collectMethod" aria-label="{{ __('app.desk.method') }}">
                                                            <option value="cash">{{ __('app.payment_method.cash') }}</option>
                                                            <option value="visa">{{ __('app.desk.methods.visa') }}</option>
                                                            <option value="wallet">{{ __('app.desk.methods.wallet') }}</option>
                                                            <option value="instapay">{{ __('app.desk.methods.instapay') }}</option>
                                                        </select>
                                                        <input type="text" maxlength="120" style="width:160px;"
                                                               wire:model="collectNote" placeholder="{{ __('app.desk.note') }}"
                                                               aria-label="{{ __('app.desk.note') }}">
                                                        <button data-guard type="button" class="btn btn-primary btn-sm"
                                                                wire:click="collect('{{ $appointment['id'] }}')"
                                                                wire:loading.attr="disabled" wire:target="collect"
                                                        >{{ __('app.desk.confirm_collect') }}</button>
                                                        <button type="button" class="btn btn-secondary btn-sm" wire:click="cancelCollect">{{ __('app.admin.cancel') }}</button>
                                                    </span>
                                                @else
                                                    <button data-guard
                                                        type="button"
                                                        class="btn btn-secondary btn-sm"
                                                        wire:click="startCollect('{{ $appointment['id'] }}')"
                                                        wire:loading.attr="disabled"
                                                        wire:target="startCollect"
                                                    >{{ __('app.desk.collect') }}</button>
                                                @endif
                                            @endif

                                            @foreach ($appointment['actions'] as $action)
                                                <button data-guard
                                                    type="button"
                                                    class="btn {{ $action === 'no-show' ? 'btn-secondary' : ($action === 'check-in' ? 'btn-teal' : 'btn-primary') }} btn-sm"
                                                    wire:click="act('{{ $appointment['id'] }}', '{{ $action }}')"
                                                    wire:loading.attr="disabled"
                                                    wire:target="act"
                                                >{{ __('app.desk.action.'.$action) }}</button>
                                            @endforeach
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                @endif
            </section>

            <aside class="stack">
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.desk.progress') }}</h2></div>
                    <div class="card-body">
                        <div class="steps">
                            <div class="step">
                                <span class="bullet">١</span>
                                <div>
                                    <p class="label">{{ __('app.desk.step.check-in') }}</p>
                                    <p class="note">{{ \App\Support\Display::number($counts['expected']) }} {{ __('app.appointment_status.confirmed') }}</p>
                                </div>
                            </div>
                            <div class="step">
                                <span class="bullet">٢</span>
                                <div>
                                    <p class="label">{{ __('app.desk.step.start') }}</p>
                                    <p class="note">{{ \App\Support\Display::number($counts['arrived']) }} {{ __('app.appointment_status.checked_in') }}</p>
                                </div>
                            </div>
                            <div class="step">
                                <span class="bullet">٣</span>
                                <div>
                                    <p class="label">{{ __('app.desk.step.record') }}</p>
                                    <p class="note">{{ \App\Support\Display::number($counts['waiting']) }} {{ __('app.appointment_status.in_progress') }}</p>
                                </div>
                            </div>
                            <div class="step">
                                <span class="bullet">٤</span>
                                <div>
                                    <p class="label">{{ __('app.desk.step.complete') }}</p>
                                    <p class="note">{{ \App\Support\Display::number($counts['done']) }} {{ __('app.appointment_status.completed') }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @php($waiting = array_values(array_filter($appointments, static fn (array $row): bool => $row['status'] === 'in_progress' && ! $row['has_record'])))
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.desk.waiting_record') }}</h2></div>
                    <div class="card-body">
                        @if ($waiting === [])
                            <p class="muted small">{{ __('app.desk.no_waiting') }}</p>
                        @else
                            <div class="list">
                                @foreach ($waiting as $row)
                                    <div class="list-item" wire:key="waiting-{{ $row['id'] }}">
                                        <span class="n">!</span>
                                        <div>
                                            <p>{{ $row['patient_name'] }}</p>
                                            <small class="num">{{ $row['time'] }} · {{ $row['doctor_name'] }}</small>
                                            <small>{{ __('app.desk.waiting_record_reason') }}</small>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
                @if ($presence !== null)
                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.desk.presence') }}</h2></div>
                        <div class="card-body">
                            <div class="field">
                                <input id="presenceSearch" type="text" wire:model.live.debounce.400ms="presenceSearch"
                                       placeholder="{{ __('app.desk.presence_search') }}">
                            </div>
                            @if ($presence === [])
                                <p class="muted">{{ $presenceSearch === '' ? __('app.desk.presence_empty') : __('app.desk.presence_no_match') }}</p>
                            @else
                                <div class="list">
                                    @foreach ($presence as $person)
                                        <div class="list-item" wire:key="present-{{ $person['id'] }}">
                                            <span class="n">•</span>
                                            <div>
                                                <p>
                                                    {{ $person['name'] }}
                                                    <span class="badge {{ $person['badge'] }}">{{ __('app.desk.presence_status.'.$person['status']) }}</span>
                                                </p>
                                                <small>
                                                    {{ $person['job_title'] ?? __('app.roles.'.$person['role']) }}@if ($person['specialty'] !== null) · {{ $person['specialty'] }}@endif
                                                    @if ($person['last_seen'] !== null) · {{ __('app.desk.presence_last_seen', ['time' => $person['last_seen']]) }}@endif
                                                </small>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            </aside>
        </div>
    </x-shell>
</div>
