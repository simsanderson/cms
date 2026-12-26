@props(['title' => null, 'draft' => false])
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ __('filament-panels::layout.direction') === 'rtl' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title . ' - ' . config('app.name') : config('app.name') }}</title>
    @if ($draft)<meta name="robots" content="noindex">@endif
    @include('theme-switch')
    @include('pwa', ['manifest' => 'app-manifest'])
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; font: 1.0625rem/1.65 system-ui, sans-serif; }
        header, main { max-width: 44rem; margin: 0 auto; padding: 1rem 1.25rem; }
        header { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
        header .name { color: inherit; font-weight: 700; text-decoration: none; margin-inline-end: auto; }
        header nav a { color: inherit; margin-inline-start: .5rem; }
        header nav a[aria-current] { font-weight: 700; text-decoration: none; }
        header button { font: inherit; background: none; color: inherit; border: 1px solid #8886; border-radius: 6px; padding: .25rem .6rem; cursor: pointer; }
        h1, h2, h3 { line-height: 1.25; }
        img, video, iframe { max-width: 100%; height: auto; }
        .date { opacity: .7; font-size: .9rem; margin-top: -.5rem; }
        article + article { border-top: 1px solid #8884; margin-top: 2rem; }
        table { display: block; overflow-x: auto; }
        .draft { background: #fde68a; color: #111; text-align: center; padding: .4rem; }
    </style>
</head>
<body>
    @if ($draft)<div class="draft">{{ __('Draft: only editors can see this page.') }}</div>@endif
    <header>
        <a class="name" href="{{ url('/') }}">{{ config('app.name') }}</a>
        @php($languages = \App\Services\Languages::all())
        @if (count($languages) > 1)
            <nav aria-label="{{ __('Language') }}">
                @foreach ($languages as $code => $name)
                    <a href="{{ url('/language/' . $code) }}" @if ($code === app()->getLocale()) aria-current="true" @endif>{{ $name }}</a>
                @endforeach
            </nav>
        @endif
        <button type="button" onclick="toggleTheme()" title="{{ __('Light or dark') }}" aria-label="{{ __('Light or dark') }}">&#9680;</button>
    </header>
    <main>
        {{ $slot }}
    </main>
</body>
</html>
