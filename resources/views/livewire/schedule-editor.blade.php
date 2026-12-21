<div>
    <x-shell
        :provider="$provider"
        :heading="__('app.schedule.title')"
        :sub="__('app.schedule.version_label').' '.($version ?? '—').' · '.\App\Support\ShellContext::timezoneLabel($timezone)"
    >
        @if ($notice !== null)
            <p class="notice" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        <div class="card">
            <div class="card-head"><h2>{{ __('app.schedule.current') }}</h2></div>
            <div class="card-body">
                <p class="muted small" data-visit-minutes>
                    {{ __('app.schedule.visit_minutes', ['minutes' => $visitMinutes]) }}
                    — {{ __('app.schedule.visit_source.'.$visitSource) }}
                </p>
            </div>

            @php
                $byDay = [];
                foreach ($current as $rule) {
                    $byDay[(int) $rule['weekday']] = $rule;
                }
            @endphp

            <div class="table-wrap"><table class="table">
                <thead>
                    <tr>
                        <th>{{ __('app.schedule.weekday') }}</th>
                        <th>{{ __('app.schedule.from') }}</th>
                        <th>{{ __('app.schedule.to') }}</th>
                        <th>{{ __('app.schedule.break') }}</th>
                        <th>{{ __('app.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @for ($day = 0; $day < 7; $day++)
                        @php($rule = $byDay[$day] ?? null)
                        <tr wire:key="current-day-{{ $day }}">
                            <td>{{ __('app.schedule.weekdays.'.$day) }}</td>
                            <td class="num">{{ $rule['start'] ?? '—' }}</td>
                            <td class="num">{{ $rule['end'] ?? '—' }}</td>
                            <td class="num">
                                @if (($rule['break_start'] ?? null) !== null)
                                    <span dir="ltr">{{ $rule['break_start'] }} – {{ $rule['break_end'] }}</span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <x-ui.badge :variant="$rule === null ? 'neutral' : 'ok'">
                                    {{ $rule === null ? __('app.schedule.closed') : __('app.statuses.active') }}
                                </x-ui.badge>
                            </td>
                        </tr>
                    @endfor
                </tbody>
            </table></div>
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('app.schedule.publish') }}</h2></div>
            @if (! $canEdit)
                <div class="card-body">
                    <p class="muted small">{{ __('app.schedule.managed_by_admin') }}</p>
                </div>
            @else
            <form class="card-body" wire:submit="publish" novalidate>
                <p class="muted small">{{ __('app.schedule.publish_hint') }}</p>

                <p class="small" data-week-state>
                    @if ($hasPublished)
                        {{ __('app.schedule.edit_note') }}
                        @if ($changedDays === [])
                            <strong class="muted">{{ __('app.schedule.no_changes') }}</strong>
                        @else
                            <strong>{{ __('app.schedule.changed_days', ['days' => implode('، ', $changedDays)]) }}</strong>
                        @endif
                    @else
                        {{ __('app.schedule.first_week') }}
                    @endif
                </p>

                <div class="field" style="margin-top: var(--s4);">
                    <label for="timezone">{{ __('app.admin.timezone') }}</label>
                    <input id="timezone" type="text" dir="ltr" wire:model="timezone">
                    @error('timezone') <span class="error">{{ $message }}</span> @enderror
                </div>

                <div style="margin-top: var(--s5);">
                    <div class="week-head">
                        <span>{{ __('app.schedule.day') }}</span>
                        <span>{{ __('app.schedule.from') }}</span>
                        <span>{{ __('app.schedule.to') }}</span>
                        <span>{{ __('app.schedule.break_from') }} / {{ __('app.schedule.break_to') }}</span>
                        <span>{{ __('app.schedule.visit_length') }}</span>
                        <span>{{ __('app.schedule.open_day') }}</span>
                    </div>

                    @foreach ($rules as $weekday => $rule)
                        <div class="day-row" wire:key="rule-row-{{ $weekday }}">
                            <span class="day-name">{{ __('app.schedule.weekdays.'.$weekday) }}</span>
                            <div class="field">
                                <input type="text" dir="ltr" maxlength="5" placeholder="HH:MM" wire:model="rules.{{ $weekday }}.start">
                            </div>
                            <div class="field">
                                <input type="text" dir="ltr" maxlength="5" placeholder="HH:MM" wire:model="rules.{{ $weekday }}.end">
                            </div>
                            <div class="row">
                                <div class="field">
                                    <input type="text" dir="ltr" maxlength="5" placeholder="HH:MM" wire:model="rules.{{ $weekday }}.break_start">
                                </div>
                                <div class="field">
                                    <input type="text" dir="ltr" maxlength="5" placeholder="HH:MM" wire:model="rules.{{ $weekday }}.break_end">
                                </div>
                            </div>
                            <div class="field">
                                <input type="number" min="5" max="240" dir="ltr"
                                       placeholder="{{ $lengths[$weekday]['minutes'] ?? '' }}"
                                       wire:model="rules.{{ $weekday }}.duration"
                                       aria-label="{{ __('app.schedule.visit_length') }}">
                                @if (isset($lengths[$weekday]))
                                    {{-- The number in force, and the number that decided it: an
                                         empty field is not a mystery, it is a length said out loud. --}}
                                    <small class="muted">
                                        {{ __('app.schedule.length_now', ['minutes' => \App\Support\Display::number($lengths[$weekday]['minutes'])]) }}
                                        — {{ __('app.schedule.length_from.'.$lengths[$weekday]['source']) }}
                                    </small>
                                @endif
                            </div>
                            <label class="row small">
                                <input type="checkbox" wire:model="rules.{{ $weekday }}.open">
                                {{ __('app.schedule.open_day') }}
                            </label>
                        </div>
                    @endforeach
                </div>

                @if ($siblings !== [])
                    <div style="margin-top: var(--s5);">
                        <label class="row small">
                            <input type="checkbox" wire:model.live="applyToAll">
                            {{ __('app.schedule.apply_to_all') }}
                        </label>
                        <p class="muted small">{{ __('app.schedule.apply_to_all_hint') }}</p>

                        @if ($applyToAll)
                            <ul class="small">
                                @foreach ($siblings as $sibling)
                                    <li wire:key="sibling-{{ $sibling['id'] }}">
                                        {{ $sibling['service'] }} — {{ $sibling['price'] }}
                                        @if ($sibling['published'])
                                            <span class="muted">({{ __('app.schedule.apply_skipped') }})</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                @php($openDays = count(array_filter($rules, static fn (array $rule): bool => $rule['open'] === true)))
                <p class="muted small" data-week-result>
                    {{ __('app.schedule.replace_note', ['open' => $openDays, 'closed' => 7 - $openDays]) }}
                </p>

                <div class="form-actions">
                    @if ($confirmingPublish)
                        <div class="gate" role="alertdialog">
                            <div>
                                <p>{{ __('app.schedule.preview.title') }}</p>
                                <ul class="small">
                                    @foreach ($preview as $row)
                                        <li>{{ $row['day'] }} — {{ __('app.schedule.preview.visits', ['count' => $row['count']]) }}
                                            @if ($row['over_limit']) <strong>({{ __('app.schedule.preview.over_limit') }})</strong> @endif
                                        </li>
                                    @endforeach
                                </ul>
                                @if ($applyToAll && $siblings !== [])
                                    <p class="small">{{ __('app.schedule.apply_to_all_confirm') }}</p>
                                    <ul class="small">
                                        @foreach ($siblings as $sibling)
                                            <li>{{ $sibling['service'] }} — {{ $sibling['price'] }}
                                                @if ($sibling['published'])
                                                    <span class="muted">({{ __('app.schedule.apply_skipped') }})</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                <div class="row">
                                    <button type="submit" class="btn btn-primary" data-guard wire:target="publish">{{ __('app.schedule.preview.confirm') }}</button>
                                    <button type="button" class="btn btn-secondary" wire:click="cancelPublish">{{ __('app.admin.cancel') }}</button>
                                </div>
                            </div>
                        </div>
                    @else
                        <button data-guard wire:target="askPublish" class="btn btn-primary" type="button" wire:click="askPublish" wire:loading.attr="disabled">{{ __('app.schedule.publish') }}</button>
                    @endif
                </div>
            </form>
            @endif
        </div>

        <div class="card">
            <div class="card-head"><h2>{{ __('app.schedule.leaves') }}</h2></div>

            @if ($leaves === [])
                <div class="card-body"><p class="muted small">{{ __('app.schedule.no_leaves') }}</p></div>
            @else
                <div class="table-wrap"><table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.schedule.from') }}</th>
                            <th>{{ __('app.schedule.to') }}</th>
                            <th>{{ __('app.schedule.reason') }}</th>
                            <th class="cell-actions">{{ __('app.next_step') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leaves as $leave)
                            <tr wire:key="leave-{{ $leave['id'] }}">
                                <td class="num nowrap">{{ $leave['from'] }}</td>
                                <td class="num nowrap">{{ $leave['to'] }}</td>
                                <td>{{ $leave['reason'] ?? '—' }}</td>
                                <td class="cell-actions">
                                    @if ($canEdit)
                                        <button data-guard wire:target="publish"
                                            type="button"
                                            class="btn btn-danger btn-sm"
                                            wire:click="deleteLeave('{{ $leave['id'] }}')"
                                            wire:loading.attr="disabled"
                                        >{{ __('app.schedule.delete_leave') }}</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif

            @if (! $canEdit)
                <div class="card-body">
                    <p class="muted small">{{ __('app.schedule.managed_by_admin') }}</p>
                </div>
            @else
            <form class="card-body" wire:submit="addLeave" novalidate>
                <div class="inline-form">
                    <div class="field @error('leaveDate') has-error @enderror">
                        <label for="leaveDate">{{ __('app.schedule.day') }}</label>
                        <input id="leaveDate" type="text" dir="ltr" maxlength="10" placeholder="YYYY-MM-DD" wire:model="leaveDate">
                        @error('leaveDate') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('leaveReason') has-error @enderror">
                        <label for="leaveReason">{{ __('app.schedule.reason') }}</label>
                        <input id="leaveReason" type="text" wire:model="leaveReason">
                        @error('leaveReason') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <button data-guard wire:target="addLeave" class="btn btn-secondary btn-sm" type="submit" wire:loading.attr="disabled">{{ __('app.schedule.add_leave') }}</button>
                </div>
            </form>
            @endif
        </div>
    </x-shell>
</div>
