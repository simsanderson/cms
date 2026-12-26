<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('filament-panels::layout.direction') === 'rtl' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('You are offline') }}</title>
    @include('theme-switch')
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; font: 1.0625rem/1.65 system-ui, sans-serif; text-align: center; padding: 20vh 1.25rem; }
        button { font: inherit; padding: .6rem 1.2rem; border: 1px solid #b45309; border-radius: 6px; background: #b45309; color: #fff; }
    </style>
</head>
<body>
    <h1>{{ __('You are offline') }}</h1>
    <p>{{ __('Check your connection, then try again.') }}</p>
    <button type="button" onclick="location.reload()">{{ __('Try again') }}</button>
</body>
</html>
