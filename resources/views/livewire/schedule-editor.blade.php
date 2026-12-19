<div>
    <div class="card">
        <h1>{{ __('app.schedule.title') }}</h1>
        <p class="muted">
            {{ __('app.schedule.version') }}: {{ $version ?? '—' }} · {{ $timezone }}
        </p>

        @if ($notice)
            <p class="badge" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal)
            <p class="error" role="alert">{{ $refusal }}</p>
        @endif

        @if ($current !== [])
            <h2>{{ __('app.schedule.current') }}</h2>
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.schedule.weekday') }}</th>
                        <th>{{ __('app.schedule.from') }}</th>
                        <th>{{ __('app.schedule.to') }}</th>
                        <th>{{ __('app.schedule.break') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($current as $rule)
                        <tr wire:key="current-{{ $rule['weekday'] }}">
                            <td>{{ $weekdays[$rule['weekday']] ?? $rule['weekday'] }}</td>
                            <td>{{ $rule['start'] }}</td>
                            <td>{{ $rule['end'] }}</td>
                            <td>
                                @if ($rule['break_start'])
                                    <span dir="ltr">{{ $rule['break_start'] }} – {{ $rule['break_end'] }}</span>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card">
        <h2>{{ __('app.schedule.publish') }}</h2>
        <p class="muted">{{ __('app.schedule.publish_hint') }}</p>

        <form wire:submit="publish" novalidate>
            <label for="timezone">{{ __('app.admin.timezone') }}</label>
            <input id="timezone" type="text" wire:model="timezone">
            @error('timezone') <span class="error">{{ $message }}</span> @enderror

            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.schedule.day') }}</th>
                        <th>{{ __('app.schedule.from') }}</th>
                        <th>{{ __('app.schedule.to') }}</th>
                        <th>{{ __('app.schedule.break_from') }}</th>
                        <th>{{ __('app.schedule.break_to') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rules as $weekday => $rule)
                        <tr wire:key="rule-{{ $weekday }}">
                            <td>
                                <label>
                                    <input type="checkbox" wire:model="rules.{{ $weekday }}.open">
                                    {{ $weekdays[$weekday] ?? $weekday }}
                                </label>
                            </td>
                            <td><input type="text" dir="ltr" inputmode="numeric" maxlength="5" placeholder="HH:MM" class="time" wire:model="rules.{{ $weekday }}.start"></td>
                            <td><input type="text" dir="ltr" inputmode="numeric" maxlength="5" placeholder="HH:MM" class="time" wire:model="rules.{{ $weekday }}.end"></td>
                            <td><input type="text" dir="ltr" inputmode="numeric" maxlength="5" placeholder="HH:MM" class="time" wire:model="rules.{{ $weekday }}.break_start"></td>
                            <td><input type="text" dir="ltr" inputmode="numeric" maxlength="5" placeholder="HH:MM" class="time" wire:model="rules.{{ $weekday }}.break_end"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            @error('rules.*.start') <span class="error">{{ $message }}</span> @enderror
            @error('rules.*.end') <span class="error">{{ $message }}</span> @enderror

            <button type="submit" wire:loading.attr="disabled">{{ __('app.schedule.publish') }}</button>
        </form>
    </div>

    <div class="card">
        <h2>{{ __('app.schedule.leaves') }}</h2>

        @if ($leaves === [])
            <p class="empty">{{ __('app.schedule.no_leaves') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.schedule.from') }}</th>
                        <th>{{ __('app.schedule.to') }}</th>
                        <th>{{ __('app.schedule.reason') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($leaves as $leave)
                        <tr wire:key="leave-{{ $leave['id'] }}">
                            <td dir="ltr">{{ \Carbon\CarbonImmutable::parse((string) $leave['starts_at'], 'UTC')->setTimezone($timezone)->format('Y-m-d') }}</td>
                            <td dir="ltr">{{ \Carbon\CarbonImmutable::parse((string) $leave['ends_at'], 'UTC')->setTimezone($timezone)->format('Y-m-d') }}</td>
                            <td>{{ $leave['reason'] ?? '—' }}</td>
                            <td>
                                <button type="button" class="secondary" wire:click="deleteLeave('{{ $leave['id'] }}')">
                                    {{ __('app.schedule.delete_leave') }}
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>{{ __('app.schedule.add_leave') }}</h2>
        <form wire:submit="addLeave" novalidate>
            <div class="row">
                <div>
                    <label for="leaveDate">{{ __('app.schedule.day') }}</label>
                    <input id="leaveDate" type="text" dir="ltr" maxlength="10" placeholder="YYYY-MM-DD" wire:model="leaveDate">
                    @error('leaveDate') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="leaveReason">{{ __('app.schedule.reason') }}</label>
                    <input id="leaveReason" type="text" wire:model="leaveReason">
                    @error('leaveReason') <span class="error">{{ $message }}</span> @enderror
                </div>
            </div>
            <button type="submit" wire:loading.attr="disabled">{{ __('app.schedule.add_leave') }}</button>
        </form>
    </div>
</div>
