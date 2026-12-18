<div>
    <div class="card">
        <div class="row">
            <div>
                <h1>{{ __('app.desk.title') }}</h1>
                <p class="muted">{{ $day }} · {{ $timezone }}</p>
            </div>
        </div>

        @if ($notice)
            <p class="badge" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal)
            <p class="error" role="alert">{{ $refusal }}</p>
        @endif

        @unless ($gateOpen)
            <p class="error">{{ __('app.desk.gate_closed') }}</p>
        @endunless

        @if ($appointments === [])
            <p class="empty">{{ __('app.desk.empty') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.desk.time') }}</th>
                        <th>{{ __('app.desk.patient') }}</th>
                        <th>{{ __('app.desk.doctor') }}</th>
                        <th>{{ __('app.desk.branch') }}</th>
                        <th>{{ __('app.desk.reference') }}</th>
                        <th>{{ __('app.status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($appointments as $appointment)
                        <tr wire:key="appointment-{{ $appointment['id'] }}">
                            <td>{{ $appointment['time'] }}</td>
                            <td>{{ $appointment['patient_name'] }}</td>
                            <td>{{ $appointment['doctor_name'] }}</td>
                            <td>{{ $appointment['branch_name'] }}</td>
                            <td>{{ $appointment['reference'] }}</td>
                            <td><span class="badge">{{ __('app.appointment_status.'.$appointment['status']) }}</span></td>
                            <td class="actions">
                                @foreach ($appointment['actions'] as $action)
                                    <button
                                        type="button"
                                        class="{{ $action === 'no-show' ? 'secondary' : '' }}"
                                        wire:click="act('{{ $appointment['id'] }}', '{{ $action }}')"
                                        wire:loading.attr="disabled"
                                        wire:target="act"
                                    >{{ __('app.desk.action.'.$action) }}</button>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
