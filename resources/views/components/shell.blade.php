@props([
    'clinic' => null,
    'branchName' => null,
    'heading' => null,
    'sub' => null,
    'role' => null,
    'provider' => null,
    'branch' => null,
    'nav' => [],
])

@php
    $user = auth()->user();
    $locale = app()->getLocale();
    $items = [
        'workspace' => ['label' => __('app.nav.workspace'), 'route' => route('app.home'), 'active' => request()->routeIs('app.home'), 'group' => 'daily'],
    ];

    if ($provider !== null && in_array('desk', $nav, true)) {
        $items['desk'] = ['label' => __('app.nav.desk'), 'route' => route('desk', ['provider' => $provider, 'branch' => $branch]), 'active' => request()->routeIs('desk'), 'group' => 'daily'];
    }
    if ($provider !== null && in_array('doctor', $nav, true)) {
        $items['doctor'] = ['label' => __('app.nav.doctor'), 'route' => route('doctor.panel', ['provider' => $provider]), 'active' => request()->routeIs('doctor.*'), 'group' => 'daily'];
    }
    if ($provider !== null && in_array('admin', $nav, true)) {
        $items['admin'] = ['label' => __('app.nav.admin'), 'route' => route('admin', ['provider' => $provider]), 'active' => request()->routeIs('admin'), 'group' => 'admin'];
    }
    if ($provider !== null && in_array('finance', $nav, true)) {
        $items['finance'] = ['label' => __('app.nav.finance'), 'route' => route('finance', ['provider' => $provider, 'branch' => $branch]), 'active' => request()->routeIs('finance'), 'group' => 'admin'];
    }

    $groups = ['daily' => __('app.nav.group_daily'), 'admin' => __('app.nav.group_admin')];
    $crumbs = array_values(array_filter([$clinic, $branchName, $heading]));
@endphp

<div class="shell">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-mark">{{ mb_substr(__('app.name'), 0, 1) }}</span>
            <span class="brand-name">{{ __('app.name') }}</span>
        </div>
        <nav class="nav">
            @foreach ($groups as $key => $label)
                @php($groupItems = array_filter($items, static fn (array $item): bool => $item['group'] === $key))
                @if ($groupItems !== [])
                    <span class="nav-title">{{ $label }}</span>
                    @foreach ($groupItems as $item)
                        <a href="{{ $item['route'] }}" @class(['is-active' => $item['active']])>
                            <span class="dot"></span> {{ $item['label'] }}
                        </a>
                    @endforeach
                @endif
            @endforeach
        </nav>
        <div class="sidebar-foot">{{ $clinic ?? __('app.name') }}@if ($branchName !== null) · {{ $branchName }}@endif</div>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="crumbs">
                @foreach ($crumbs as $crumb)
                    @if (! $loop->first)<span class="sep">/</span>@endif
                    @if ($loop->last)
                        <strong>{{ $crumb }}</strong>
                    @else
                        <span>{{ $crumb }}</span>
                    @endif
                @endforeach
            </div>
            <div class="topbar-right">
                @if ($clinic !== null)
                    <span class="context-chip">{{ $clinic }}@if ($branchName !== null) — {{ $branchName }}@endif</span>
                @endif
                <div class="lang">
                    <a href="{{ route('locale.switch', 'ar') }}" @class(['is-on' => $locale === 'ar'])>العربية</a>
                    <a href="{{ route('locale.switch', 'en') }}" @class(['is-on' => $locale === 'en'])>English</a>
                </div>
                @if ($user !== null)
                    <div class="user">
                        <span class="avatar">{{ mb_substr((string) $user->name, 0, 1) }}</span>
                        <span class="user-meta">
                            <strong>{{ $user->name }}</strong>
                            @if ($role !== null)<small>{{ $role }}</small>@endif
                        </span>
                    </div>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm">{{ __('app.sign_out') }}</button>
                    </form>
                @endif
            </div>
        </header>

        <main class="content">
            @if ($heading !== null)
                <div class="page-head">
                    <div class="titles">
                        <h1>{{ $heading }}</h1>
                        @if ($sub !== null)<span class="sub">{{ $sub }}</span>@endif
                    </div>
                    @isset($actions)
                        <div class="actions">{{ $actions }}</div>
                    @endisset
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>
</div>
