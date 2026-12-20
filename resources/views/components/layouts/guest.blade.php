@php($locale = app()->getLocale())
@php($cssVersion = @md5_file(public_path('css/clinicflow.css')) ?: '1')
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ str_starts_with($locale, 'ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? '' }}</title>
    <link rel="stylesheet" href="{{ asset('css/clinicflow.css') }}?v={{ $cssVersion }}">
    {{-- The icon is the same file the screens show, so a centre that uploads a logo
         changes its favicon and its launcher icon with it. --}}
    @php($brandIcon = \App\Support\Branding::iconUrl())
    @if ($brandIcon !== null)
        <link rel="icon" href="{{ $brandIcon }}">
        <link rel="apple-touch-icon" href="{{ $brandIcon }}">
    @endif
    <link rel="manifest" href="{{ asset('manifest.json') }}">
</head>
<body data-slow-message="{{ __('app.slow_action') }}">
    {{ $slot }}
    <div class="toasts" id="toasts" aria-live="polite" aria-atomic="false"></div>
</body>
</html>
