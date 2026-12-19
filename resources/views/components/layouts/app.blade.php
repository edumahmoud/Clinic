@php($locale = app()->getLocale())
@php($cssVersion = @filemtime(public_path('css/clinicflow.css')) ?: 1)
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? __('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/clinicflow.css') }}?v={{ $cssVersion }}">
</head>
<body class="app">
    {{ $slot }}
</body>
</html>
