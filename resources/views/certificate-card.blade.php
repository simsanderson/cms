<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Languages::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $words['heading'] }} - {{ $certificate->name }}</title>
    @include('theme-switch')
    <style>
        body { margin: 0; padding: 1rem; font-family: Georgia, 'Times New Roman', serif; background: light-dark(#e9e7e2, #16161a); color: light-dark(#1c1b19, #ececec); }
        .tools { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: center; margin-bottom: 1rem; font-family: system-ui, sans-serif; }
        .tools a, .tools button { font: inherit; color: inherit; background: none; border: 1px solid currentColor; border-radius: .375rem; padding: .4rem .9rem; text-decoration: none; cursor: pointer; }
        /* White whatever the screen is set to. A card printer takes the bank-card size (CR80); the cut-out is a business card. */
        .card { box-sizing: border-box; width: {{ $sheet ? '3.5in' : '85.6mm' }}; height: {{ $sheet ? '2in' : '53.9mm' }}; margin: 0 auto; padding: .11in .13in; background: #fff; color: #1c1b19; display: flex; flex-direction: column; text-align: center; overflow: hidden; }
        .edge { box-sizing: border-box; height: 100%; border: 2.25pt double #8a6d2f; padding: .03in .06in; display: flex; flex-direction: column; justify-content: space-between; }
        .card p { margin: 0; line-height: 1.15; overflow-wrap: anywhere; }
        .top { display: flex; gap: .05in; align-items: center; justify-content: center; font-size: 7pt; }
        .top img { max-height: .3in; max-width: .8in; }
        .name { font-size: 12pt; font-weight: bold; }
        .what { font-size: 8.5pt; }
        .small { font-size: 6pt; color: #55534d; font-family: system-ui, sans-serif; }
        .foot { display: flex; justify-content: space-between; align-items: flex-end; gap: .06in; text-align: start; }
        .foot svg { width: .46in; height: .46in; flex: none; }
        /* On plain paper or card stock: the marks show where to cut before laminating. */
        .cut { width: 3.5in; margin: 0 auto; outline: .5pt dashed #777; outline-offset: 0; }
        @page { {!! $sheet ? 'size: letter portrait; margin: .75in;' : 'size: 85.6mm 53.98mm; margin: 0;' !!} }
        @media print { body { background: #fff; padding: 0; } .tools { display: none; } .card { margin: {{ $sheet ? '0 auto' : '0' }}; } * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    <div class="tools">
        <button type="button" onclick="print()">{{ __('Print or save as PDF') }}</button>
        @if ($sheet)<a href="{{ $certificate->url() }}?as=card">{{ __('For a card printer') }}</a>@else<a href="{{ $certificate->url() }}?as=sheet">{{ __('On a letter page, to cut out') }}</a>@endif
        <a href="{{ $certificate->url() }}">{{ __('Full-page certificate') }}</a>
    </div>
    <div @class(['cut' => $sheet])>
        <main class="card">
            <div class="edge">
                <div class="top">@if ($words['logo'])<img src="{{ $words['logo'] }}" alt="">@endif<p>{{ $words['organization'] }}<br><strong>{{ $words['heading'] }}</strong></p></div>
                <p class="name">{{ $certificate->name }}</p>
                <p class="what">{{ $certificate->shownTitle() }}</p>
                <div class="foot">
                    <p class="small">{{ __('Number :code', ['code' => $certificate->code]) }}<br>{{ $certificate->issued_at->translatedFormat('j F Y') }}@if ($words['signer'])<br>{{ $words['signer'] }}@endif</p>
                    {!! $code !!}
                </div>
            </div>
        </main>
    </div>
</body>
</html>
