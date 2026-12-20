@props([
    'clinic' => null,
    'branchName' => null,
    'heading' => null,
    'sub' => null,
    'role' => null,
    'provider' => null,
    'branch' => null,
    'patient' => false,
])

@php
    $user = auth()->user();
    $locale = app()->getLocale();
    $userId = $user === null ? null : (string) $user->id;

    // A screen that names no clinic still shows the person's first one, so the sidebar
    // carries every section their grants open from every screen.
    $providerId = $provider ?? ($userId === null ? null : \App\Support\ShellContext::defaultProvider($userId));
    $names = \App\Support\ShellContext::names($providerId, $branch);

    $clinic = $clinic ?? $names['clinic'];
    $branchName = $branchName ?? $names['branch'];
    $role = $role ?? ($userId === null ? null : \App\Support\ShellContext::roleLabel($userId, $providerId));

    $navItems = $patient
        ? \App\Support\ShellContext::patientNav()
        : ($userId === null
            ? ['daily' => [], 'admin' => []]
            : \App\Support\ShellContext::nav($userId, $providerId, $branch));

    $groups = $patient
        ? ['daily' => __('app.patient.group')]
        // One flat list: the daily work carries no heading of its own any more.
        : ['daily' => '', 'admin' => __('app.nav.group_admin')];
    $crumbs = array_values(array_filter([$clinic, $branchName, $heading]));

    // The badge is the same query the inbox runs, so the number and the screen agree.
    $unreadCount = $userId === null
        ? 0
        : \Illuminate\Support\Facades\DB::table('notifications')->where('user_id', $userId)->whereNull('read_at')->count();
@endphp

<div class="shell">
    <aside class="sidebar" id="app-nav">
        <div class="brand">
            @php($brandLogo = \App\Support\Branding::signInIdentity($providerId)['url'])
            {{-- The centre's own logo, and only that: no name text and no stand-in
                 picture. A centre that has not uploaded one gets a clean sidebar. --}}
            @if ($brandLogo !== null)
                <img class="brand-logo" src="{{ $brandLogo }}" alt="">
            @endif
            <button type="button" class="sidebar-collapse" data-nav-collapse
                    data-label-collapse="{{ __('app.nav.collapse') }}"
                    data-label-expand="{{ __('app.nav.expand') }}"
                    aria-label="{{ __('app.nav.collapse') }}" aria-expanded="true" aria-controls="app-nav">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M15 18l-6-6 6-6" />
                </svg>
            </button>
        </div>
        <nav class="nav">
            @foreach ($groups as $key => $label)
                @php($groupItems = $navItems[$key] ?? [])
                @if ($groupItems !== [])
                    @if ($label !== '')
                        <span class="nav-title">{{ $label }}</span>
                    @endif
                    @foreach ($groupItems as $item)
                        @if (($item['children'] ?? []) === [])
                            <a href="{{ $item['route'] }}" title="{{ $item['label'] }}"
                               @class(['is-active' => $item['active']])>
                                <x-nav-icon :name="$item['icon']" /><span class="nav-label">{{ $item['label'] }}</span>
                            </a>
                        @else
                            <details class="nav-group" @if ($item['active']) open @endif>
                                <summary title="{{ $item['label'] }}" @class(['is-active' => $item['active']])>
                                    <x-nav-icon :name="$item['icon']" /><span class="nav-label">{{ $item['label'] }}</span>
                                </summary>
                                @foreach ($item['children'] as $child)
                                    <a href="{{ $child['route'] }}" title="{{ $child['label'] }}"
                                       @class(['nav-child', 'is-active' => $child['active']])>
                                        <x-nav-icon :name="$child['icon']" /><span class="nav-label">{{ $child['label'] }}</span>
                                    </a>
                                @endforeach
                            </details>
                        @endif
                    @endforeach
                @endif
            @endforeach
        </nav>
        {{-- The logo at the top is what names the centre; the footer carries the
             branch the person is working in, and nothing else. --}}
        <div class="sidebar-foot">
            @if ($patient && $user !== null)
                {{ $user->name }}
            @elseif ($branchName !== null && $branchName !== '')
                {{ $branchName }}
            @endif
        </div>
    </aside>

    <div class="nav-backdrop" data-nav-close hidden></div>

    <div class="main">
        <header class="topbar">
            <button type="button" class="nav-toggle" data-nav-toggle
                    aria-label="{{ __('app.menu') }}" aria-expanded="false" aria-controls="app-nav">
                <span></span><span></span><span></span>
            </button>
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
                {{-- What the centre has told this person, and how much of it is new. The
                     badge is the count the inbox itself would show, read live. --}}
                @if ($userId !== null)
                    <a class="bell" href="{{ route('notifications') }}" aria-label="{{ __('app.notifications.title') }}">
                        <span class="bell-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8" />
                                <path d="M13.7 21a2 2 0 0 1-3.4 0" />
                            </svg>
                        </span>
                        @if ($unreadCount > 0)
                            <span class="bell-count">{{ $unreadCount > 99 ? '99+' : \App\Support\Display::number($unreadCount) }}</span>
                        @endif
                    </a>
                @endif
                @if ($clinic !== null && ! $patient)
                    <span class="context-chip">{{ $clinic }}@if ($branchName !== null) — {{ $branchName }}@endif</span>
                @endif
                <div class="lang">
                    <a href="{{ route('locale.switch', 'ar') }}" @class(['is-on' => $locale === 'ar'])>العربية</a>
                    <a href="{{ route('locale.switch', 'ar-EG') }}" @class(['is-on' => $locale === 'ar-EG'])>مصري</a>
                    <a href="{{ route('locale.switch', 'en') }}" @class(['is-on' => $locale === 'en'])>English</a>
                </div>
                @if ($user !== null)
                    {{-- The account's own name, its role in this clinic, and its picture:
                         the way into the person's own settings. --}}
                    <a class="user" href="{{ route('account') }}" title="{{ __('app.account.title') }}">
                        @php($avatarUrl = \App\Support\Avatars::urlFor((string) $user->id))
                        @if ($avatarUrl !== null)
                            <img class="avatar avatar-photo" src="{{ $avatarUrl }}" alt="">
                        @else
                            <span class="avatar">{{ mb_substr((string) $user->name, 0, 1) }}</span>
                        @endif
                        <span class="user-meta">
                            <strong>{{ $user->name }}</strong>
                            @if ($role !== null)<small>{{ $role }}</small>@endif
                        </span>
                    </a>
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
