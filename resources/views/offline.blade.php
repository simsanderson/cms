<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Languages::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('You are offline') }}</title>
    @include('theme-switch')
    @include('theme-tokens')
    <style>
        body { margin: 0; background: var(--color-background); color: var(--color-text); font: var(--text-size)/var(--text-line) var(--font-body); text-align: center; padding: 20vh var(--space-5); }
        button { font: inherit; padding: var(--button-space); border: 1px solid var(--color-accent); border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent); }
    </style>
</head>
<body>
    <h1>{{ __('You are offline') }}</h1>
    <p>{{ __('Check your connection, then try again.') }}</p>
    <button type="button" onclick="location.reload()">{{ __('Try again') }}</button>
</body>
</html>
