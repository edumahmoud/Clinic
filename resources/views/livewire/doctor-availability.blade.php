<div>
    <x-shell
        :provider="$provider"
        :heading="__('app.availability.title')"
        :sub="__('app.availability.hint')"
    >
        @if ($notice !== null)
            <p class="notice" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        @if ($offerings === [])
            <x-ui.empty
                icon="○"
                :title="__('app.availability.empty')"
                :text="__('app.availability.empty_hint')"
            >
                <x-slot:action>
                    <a class="btn btn-secondary btn-sm" href="{{ route('app.home') }}">{{ __('app.workspace') }}</a>
                </x-slot:action>
            </x-ui.empty>
        @endif

        @foreach ($offerings as $offering)
            <div class="card" wire:key="offering-{{ $offering['id'] }}">
                <div class="card-head">
                    <h2>{{ $offering['service'] }} · {{ $offering['branch'] }}</h2>
                </div>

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
                            @php($rule = $offering['week'][$day] ?? null)
                            <tr wire:key="offering-{{ $offering['id'] }}-day-{{ $day }}">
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

                <div class="card-body">
                    <p class="muted small">
                        {{ __('app.availability.days_off', ['count' => \App\Support\Display::number(count($offering['leaves']))]) }}
                        @if ($offering['limit'] !== null)
                            · {{ __('app.availability.daily_limit', ['count' => \App\Support\Display::number($offering['limit'])]) }}
                        @endif
                    </p>

                    <div class="form-actions">
                        <a class="btn btn-secondary" href="{{ route('schedule', \App\Support\OfferingAddress::parts($provider, (string) $offering['id']) ?? ['provider' => \App\Support\ProviderSlug::of($provider), 'doctor' => '', 'service' => '', 'branch' => '']) }}">
                            {{ __('app.availability.view_hours') }}
                        </a>
                        <span class="muted small">{{ __('app.schedule.managed_by_admin') }}</span>
                    </div>
                </div>
            </div>
        @endforeach

        @if ($offerings !== [])
            <div class="card">
                <div class="card-head"><h2>{{ __('app.availability.apology') }}</h2></div>

                <div class="card-body">
                    <p class="muted small">{{ __('app.availability.apology_hint') }}</p>

                    <div class="inline-form" style="margin-top: var(--s4);">
                        <div class="field @error('apologyFrom') has-error @enderror">
                            <label for="apologyFrom">{{ __('app.availability.from') }}</label>
                            <input id="apologyFrom" type="text" dir="ltr" maxlength="10" placeholder="YYYY-MM-DD" wire:model="apologyFrom">
                            @error('apologyFrom') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="field @error('apologyTo') has-error @enderror">
                            <label for="apologyTo">{{ __('app.availability.to') }}</label>
                            <input id="apologyTo" type="text" dir="ltr" maxlength="10" placeholder="YYYY-MM-DD" wire:model="apologyTo">
                            @error('apologyTo') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="field @error('apologyReason') has-error @enderror">
                            <label for="apologyReason">{{ __('app.schedule.reason') }}</label>
                            <input id="apologyReason" type="text" wire:model="apologyReason">
                            @error('apologyReason') <span class="error">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    @if ($confirmingApology)
                        <div class="gate" role="alertdialog">
                            <div>
                                <p>{{ __('app.availability.apology_confirm') }}</p>
                                <div class="row">
                                    <button type="button" class="btn btn-primary" wire:click="confirmApology">{{ __('app.schedule.preview.confirm') }}</button>
                                    <button type="button" class="btn btn-secondary" wire:click="cancelApology">{{ __('app.admin.cancel') }}</button>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="form-actions" style="margin-top: var(--s4);">
                            @foreach ($offerings as $offering)
                                <button type="button"
                                    class="btn btn-secondary btn-sm"
                                    wire:key="apology-start-{{ $offering['id'] }}"
                                    wire:click="askApology('{{ $offering['id'] }}')"
                                >{{ __('app.availability.apology_for', ['service' => $offering['service']]) }}</button>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </x-shell>
</div>
