@props(['title' => null, 'draft' => false, 'blocks' => false, 'design' => null, 'edit' => null, 'description' => null, 'image' => null, 'record' => null, 'schema' => null])
@php($own = $record && app()->getLocale() === \App\Services\Languages::site())
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Languages::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php($heading = ($own ? $record->search_title : null) ?: $title)
    <title>{{ $heading ? $heading . ' - ' . config('app.name') : config('app.name') }}</title>
    @if ($draft)<meta name="robots" content="noindex">@endif
    {{-- For search results and shared links; only what a visitor is given, never a signed-in person's own page. --}}
    @if (auth()->guest() && ! $draft)
        @php($said = ($own ? $record->search_description : null) ?: $description ?: \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(html_entity_decode(strip_tags(preg_replace('~<(script|style|form)\b.*?</\1>~is', ' ', str_replace('<', ' <', $slot->toHtml()))), ENT_QUOTES | ENT_HTML5)), 160))
        @if ($said !== '')<meta name="description" content="{{ $said }}">
    <meta property="og:description" content="{{ $said }}">@endif
    <meta property="og:title" content="{{ $heading ?: config('app.name') }}">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    @if ($image)<meta property="og:image" content="{{ url($image) }}">@endif
    {{-- What kind of thing this is, for search engines to show its date, price or place. --}}
    @if ($schema)<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org'] + array_filter($schema), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>@endif
    @endif
    @include('theme-switch')
    @include('pwa', ['manifest' => 'app-manifest'])
    <link rel="alternate" type="application/rss+xml" title="{{ config('app.name') }}" href="{{ url('feed') }}">
    @unless ($draft) @include('statistics') @endunless
    {{-- An ad network's loading code, set by the owner. --}}
    {!! \App\Support\Consent::given() ? \App\Models\Setting::group('ads')['head'] ?? '' : '' !!}
    @include('theme-tokens')
    @include('site-styles')
    @include('block-styles')
    @if ($css = \App\Services\Custom::css())<style>{!! $css !!}</style>@endif
</head>
<body>
    @include('staff-bar', ['edit' => $edit])
    @if ($draft)<div class="draft">{{ __('Draft: only editors can see this page.') }}</div>@endif
    @if (\App\Services\Design::previewing())<div class="draft">{{ __('Preview: you are seeing a design the public does not see.') }} <a href="{{ url('/admin/design/preview/stop') }}">{{ __('Stop previewing') }}</a></div>@endif
    @include('announcements')
    @php($header = \App\Blocks\Templates::render('header'))
    <div @class(['top', 'sticky' => \App\Services\Design::shown('template:header')['sticky']])>
        <header>
            {!! $header !!}
            {{-- A header the site laid out without it still has the way to their own page. --}}
            @if (auth()->check() && ! str_contains($header, 'account-menu'))
                @include('blocks.member-number')
            @endif
            {{-- And a visitor always has the way in, unless the header's menu already offers it. --}}
            @if (auth()->guest() && ! str_contains($header, 'href="'.url('/login').'"'))
                <div class="cta sign-in"><a class="btn" href="{{ url('/login') }}"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/></svg><span>{{ __('Sign in') }}</span></a></div>
            @endif
        </header>
    </div>
    <main @class(['blocks' => $blocks])>
        {{ $slot }}
    </main>
    @php($footer = \App\Blocks\Templates::render('footer'))
    @if (trim($footer) !== '')
        <footer>
            {!! $footer !!}
        </footer>
    @endif
    @include('cookie-notice')
    @include('menu-script')
    @include('companion-button')
    @if ($js = \App\Services\Custom::js())<script>{!! $js !!}</script>@endif
</body>
</html>
