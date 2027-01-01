{{-- Visitor statistics: the site's own measurement number. Left out where counting would mislead or give away a private address. --}}
@if (\App\Support\Statistics::counts() && \App\Support\Consent::given())
    @php($number = \App\Support\Statistics::number())
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $number }}"></script>
    <script>window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag('js', new Date()); gtag('config', @json($number));</script>
@endif
