@props(['title' => null, 'draft' => false, 'blocks' => false])
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Languages::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title . ' - ' . config('app.name') : config('app.name') }}</title>
    @if ($draft)<meta name="robots" content="noindex">@endif
    @include('theme-switch')
    @include('pwa', ['manifest' => 'app-manifest'])
    @include('theme-tokens')
    <style>
        body { margin: 0; background: var(--color-background); color: var(--color-text); font: var(--text-size)/var(--text-line) var(--font-body); }
        a { color: var(--color-link); }
        header, main, footer { max-width: var(--width-content); margin: 0 auto; padding: var(--space-4) var(--space-5); }
        header { display: flex; flex-wrap: wrap; gap: var(--space-3); align-items: center; }
        header .name { color: inherit; font-family: var(--font-heading); font-weight: var(--text-heading-weight); text-decoration: none; margin-inline-end: auto; }
        header nav a, footer a { color: inherit; }
        .signout { margin: 0; }
        .signout button, header .signout button { font: inherit; font-weight: inherit; background: none; border: 0; padding: 0; color: inherit; cursor: pointer; text-decoration: underline; }
        header nav:not(.menu) a { margin-inline-start: var(--space-2); }
        nav ul { list-style: none; margin: 0; padding: 0; }
        .cta { display: flex; flex-wrap: wrap; gap: var(--space-2); flex: none; max-width: 100%; }
        .member-number { font-weight: 700; white-space: nowrap; }
        .cta .btn, header .cta .signout .btn { display: inline-block; font: inherit; font-weight: var(--button-weight); font-size: var(--text-small); line-height: 1.4; padding: .3rem .85rem; border: var(--button-line) solid; border-radius: var(--button-corner); color: inherit; text-decoration: none; cursor: pointer; background: none; }
        .announce { display: flex; gap: var(--space-3); align-items: center; justify-content: center; color: #fff; padding: .45rem var(--space-4); text-align: center; }
        .announce p { margin: 0; }
        .announce a { color: #fff; font-weight: 700; white-space: nowrap; }
        .announce button, header .announce button { flex: none; background: none; border: 0; color: #fff; font-size: 1.4rem; line-height: 1; cursor: pointer; }
        .announce-modal { width: min(28rem, calc(100vw - 3rem)); border: 1px solid var(--color-line); border-radius: var(--corner-large); padding: var(--space-5); background: var(--color-surface); color: var(--color-text); box-shadow: var(--shadow-raised); }
        .announce-modal::backdrop { background: var(--color-backdrop, #0008); }
        .announce-modal div { display: flex; gap: .6rem; justify-content: flex-end; }
        .announce-modal button, .announce-modal a { font: inherit; border: 1px solid var(--color-line); border-radius: var(--button-corner); padding: .35rem .9rem; background: none; color: inherit; cursor: pointer; text-decoration: none; }
        .announce-modal a { color: #fff; border: 0; font-weight: var(--button-weight); }
        header .name { flex: none; }
        .menu { flex: 1 1 0; min-width: 5.5rem; }
        .menu > ul { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-1) var(--space-4); }
        /* The script keeps one line and moves the rest under More; without it the links wrap. */
        .menu.fit > ul { flex-wrap: nowrap; }
        .menu li { display: flex; align-items: center; gap: .2rem; position: relative; white-space: nowrap; }
        .menu li[hidden], .burger { display: none; }
        .menu summary { list-style: none; cursor: pointer; padding: 0 .3rem; }
        .menu summary::-webkit-details-marker { display: none; }
        .menu details ul { position: absolute; top: 100%; inset-inline-end: 0; z-index: 10; min-width: 11rem; max-height: 70vh; overflow-y: auto; background: var(--color-surface); border: 1px solid var(--color-line); border-radius: var(--corner-small); box-shadow: var(--shadow-raised); padding: .3rem 0; }
        .menu details li { display: block; padding: .2rem .8rem; }
        /* Under More, a submenu is simply listed beneath its link. */
        .menu .more li details > summary { display: none; }
        .menu .more li details > ul { position: static; display: block; border: 0; min-width: 0; max-height: none; padding: 0 0 0 .8rem; }
        @media (max-width: 40rem) {
            .menu { flex-basis: 100%; order: 2; }
            .cta { flex-basis: 100%; order: 1; }
            .menu > ul { justify-content: flex-start; }
            .menu li { position: static; }
            .menu details ul { inset-inline: 0; }
            /* With the script, a phone gets a button that opens the whole menu as a list. */
            .menu.fit { display: none; }
            .menu.fit.open { display: block; }
            .menu.fit + .burger { display: inline-block; }
            header .name { margin-inline-end: auto; }
            .menu.fit > ul { display: block; }
            .menu.fit li { display: block; padding: .45rem 0; white-space: normal; border-top: 1px solid var(--color-line); }
            .menu.fit details > summary { display: none; }
            .menu.fit details > ul { position: static; display: block; border: 0; max-height: none; padding: 0; padding-inline-start: 1rem; }
            .menu.fit details li { border: 0; }
        }
        footer { border-top: 1px solid var(--color-line); font-size: var(--text-small); }
        footer nav > ul { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2) var(--space-6); }
        header nav a[aria-current] { font-weight: 700; text-decoration: none; }
        header button { font: inherit; background: none; color: inherit; border: 1px solid var(--color-line); border-radius: var(--button-corner); padding: .25rem .6rem; cursor: pointer; }
        h1, h2, h3 { font-family: var(--font-heading); font-weight: var(--text-heading-weight); line-height: var(--text-heading-line); }
        h1 { font-size: var(--text-h1); }
        h2 { font-size: var(--text-h2); }
        h3 { font-size: var(--text-h3); }
        img, video, iframe { max-width: 100%; height: auto; }
        .date { color: var(--color-muted); font-size: var(--text-tiny); margin-top: -.5rem; }
        article + article { border-top: 1px solid var(--color-line); margin-top: var(--space-6); }
        table { display: block; overflow-x: auto; }
        .form label { display: block; margin-top: .9rem; font-weight: var(--button-weight); }
        .form label.check { font-weight: 400; }
        .form input:not([type=checkbox]), .form textarea, .form select { display: block; box-sizing: border-box; width: 100%; font: inherit; padding: var(--space-2) .65rem; border: 1px solid var(--color-field-line); border-radius: var(--corner-small); background: var(--color-field); color: var(--color-text); }
        .form button { font: inherit; font-weight: var(--button-weight); margin-top: 1.1rem; padding: var(--button-space); border: 0; border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent); cursor: pointer; }
        .form .note { color: var(--color-muted); font-size: var(--text-tiny); margin-bottom: 0; }
        .form .hp { position: absolute; inset-inline-start: -10000px; }
        .form .errors { border: 1px solid var(--color-danger); border-radius: var(--corner-small); padding: .6rem 1.6rem; }
        .form .sent { border: 1px solid var(--color-success); border-radius: var(--corner-small); padding: .8rem 1rem; }
        .draft { background: var(--color-notice); color: var(--color-on-notice); text-align: center; padding: .4rem; }
    </style>
    @if ($blocks)@include('block-styles')@endif
</head>
<body>
    @if ($draft)<div class="draft">{{ __('Draft: only editors can see this page.') }}</div>@endif
    @include('announcements')
    <header>
        <a class="name" href="{{ url('/') }}">{{ config('app.name') }}</a>
        @php($menu = \App\Models\MenuItem::tree('header'))
        @if ($menu->isNotEmpty())
            <nav class="menu" id="site-menu" aria-label="{{ __('Menu') }}">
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
                    {{-- Links with no room on a wide screen are moved in here by the script below. --}}
                    <li class="more" hidden>
                        <details>
                            <summary>{{ __('More') }} &#9662;</summary>
                            <ul></ul>
                        </details>
                    </li>
                </ul>
            </nav>
            <button type="button" class="burger" aria-controls="site-menu" aria-expanded="false" aria-label="{{ __('Menu') }}" title="{{ __('Menu') }}">&#9776;</button>
        @endif
        @if (auth()->user()?->number)
            <span class="member-number" title="{{ __('Your member number') }}">{{ auth()->user()->number }}</span>
        @endif
        @php($buttons = \App\Models\MenuItem::tree('buttons'))
        @if ($buttons->isNotEmpty())
            <div class="cta">
                @foreach ($buttons as $entry)
                    @php($hex = \App\Support\Colors::hex($entry['item']->color))
                    <x-menu-link :item="$entry['item']" class="btn" :look="$entry['item']->style === 'outline' ? 'border-color:' . $hex : 'border-color:' . $hex . ';background:' . $hex . ';color:#fff'" />
                @endforeach
            </div>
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
    <main @class(['blocks' => $blocks])>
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
    @include('menu-script')
</body>
</html>
