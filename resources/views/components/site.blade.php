@props(['title' => null, 'draft' => false, 'blocks' => false, 'design' => null])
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
    @include('block-styles')
</head>
<body>
    @if ($draft)<div class="draft">{{ __('Draft: only editors can see this page.') }}</div>@endif
    @include('announcements')
    @php($header = \App\Blocks\Templates::render('header'))
    <div @class(['top', 'sticky' => \App\Models\Setting::group('header')['sticky'] ?? false])>
        <header>
            {!! $header !!}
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
    @include('menu-script')
</body>
</html>
