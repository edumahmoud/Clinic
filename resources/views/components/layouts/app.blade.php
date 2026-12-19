@php($locale = app()->getLocale())
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? __('app.name') }}</title>
    <style>
        :root { --ink: #12232e; --muted: #5b6b76; --line: #d8e0e6; --brand: #0f766e; --bg: #f5f8f9; }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--ink);
            font-family: "Segoe UI", Tahoma, "Noto Naskh Arabic", system-ui, sans-serif; line-height: 1.5; }
        header { background: #fff; border-bottom: 1px solid var(--line); padding: .75rem 1.25rem;
            display: flex; align-items: center; gap: 1rem; flex-wrap: wrap; }
        header .brand { font-weight: 700; color: var(--brand); }
        header nav { display: flex; gap: .75rem; margin-inline-start: auto; align-items: center; }
        header a { color: var(--ink); text-decoration: none; }
        header a:hover { color: var(--brand); }
        main { max-width: 1100px; margin: 0 auto; padding: 1.5rem 1.25rem 3rem; }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 1.25rem; }
        .card + .card { margin-top: 1rem; }
        h1 { font-size: 1.35rem; margin: 0 0 .25rem; }
        h2 { font-size: 1.1rem; margin: 0 0 .75rem; }
        .muted { color: var(--muted); margin: 0 0 1rem; }
        label { display: block; margin: .75rem 0 .25rem; font-size: .9rem; }
        input, select { width: 100%; padding: .55rem .65rem; border: 1px solid var(--line);
            border-radius: 8px; font: inherit; background: #fff; }
        button { margin-top: 1rem; padding: .6rem 1rem; border: 0; border-radius: 8px;
            background: var(--brand); color: #fff; font: inherit; cursor: pointer; }
        button[disabled] { opacity: .6; cursor: progress; }
        button.secondary { background: #fff; color: var(--ink); border: 1px solid var(--line); }
        .error { display: block; color: #b42318; font-size: .85rem; margin-top: .25rem; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { text-align: start; padding: .6rem .5rem; border-bottom: 1px solid var(--line); font-size: .95rem; }
        th { color: var(--muted); font-weight: 600; }
        .badge { display: inline-block; padding: .1rem .5rem; border-radius: 999px; font-size: .8rem;
            background: #eef4f5; color: var(--brand); }
        .row { display: flex; gap: .5rem; flex-wrap: wrap; align-items: center; }
        .actions form { display: inline; }
        .actions button { margin: 0 .25rem 0 0; padding: .35rem .7rem; font-size: .85rem; }
        .empty { color: var(--muted); padding: 1rem 0; }
        input.time { text-align: center; font-variant-numeric: tabular-nums; }
    </style>
</head>
<body>
    <header>
        <span class="brand">{{ __('app.name') }}</span>
        <nav>
            @auth
                <a href="{{ route('app.home') }}">{{ __('app.workspace') }}</a>
                <a href="{{ route('locale.switch', $locale === 'ar' ? 'en' : 'ar') }}">
                    {{ $locale === 'ar' ? 'English' : 'العربية' }}
                </a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="secondary">{{ __('app.sign_out') }}</button>
                </form>
            @else
                <a href="{{ route('locale.switch', $locale === 'ar' ? 'en' : 'ar') }}">
                    {{ $locale === 'ar' ? 'English' : 'العربية' }}
                </a>
            @endauth
        </nav>
    </header>
    <main>
        {{ $slot }}
    </main>
</body>
</html>
