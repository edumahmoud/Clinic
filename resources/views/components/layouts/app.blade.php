@php($locale = app()->getLocale())
@php($cssVersion = @md5_file(public_path('css/clinicflow.css')) ?: '1')
@php($actor = auth()->user())
{{-- The look the person chose on their account, drawn on the page before it paints. --}}
@php($theme = $actor instanceof \App\Models\User ? $actor->theme : null)
@php($accent = $actor instanceof \App\Models\User ? $actor->accent : null)
{{-- The look is written out here as attributes rather than as directives: a directive
     butted against a quote is not a directive the compiler reads the way it looks. --}}
@php($look = '')
@php($look .= $theme !== null && $theme !== '' ? ' data-theme="'.e($theme).'"' : '')
@php($look .= $accent !== null && $accent !== '' ? ' data-accent="'.e($accent).'"' : '')
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ str_starts_with($locale, 'ar') ? 'rtl' : 'ltr' }}"{!! $look !!}>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? '' }}</title>
    {{-- The app's own typeface, so the web and the app read the same. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="{{ asset('css/clinicflow.css') }}?v={{ $cssVersion }}">
    @php($jsVersion = @md5_file(public_path('js/clinicflow.js')) ?: '1')
    <script src="{{ asset('js/clinicflow.js') }}?v={{ $jsVersion }}" defer></script>
    {{-- The icon is the same file the screens show, so a centre that uploads a logo
         changes its favicon and its launcher icon with it. --}}
    @php($brandIcon = \App\Support\Branding::iconUrl())
    {{-- The folded sidebar is applied before the first paint, so a page the person
         left folded does not flash open on the way in. --}}
    <script>
        try {
            if (window.localStorage.getItem('clinicflow-nav') === 'collapsed') {
                document.documentElement.setAttribute('data-nav', 'collapsed');
            }
        } catch (error) {
            // No storage: the sidebar simply opens expanded.
        }
    </script>
    @if ($brandIcon !== null)
        <link rel="icon" href="{{ $brandIcon }}">
        <link rel="apple-touch-icon" href="{{ $brandIcon }}">
    @endif
    <link rel="manifest" href="{{ asset('manifest.json') }}">
</head>
<body class="app" data-slow-message="{{ __('app.slow_action') }}"
      data-dialog-ok="{{ __('app.dialog.done') }}" data-dialog-error="{{ __('app.dialog.problem') }}">
    {{ $slot }}
    {{-- What an action did, said once in the middle of the screen. --}}
    <div class="dialog-backdrop" id="dialog" hidden>
        <div class="dialog" role="dialog" aria-modal="true" aria-labelledby="dialog-title">
            <div class="dialog-head"><h2 id="dialog-title"></h2></div>
            <div class="dialog-body" id="dialog-text"></div>
            <div class="dialog-foot">
                <button type="button" class="btn" data-dialog-close>{{ __('app.close') }}</button>
            </div>
        </div>
    </div>
</body>
</html>
