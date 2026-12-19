<div>
    <x-shell
        :heading="__('app.workspace')"
        :sub="__('app.workspace_hint')"
        :nav="['workspace']"
    >
        @if ($entries === [])
            <div class="card">
                <x-ui.empty
                    icon="!"
                    :title="__('app.no_workspace')"
                    :text="__('app.auth.need_account')"
                />
            </div>
        @else
            <div class="split">
                <div class="stack">
                @foreach ($entries as $entry)
                    <article class="card workspace-card" wire:key="entry-{{ $entry['membership_id'] }}-{{ $entry['branch_id'] ?? 'all' }}">
                        <div class="top">
                            <span class="mark">{{ mb_substr((string) $entry['provider_name'], 0, 1) }}</span>
                            <div>
                                <h2>{{ $entry['provider_name'] }}</h2>
                                <p class="meta">{{ $entry['branch_name'] ?? __('app.all_branches') }}</p>
                            </div>
                            <div class="row" style="margin-inline-start:auto;">
                                <x-ui.badge :variant="$entry['membership_status'] === 'active' ? 'ok' : 'warn'">
                                    {{ __('app.statuses.'.$entry['membership_status']) }}
                                </x-ui.badge>
                            </div>
                        </div>

                        <div class="row wrap">
                            @foreach ($entry['roles'] as $role)
                                <span class="chip">{{ __('app.roles.'.$role) }}</span>
                            @endforeach
                        </div>

                        <div class="row wrap">
                            @if (in_array('operations', $entry['capabilities'], true) || in_array('provider_supervisor', $entry['roles'], true))
                                <a class="btn btn-primary btn-sm" href="{{ route('desk', ['provider' => $entry['provider_id'], 'branch' => $entry['branch_id']]) }}">
                                    {{ __('app.open_desk') }}
                                </a>
                            @endif
                            @if (in_array('doctor', $entry['roles'], true))
                                <a class="btn btn-secondary btn-sm" href="{{ route('doctor.panel', ['provider' => $entry['provider_id']]) }}">
                                    {{ __('app.doctor.title') }}
                                </a>
                            @endif
                            @if (in_array('reports', $entry['capabilities'], true) || in_array('finance', $entry['capabilities'], true) || in_array('provider_supervisor', $entry['roles'], true))
                                <a class="btn btn-secondary btn-sm" href="{{ route('finance', ['provider' => $entry['provider_id'], 'branch' => $entry['branch_id']]) }}">
                                    {{ __('app.finance.title') }}
                                </a>
                            @endif
                            @if (in_array('provider_supervisor', $entry['roles'], true))
                                <a class="btn btn-secondary btn-sm" href="{{ route('admin', ['provider' => $entry['provider_id']]) }}">
                                    {{ __('app.admin.title') }}
                                </a>
                            @endif
                        </div>
                    </article>
                @endforeach
                </div>

                <aside class="stack">
                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.desk.progress') }}</h2></div>
                        <div class="card-body">
                            <div class="steps">
                                <div class="step"><span class="bullet">1</span><div><p class="label">{{ __('app.desk.step.check-in') }}</p></div></div>
                                <div class="step"><span class="bullet">2</span><div><p class="label">{{ __('app.desk.step.start') }}</p></div></div>
                                <div class="step"><span class="bullet">3</span><div><p class="label">{{ __('app.desk.step.record') }}</p><p class="note">{{ __('app.desk.waiting_record_reason') }}</p></div></div>
                                <div class="step"><span class="bullet">4</span><div><p class="label">{{ __('app.desk.step.complete') }}</p></div></div>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        @endif
    </x-shell>
</div>
