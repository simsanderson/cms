<x-templated type="writer" :title="$entry->shown('title')">
    <p><a href="{{ url('/blogs/'.$blog->slug) }}">← {{ \App\Support\Own::t($blog->name) }}</a></p>
    <p class="date">{{ $entry->written_on->translatedFormat('j F Y') }}@unless ($entry->published) · {{ __('Draft') }}@endunless</p>
    @if ($entry->image)<p><img src="{{ $entry->image->url }}" alt="{{ $entry->image->alt }}"></p>@endif
    {!! \App\Support\Html::clean($entry->shown('body')) !!}
    @if ($entry->pdf)
        <p><a href="{{ $entry->pdf->url }}" target="_blank" rel="noopener">{{ __('Open the PDF') }}</a> · <a href="{{ $entry->pdf->url }}" download>{{ __('Download') }}</a></p>
        {{-- Drawn page by page, which phones can show where a framed PDF they cannot. --}}
        <div class="pdf-pages" data-pdf="{{ $entry->pdf->url }}"></div>
        @vite('resources/js/pdf.ts')
    @endif
    @include('writers.follow')
</x-templated>
