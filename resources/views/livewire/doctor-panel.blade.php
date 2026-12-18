<div>
    <div class="card">
        <h1>{{ __('app.doctor.title') }}</h1>
        <p class="muted">{{ __('app.doctor.hint') }}</p>

        @if ($appointments === [])
            <p class="empty">{{ __('app.doctor.empty') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.desk.time') }}</th>
                        <th>{{ __('app.desk.patient') }}</th>
                        <th>{{ __('app.desk.branch') }}</th>
                        <th>{{ __('app.desk.reference') }}</th>
                        <th>{{ __('app.status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($appointments as $appointment)
                        <tr wire:key="doctor-appointment-{{ $appointment['id'] }}">
                            <td>{{ $appointment['date'] }} · {{ $appointment['time'] }}</td>
                            <td>{{ $appointment['patient_name'] }}</td>
                            <td>{{ $appointment['branch_name'] }}</td>
                            <td>{{ $appointment['reference'] }}</td>
                            <td><span class="badge">{{ __('app.appointment_status.'.$appointment['status']) }}</span></td>
                            <td>
                                <a href="{{ route('doctor.record', ['provider' => $provider, 'appointment' => $appointment['id']]) }}">
                                    {{ __('app.doctor.open_record') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
