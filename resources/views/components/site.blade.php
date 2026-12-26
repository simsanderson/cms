@props(['title' => null, 'draft' => false])
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Languages::direction() }}">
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
        header, main, footer { max-width: 44rem; margin: 0 auto; padding: 1rem 1.25rem; }
        header { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
        header .name { color: inherit; font-weight: 700; text-decoration: none; margin-inline-end: auto; }
        header nav a, footer a { color: inherit; }
        header nav:not(.menu) a { margin-inline-start: .5rem; }
        nav ul { list-style: none; margin: 0; padding: 0; }
        .menu > ul { display: flex; flex-wrap: wrap; gap: .25rem 1rem; }
        .menu li { display: flex; align-items: center; gap: .2rem; position: relative; }
        .menu details summary { list-style: none; cursor: pointer; padding: 0 .3rem; }
        .menu details summary::-webkit-details-marker { display: none; }
        .menu details ul { position: absolute; top: 100%; inset-inline-end: 0; z-index: 10; min-width: 11rem; background: Canvas; border: 1px solid #8886; border-radius: 6px; padding: .3rem 0; }
        .menu details li { padding: .2rem .8rem; }
        /* On a phone the menu takes its own line, and a submenu spans it, so neither runs off the screen. */
        @media (max-width: 40rem) {
            .menu { flex-basis: 100%; order: 1; position: relative; }
            .menu li { position: static; }
            .menu details ul { inset-inline: 0; }
        }
        footer { border-top: 1px solid #8884; font-size: .95rem; }
        footer nav > ul { display: flex; flex-wrap: wrap; align-items: flex-start; gap: .5rem 2rem; }
        header nav a[aria-current] { font-weight: 700; text-decoration: none; }
        header button { font: inherit; background: none; color: inherit; border: 1px solid #8886; border-radius: 6px; padding: .25rem .6rem; cursor: pointer; }
        h1, h2, h3 { line-height: 1.25; }
        img, video, iframe { max-width: 100%; height: auto; }
        .date { opacity: .7; font-size: .9rem; margin-top: -.5rem; }
        article + article { border-top: 1px solid #8884; margin-top: 2rem; }
        table { display: block; overflow-x: auto; }
        .form label { display: block; margin-top: .9rem; font-weight: 600; }
        .form label.check { font-weight: 400; }
        .form input:not([type=checkbox]), .form textarea, .form select { display: block; box-sizing: border-box; width: 100%; font: inherit; padding: .5rem .65rem; border: 1px solid #8889; border-radius: 6px; background: Field; color: FieldText; }
        .form button { font: inherit; font-weight: 600; margin-top: 1.1rem; padding: .55rem 1.4rem; border: 0; border-radius: 6px; background: #b45309; color: #fff; cursor: pointer; }
        .form .hp { position: absolute; inset-inline-start: -10000px; }
        .form .errors { border: 1px solid #dc2626; border-radius: 6px; padding: .6rem 1.6rem; }
        .form .sent { border: 1px solid #16a34a; border-radius: 6px; padding: .8rem 1rem; }
        .draft { background: #fde68a; color: #111; text-align: center; padding: .4rem; }
    </style>
</head>
<body>
    @if ($draft)<div class="draft">{{ __('Draft: only editors can see this page.') }}</div>@endif
    <header>
        <a class="name" href="{{ url('/') }}">{{ config('app.name') }}</a>
        @php($menu = \App\Models\MenuItem::tree('header'))
        @if ($menu->isNotEmpty())
            <nav class="menu" aria-label="{{ __('Menu') }}">
                <ul>
                    @foreach ($menu as $entry)
                        <li>
                            <x-menu-link :item="$entry['item']" />
                            @if ($entry['children']->isNotEmpty())
                                <details>
                                    <summary aria-label="{{ __('More under :name', ['name' => $entry['item']->text()]) }}">&#9662;</summary>
                                    <ul>
                                        @foreach ($entry['children'] as $child)
                                            <li><x-menu-link :item="$child" /></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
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
    @php($footer = \App\Models\MenuItem::tree('footer'))
    @if ($footer->isNotEmpty())
        <footer>
            <nav aria-label="{{ __('Footer') }}">
                <ul>
                    @foreach ($footer as $entry)
                        <li>
                            <x-menu-link :item="$entry['item']" />
                            @if ($entry['children']->isNotEmpty())
                                <ul>
                                    @foreach ($entry['children'] as $child)
                                        <li><x-menu-link :item="$child" /></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>
        </footer>
    @endif
</body>
</html>
