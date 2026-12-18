<div>
    <div class="card">
        <h1>{{ __('app.workspace') }}</h1>
        <p class="muted">{{ __('app.workspace_hint') }}</p>

        @if ($entries === [])
            <p class="empty">{{ __('app.no_workspace') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.provider') }}</th>
                        <th>{{ __('app.branch') }}</th>
                        <th>{{ __('app.role') }}</th>
                        <th>{{ __('app.status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr wire:key="entry-{{ $entry['membership_id'] }}-{{ $entry['branch_id'] ?? 'all' }}">
                            <td>{{ $entry['provider_name'] }}</td>
                            <td>{{ $entry['branch_name'] ?? __('app.all_branches') }}</td>
                            <td>
                                @foreach ($entry['roles'] as $role)
                                    <span class="badge">{{ __('app.roles.'.$role) }}</span>
                                @endforeach
                            </td>
                            <td>
                                <span class="badge">{{ __('app.statuses.'.$entry['membership_status']) }}</span>
                            </td>
                            <td class="row">
                                @if (in_array('operations', $entry['capabilities'], true) || in_array('provider_supervisor', $entry['roles'], true))
                                    <a href="{{ route('desk', ['provider' => $entry['provider_id'], 'branch' => $entry['branch_id']]) }}">
                                        {{ __('app.open_desk') }}
                                    </a>
                                @endif
                                @if (in_array('doctor', $entry['roles'], true))
                                    <a href="{{ route('doctor.panel', ['provider' => $entry['provider_id']]) }}">
                                        {{ __('app.doctor.title') }}
                                    </a>
                                @endif
                                @if (in_array('provider_supervisor', $entry['roles'], true))
                                    <a href="{{ route('admin', ['provider' => $entry['provider_id']]) }}">
                                        {{ __('app.admin.title') }}
                                    </a>
                                @endif
                                @if (in_array('reports', $entry['capabilities'], true) || in_array('finance', $entry['capabilities'], true) || in_array('provider_supervisor', $entry['roles'], true))
                                    <a href="{{ route('finance', ['provider' => $entry['provider_id'], 'branch' => $entry['branch_id']]) }}">
                                        {{ __('app.finance.title') }}
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</div>
