<div>
    <x-shell :patient="true" :heading="__('app.patient.nav_appointments')" :sub="__('app.patient.appointments_hint')">
        <x-slot:actions>
            <a class="btn btn-primary" href="{{ route('patient.book') }}">{{ __('app.patient.nav_book') }}</a>
        </x-slot:actions>

        @if ($notice !== null)
            <p class="notice" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        <div class="stats" style="grid-template-columns:repeat(3,minmax(0,1fr));">
            <x-ui.stat :label="__('app.patient.upcoming')" :value="count($upcoming)" :foot="__('app.patient.upcoming_foot')" />
            <x-ui.stat :label="__('app.patient.past')" :value="count($past)" :foot="__('app.patient.past_foot')" />
            <x-ui.stat :label="__('app.patient.cancelled_count')" :value="$cancelledCount" :foot="__('app.patient.cancelled_foot')" />
        </div>

        @if ($selected !== null)
            <div class="card">
                <div class="card-head">
                    <h2>{{ __('app.patient.visit_details') }}</h2>
                    <span class="badge badge-info">{{ $selected['date'] }} · <span class="num">{{ $selected['time'] }}</span></span>
                </div>
                <div class="card-body">
                    <div class="grid-2">
                        <dl class="record" style="grid-template-columns:96px 1fr;">
                            <dt>{{ __('app.booking.service') }}</dt>
                            <dd>{{ $selected['service'] }}</dd>
                            <dt>{{ __('app.desk.doctor') }}</dt>
                            <dd>{{ $selected['doctor'] }}</dd>
                            <dt>{{ __('app.desk.branch') }}</dt>
                            <dd>{{ $selected['branch'] }}</dd>
                        </dl>
                        <dl class="record" style="grid-template-columns:96px 1fr;">
                            <dt>{{ __('app.desk.reference') }}</dt>
                            <dd class="num">{{ $selected['reference'] }}</dd>
                            <dt>{{ __('app.patient.price') }}</dt>
                            <dd class="money">{{ $selected['price'] }}</dd>
                            <dt>{{ __('app.status') }}</dt>
                            <dd><x-ui.badge variant="ok">{{ __('app.appointment_status.'.$selected['status']) }}</x-ui.badge></dd>
                        </dl>
                    </div>

                    @if ($selected['cancellable'])
                        <div class="form-actions">
                            <button data-guard wire:target="cancel" class="btn btn-danger btn-sm" type="button" wire:click="cancel('{{ $selected['id'] }}')" wire:loading.attr="disabled">
                                {{ __('app.patient.cancel_visit') }}
                            </button>
                        </div>
                        <p class="muted small" style="margin-top:8px;">{{ __('app.patient.cancel_hint') }}</p>
                    @endif
                </div>
            </div>
        @endif

        <div class="stack">
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.patient.upcoming') }}</h2></div>

                    @if ($upcoming === [])
                        <x-ui.empty icon="○" :title="__('app.patient.no_upcoming')" :text="__('app.patient.no_upcoming_hint')">
                            <x-slot:action>
                                <a class="btn btn-primary btn-sm" href="{{ route('patient.book') }}">{{ __('app.patient.nav_book') }}</a>
                            </x-slot:action>
                        </x-ui.empty>
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead>
                                <tr>
                                    <th>{{ __('app.finance.day') }}</th>
                                    <th>{{ __('app.desk.time') }}</th>
                                    <th>{{ __('app.booking.service') }}</th>
                                    <th>{{ __('app.desk.doctor') }}</th>
                                    <th>{{ __('app.desk.branch') }}</th>
                                    <th>{{ __('app.desk.reference') }}</th>
                                    <th>{{ __('app.status') }}</th>
                                    <th class="cell-actions">{{ __('app.next_step') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($upcoming as $row)
                                    <tr wire:key="up-{{ $row['id'] }}">
                                        <td class="num nowrap">{{ $row['date'] }}</td>
                                        <td class="num nowrap">{{ $row['time'] }}</td>
                                        <td>{{ $row['service'] }}</td>
                                        <td>{{ $row['doctor'] }}</td>
                                        <td>{{ $row['branch'] }}</td>
                                        <td class="num nowrap">{{ $row['reference'] }}</td>
                                        <td>
                                            <x-ui.badge :variant="match ($row['status']) {
                                                'confirmed' => 'ok',
                                                'checked_in', 'in_progress' => 'warn',
                                                'completed' => 'neutral',
                                                default => 'info',
                                            }">{{ __('app.appointment_status.'.$row['status']) }}</x-ui.badge>
                                        </td>
                                        <td class="cell-actions">
                                            <button data-guard wire:target="select" class="btn btn-secondary btn-sm" type="button" wire:click="select('{{ $row['id'] }}')">{{ __('app.patient.details') }}</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @endif
                </div>

                <div class="card">
                    <div class="card-head"><h2>{{ __('app.patient.past') }}</h2></div>

                    @if ($past === [])
                        <div class="card-body"><p class="muted small">{{ __('app.patient.no_past') }}</p></div>
                    @else
                        <div class="table-wrap"><table class="table">
                            <thead>
                                <tr>
                                    <th>{{ __('app.finance.day') }}</th>
                                    <th>{{ __('app.desk.time') }}</th>
                                    <th>{{ __('app.booking.service') }}</th>
                                    <th>{{ __('app.desk.doctor') }}</th>
                                    <th>{{ __('app.desk.branch') }}</th>
                                    <th>{{ __('app.desk.reference') }}</th>
                                    <th>{{ __('app.status') }}</th>
                                    <th class="cell-actions">{{ __('app.next_step') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($past as $row)
                                    <tr wire:key="past-{{ $row['id'] }}">
                                        <td class="num nowrap">{{ $row['date'] }}</td>
                                        <td class="num nowrap">{{ $row['time'] }}</td>
                                        <td>{{ $row['service'] }}</td>
                                        <td>{{ $row['doctor'] }}</td>
                                        <td>{{ $row['branch'] }}</td>
                                        <td class="num nowrap">{{ $row['reference'] }}</td>
                                        <td><x-ui.badge variant="neutral">{{ __('app.appointment_status.'.$row['status']) }}</x-ui.badge></td>
                                        <td class="cell-actions">
                                            <button data-guard wire:target="select" class="btn btn-ghost btn-sm" type="button" wire:click="select('{{ $row['id'] }}')">{{ __('app.patient.details') }}</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                    @endif
                </div>
            </div>

            <div class="card" id="profile">
                <div class="card-head"><h2>{{ __('app.patient.nav_profile') }}</h2></div>
                <div class="card-body">
                    <div class="grid-2">
                        <dl class="record" style="grid-template-columns:96px 1fr;">
                            <dt>{{ __('app.patient.name') }}</dt>
                            <dd>{{ $patientName }}</dd>
                        </dl>
                        <dl class="record" style="grid-template-columns:96px 1fr;">
                            <dt>{{ __('app.patient.phone') }}</dt>
                            <dd class="num" dir="ltr">{{ $patientPhone }}</dd>
                        </dl>
                    </div>
                    <p class="muted small" style="margin-top:12px;">{{ __('app.patient.profile_hint') }}</p>
                </div>
            </div>
        </div>
    </x-shell>
</div>
