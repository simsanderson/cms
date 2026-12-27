@if ($paginator->hasPages())
    <nav>
        @unless ($paginator->onFirstPage())<a href="{{ $paginator->previousPageUrl() }}" rel="prev">{{ __('Newer') }}</a>@endunless
        @if ($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next">{{ __('Older') }}</a>@endif
    </nav>
@endif
