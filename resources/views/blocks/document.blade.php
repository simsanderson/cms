@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
@if (filled($p['url']))
    <p class="buttons"><a class="button outline" href="{{ $p['url'] }}" target="_blank" rel="noopener">{{ __('Open the PDF') }}</a> <a class="button" href="{{ $p['url'] }}" download>{{ __('Download') }}</a></p>
    {{-- Drawn page by page, which phones can show where a framed PDF they cannot. --}}
    <div class="pdf-pages" data-pdf="{{ $p['url'] }}"></div>
    @once
        @vite('resources/js/pdf.ts')
    @endonce
@endif
