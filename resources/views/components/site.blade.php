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
    @include('site-styles')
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
        <a class="find" href="{{ url('/search') }}" title="{{ __('Search') }}" aria-label="{{ __('Search') }}" @if (request()->is('search')) aria-current="page" @endif><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg></a>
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
