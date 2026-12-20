<div>
    <x-shell
        :provider="$provider"
        :heading="__('app.doctor.title')"
        :sub="__('app.doctor.hint')"
    >
        @php
            // The list holds four states only, so these three buckets add up to it exactly.
            $counts = ['waiting' => 0, 'in_progress' => 0, 'completed' => 0];
            foreach ($appointments as $row) {
                if ($row['status'] === 'checked_in' || $row['status'] === 'confirmed') { $counts['waiting']++; }
                if ($row['status'] === 'in_progress') { $counts['in_progress']++; }
                if ($row['status'] === 'completed') { $counts['completed']++; }
            }
            $counts['total'] = count($appointments);
        @endphp

        @if ($appointments !== [])
            <div class="stats">
                <x-ui.stat :label="__('app.doctor.upcoming')" :value="\App\Support\Display::number($counts['total'])" :foot="__('app.doctor.hint')" />
                <x-ui.stat :label="__('app.today.waiting')" :value="\App\Support\Display::number($counts['waiting'])" :foot="__('app.desk.step.check-in')" />
                <x-ui.stat :label="__('app.appointment_status.in_progress')" :value="\App\Support\Display::number($counts['in_progress'])" :foot="__('app.desk.step.record')" />
                <x-ui.stat :label="__('app.today.done')" :value="\App\Support\Display::number($counts['completed'])" :foot="__('app.desk.step.complete')" />
            </div>
        @endif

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
                                <td>
                                    {{ $appointment['patient_name'] }}
                                    @if (($appointment['no_shows'] ?? 0) > 0)
                                        <span class="chip">{{ __('app.patient.no_shows', ['count' => $appointment['no_shows']]) }}</span>
                                    @endif
                                    @if (($appointment['service_name'] ?? null) !== null)
                                        <small class="muted">{{ $appointment['service_name'] }}@if (($appointment['category_name'] ?? null) !== null) · {{ $appointment['category_name'] }}@endif</small>
                                    @endif
                                </td>
                                <td>{{ $appointment['branch_name'] }}</td>
                                <td class="num nowrap"><span class="code">{{ $appointment['reference'] }}</span></td>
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
                                    <a class="btn btn-secondary btn-sm" href="{{ route('doctor.plan', ['provider' => $provider, 'patient' => $appointment['patient_id']]) }}">{{ __('app.plan.open_for') }}</a>
                                    @if ($appointment['status'] === 'completed')
                                        <a class="btn btn-secondary btn-sm" href="{{ route('doctor.record', ['provider' => $provider, 'appointment' => $appointment['id']]) }}">{{ __('app.doctor.next_view') }}</a>
                                    @elseif ($appointment['status'] === 'in_progress')
                                        <a class="btn btn-primary btn-sm" href="{{ route('doctor.record', ['provider' => $provider, 'appointment' => $appointment['id']]) }}">{{ __('app.doctor.next_record') }}</a>
                                    @elseif ($appointment['status'] === 'checked_in')
                                        <span class="muted small">{{ __('app.doctor.next_start') }}</span>
                                    @elseif ($appointment['status'] === 'confirmed')
                                        <span class="muted small">{{ __('app.doctor.next_checkin') }}</span>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </x-shell>
</div>
