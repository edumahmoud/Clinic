<div>
    <x-shell
        :provider="$provider"
        :heading="__('app.doctor.title')"
        :sub="__('app.doctor.hint')"
    >
        <div class="card">
            @if ($appointments === [])
                <x-ui.empty
                    icon="○"
                    :title="__('app.doctor.empty')"
                    :text="__('app.doctor.hint')"
                >
                    <x-slot:action>
                        <a class="btn btn-secondary btn-sm" href="{{ route('app.home') }}">{{ __('app.workspace') }}</a>
                    </x-slot:action>
                </x-ui.empty>
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.finance.day') }}</th>
                            <th>{{ __('app.desk.time') }}</th>
                            <th>{{ __('app.desk.patient') }}</th>
                            <th>{{ __('app.desk.branch') }}</th>
                            <th>{{ __('app.desk.reference') }}</th>
                            <th>{{ __('app.status') }}</th>
                            <th class="cell-actions">{{ __('app.next_step') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($appointments as $appointment)
                            <tr wire:key="doctor-appointment-{{ $appointment['id'] }}">
                                <td class="num nowrap">{{ $appointment['date'] }}</td>
                                <td class="num nowrap">{{ $appointment['time'] }}</td>
                                <td>{{ $appointment['patient_name'] }}</td>
                                <td>{{ $appointment['branch_name'] }}</td>
                                <td class="num nowrap">{{ $appointment['reference'] }}</td>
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
                                <td class="cell-actions">
                                    <a class="btn btn-secondary btn-sm" href="{{ route('doctor.record', ['provider' => $provider, 'appointment' => $appointment['id']]) }}">
                                        {{ __('app.doctor.open_record') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </x-shell>
</div>
