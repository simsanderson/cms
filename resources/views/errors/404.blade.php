@php
    // The site's own page where it can be drawn; a broken database must not break the error page too.
    try {
        $page = view('missing')->render();
    } catch (Throwable $e) {
        $page = null;
    }
@endphp
@if ($page !== null){!! $page !!}@else @include('errors.4xx') @endif
