<div>
    <x-shell
        :heading="__('app.workspace')"
        :sub="__('app.workspace_hint')"
    >
        <x-slot:actions>
            @if ($deskRoute !== null)
                <a class="btn btn-primary" href="{{ $deskRoute }}">{{ __('app.open_desk') }}</a>
            @endif
        </x-slot:actions>

        @if ($cards === [])
            <div class="card">
                <x-ui.empty
                    icon="!"
                    :title="__('app.no_workspace')"
                    :text="__('app.auth.need_account')"
                />
            </div>
        @else
            <div class="stats">
                <x-ui.stat :label="__('app.today.appointments')" :value="\App\Support\Display::number($stats['today'])" :foot="__('app.today.appointments_foot')" />
                <x-ui.stat :label="__('app.today.waiting')" :value="\App\Support\Display::number($stats['waiting'])" :foot="__('app.today.waiting_foot')" />
                <x-ui.stat :label="__('app.today.notes')" :value="\App\Support\Display::number($stats['notes'])" :foot="__('app.today.notes_foot')" />
                <x-ui.stat :label="__('app.today.done')" :value="\App\Support\Display::number($stats['done'])" :foot="__('app.today.done_foot')" />
            </div>

            <div class="split">
                <div class="stack">
                    @foreach ($cards as $card)
                        <article class="card workspace-card" wire:key="card-{{ $card['key'] }}">
                            <div class="top">
                                <span class="mark">{{ mb_substr($card['provider_name'], 0, 1) }}</span>
                                <div>
                                    <h2>{{ $card['provider_name'] }}</h2>
                                    <p class="meta">
                                        {{ $card['branch_name'] ?? __('app.all_branches') }}
                                        @if ($card['place'] !== null) · {{ $card['place'] }} @endif
                                    </p>
                                </div>
                                <span style="margin-inline-start:auto;">
                                    <x-ui.badge :variant="$card['status'] === 'active' ? 'ok' : 'warn'">
                                        {{ __('app.statuses.'.$card['status']) }}
                                    </x-ui.badge>
                                </span>
                            </div>

                            <div class="row wrap">
                                @foreach ($card['roles'] as $role)
                                    <span class="chip">{{ __('app.roles.'.$role) }}</span>
                                @endforeach
                            </div>

                            <div class="row wrap">
                                @if (in_array('operations', $card['capabilities'], true) || in_array('provider_supervisor', $card['roles'], true))
                                    <a class="btn btn-primary btn-sm" href="{{ $card['desk_route'] }}">{{ __('app.open_desk') }}</a>
                                @endif
                                @if (in_array('provider_supervisor', $card['roles'], true))
                                    <a class="btn btn-secondary btn-sm" href="{{ $card['admin_route'] }}">{{ __('app.admin.title') }}</a>
                                @endif
                                @if (in_array('doctor', $card['roles'], true))
                                    <a class="btn btn-secondary btn-sm" href="{{ $card['doctor_route'] }}">{{ __('app.doctor.title') }}</a>
                                @endif
                                @if (in_array('reports', $card['capabilities'], true) || in_array('finance', $card['capabilities'], true) || in_array('provider_supervisor', $card['roles'], true))
                                    <a class="btn btn-secondary btn-sm" href="{{ $card['finance_route'] }}">{{ __('app.finance.title') }}</a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                <aside class="stack">
                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.next_steps.title') }}</h2></div>
                        <div class="card-body">
                            @if ($nextSteps === [])
                                <p class="muted small">{{ __('app.next_steps.done') }}</p>
                            @else
                                <div class="next-list">
                                    @foreach ($nextSteps as $step)
                                        <div class="next-item">
                                            <span class="n">{{ \App\Support\Display::number($loop->iteration) }}</span>
                                            <div>
                                                <p>{{ $step['title'] }}</p>
                                                <small>{{ $step['note'] }}</small>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            <div style="margin-top: var(--s4);">
                                <a class="btn btn-ghost btn-sm" href="{{ $cards[0]['admin_route'] }}">{{ __('app.next_steps.open_admin') }} ←</a>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.desk.progress') }}</h2></div>
                        <div class="card-body">
                            <div class="steps">
                                <div class="step"><span class="bullet">١</span><div><p class="label">{{ __('app.desk.step.check-in') }}</p></div></div>
                                <div class="step"><span class="bullet">٢</span><div><p class="label">{{ __('app.desk.step.start') }}</p></div></div>
                                <div class="step"><span class="bullet">٣</span><div><p class="label">{{ __('app.desk.step.record') }}</p><p class="note">{{ __('app.desk.waiting_record_reason') }}</p></div></div>
                                <div class="step"><span class="bullet">٤</span><div><p class="label">{{ __('app.desk.step.complete') }}</p></div></div>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2>{{ __('app.today.latest') }}</h2>
                </div>

                @if ($latest === [])
                    <div class="card-body">
                        <p class="muted small">{{ __('app.today.latest_empty') }}</p>
                    </div>
                @else
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('app.desk.time') }}</th>
                                <th>{{ __('app.today.event') }}</th>
                                <th>{{ __('app.desk.branch') }}</th>
                                <th>{{ __('app.today.by') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($latest as $row)
                                <tr wire:key="latest-{{ $loop->index }}">
                                    <td class="num nowrap">{{ $row['time'] }}</td>
                                    <td>
                                        {{ __('app.appointment_status.'.$row['status']) }}
                                        @if ($row['patient'] !== null)
                                            — {{ $row['patient'] }}
                                        @endif
                                    </td>
                                    <td>{{ $row['branch'] ?? '—' }}</td>
                                    <td>{{ $row['actor'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endif
    </x-shell>
</div>
<div>
    <x-shell
        :heading="__('app.workspace')"
        :sub="__('app.workspace_hint')"
    >
        <x-slot:actions>
            @if ($deskRoute !== null)
                <a class="btn btn-primary" href="{{ $deskRoute }}">{{ __('app.open_desk') }}</a>
            @endif
        </x-slot:actions>

        @if ($cards === [])
            <div class="card">
                <x-ui.empty
                    icon="!"
                    :title="__('app.no_workspace')"
                    :text="__('app.auth.need_account')"
                />
            </div>
        @else
            <div class="stats">
                <x-ui.stat :label="__('app.today.appointments')" :value="\App\Support\Display::number($stats['today'])" :foot="__('app.today.appointments_foot')" />
                <x-ui.stat :label="__('app.today.waiting')" :value="\App\Support\Display::number($stats['waiting'])" :foot="__('app.today.waiting_foot')" />
                <x-ui.stat :label="__('app.today.notes')" :value="\App\Support\Display::number($stats['notes'])" :foot="__('app.today.notes_foot')" />
                <x-ui.stat :label="__('app.today.done')" :value="\App\Support\Display::number($stats['done'])" :foot="__('app.today.done_foot')" />
            </div>

            <div class="split">
                <div class="stack">
                    @foreach ($cards as $card)
                        <article class="card workspace-card" wire:key="card-{{ $card['key'] }}">
                            <div class="top">
                                <span class="mark">{{ mb_substr($card['provider_name'], 0, 1) }}</span>
                                <div>
                                    <h2>{{ $card['provider_name'] }}</h2>
                                    <p class="meta">
                                        {{ $card['branch_name'] ?? __('app.all_branches') }}
                                        @if ($card['place'] !== null) · {{ $card['place'] }} @endif
                                    </p>
                                </div>
                                <span style="margin-inline-start:auto;">
                                    <x-ui.badge :variant="$card['status'] === 'active' ? 'ok' : 'warn'">
                                        {{ __('app.statuses.'.$card['status']) }}
                                    </x-ui.badge>
                                </span>
                            </div>

                            <div class="row wrap">
                                @foreach ($card['roles'] as $role)
                                    <span class="chip">{{ __('app.roles.'.$role) }}</span>
                                @endforeach
                            </div>

                            <div class="row wrap">
                                @if (in_array('operations', $card['capabilities'], true) || in_array('provider_supervisor', $card['roles'], true))
                                    <a class="btn btn-primary btn-sm" href="{{ $card['desk_route'] }}">{{ __('app.open_desk') }}</a>
                                @endif
                                @if (in_array('provider_supervisor', $card['roles'], true))
                                    <a class="btn btn-secondary btn-sm" href="{{ $card['admin_route'] }}">{{ __('app.admin.title') }}</a>
                                @endif
                                @if (in_array('doctor', $card['roles'], true))
                                    <a class="btn btn-secondary btn-sm" href="{{ $card['doctor_route'] }}">{{ __('app.doctor.title') }}</a>
                                @endif
                                @if (in_array('reports', $card['capabilities'], true) || in_array('finance', $card['capabilities'], true) || in_array('provider_supervisor', $card['roles'], true))
                                    <a class="btn btn-secondary btn-sm" href="{{ $card['finance_route'] }}">{{ __('app.finance.title') }}</a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                <aside class="stack">
                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.next_steps.title') }}</h2></div>
                        <div class="card-body">
                            @if ($nextSteps === [])
                                <p class="muted small">{{ __('app.next_steps.done') }}</p>
                            @else
                                <div class="next-list">
                                    @foreach ($nextSteps as $step)
                                        <div class="next-item">
                                            <span class="n">{{ \App\Support\Display::number($loop->iteration) }}</span>
                                            <div>
                                                <p>{{ $step['title'] }}</p>
                                                <small>{{ $step['note'] }}</small>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            <div style="margin-top: var(--s4);">
                                <a class="btn btn-ghost btn-sm" href="{{ $cards[0]['admin_route'] }}">{{ __('app.next_steps.open_admin') }} ←</a>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.desk.progress') }}</h2></div>
                        <div class="card-body">
                            <div class="steps">
                                <div class="step"><span class="bullet">١</span><div><p class="label">{{ __('app.desk.step.check-in') }}</p></div></div>
                                <div class="step"><span class="bullet">٢</span><div><p class="label">{{ __('app.desk.step.start') }}</p></div></div>
                                <div class="step"><span class="bullet">٣</span><div><p class="label">{{ __('app.desk.step.record') }}</p><p class="note">{{ __('app.desk.waiting_record_reason') }}</p></div></div>
                                <div class="step"><span class="bullet">٤</span><div><p class="label">{{ __('app.desk.step.complete') }}</p></div></div>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2>{{ __('app.today.latest') }}</h2>
                </div>

                @if ($latest === [])
                    <div class="card-body">
                        <p class="muted small">{{ __('app.today.latest_empty') }}</p>
                    </div>
                @else
                    <table class="table">
                        <thead>
                            <tr>
                                <th>{{ __('app.desk.time') }}</th>
                                <th>{{ __('app.today.event') }}</th>
                                <th>{{ __('app.desk.branch') }}</th>
                                <th>{{ __('app.today.by') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($latest as $row)
                                <tr wire:key="latest-{{ $loop->index }}">
                                    <td class="num nowrap">{{ $row['time'] }}</td>
                                    <td>
                                        {{ __('app.appointment_status.'.$row['status']) }}
                                        @if ($row['patient'] !== null)
                                            — {{ $row['patient'] }}
                                        @endif
                                    </td>
                                    <td>{{ $row['branch'] ?? '—' }}</td>
                                    <td>{{ $row['actor'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endif
    </x-shell>
</div>
