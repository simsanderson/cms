<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Languages::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $words['heading'] }}@unless ($certificate->withdrawn_at) - {{ $certificate->name }}@endunless</title>
    @include('theme-switch')
    <style>
        body { margin: 0; padding: 1rem; font-family: Georgia, 'Times New Roman', serif; background: light-dark(#e9e7e2, #16161a); color: light-dark(#1c1b19, #ececec); }
        .tools { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: center; margin-bottom: 1rem; font-family: system-ui, sans-serif; }
        .tools a, .tools button { font: inherit; color: inherit; background: none; border: 1px solid currentColor; border-radius: .375rem; padding: .4rem .9rem; text-decoration: none; cursor: pointer; }
        /* Paper is white whatever the screen is set to. */
        .paper { box-sizing: border-box; max-width: 60rem; margin: 0 auto; background: #fff; color: #1c1b19; border: .5rem double #8a6d2f; padding: clamp(1.25rem, 5vw, 3.5rem); text-align: center; }
        .paper img.logo { max-height: 6rem; max-width: 60%; }
        h1 { font-size: clamp(1.6rem, 4.5vw, 2.75rem); margin: .5rem 0 1.5rem; font-weight: normal; }
        .organization { font-size: 1.25rem; margin: .5rem 0; }
        .name { font-size: clamp(1.8rem, 5vw, 3rem); border-bottom: 1px solid #8a6d2f; display: inline-block; padding: 0 1.5rem .25rem; margin: .5rem 0 1rem; overflow-wrap: anywhere; }
        .what { font-size: clamp(1.3rem, 3.5vw, 2rem); margin: .75rem 0 2rem; }
        .foot { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 1.5rem; }
        .foot > div { min-width: 12rem; flex: 1; }
        .line { border-top: 1px solid #1c1b19; padding-top: .35rem; }
        .foot img { max-height: 4rem; max-width: 14rem; }
        .check { font-family: system-ui, sans-serif; font-size: .75rem; margin-top: 2rem; color: #55534d; overflow-wrap: anywhere; }
        .gone { text-align: center; font-family: system-ui, sans-serif; margin-top: 3rem; }
        @page { size: letter landscape; margin: .4in; }
        @media print { body { background: #fff; padding: 0; } .tools { display: none; } .paper { max-width: none; } * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
    @if ($certificate->withdrawn_at)
        <p class="gone" role="status">{{ __('This certificate has been withdrawn.') }}</p>
    @else
        <div class="tools">
            <button type="button" onclick="print()">{{ __('Print or save as PDF') }}</button>
            <a href="{{ $certificate->url() }}?as=sheet">{{ __('Wallet card') }}</a>
            <a href="{{ url('/account') }}">{{ __('My account') }}</a>
        </div>
        <main class="paper">
            @if ($words['logo'])<img class="logo" src="{{ $words['logo'] }}" alt="">@endif
            <p class="organization">{{ $words['organization'] }}</p>
            <h1>{{ $words['heading'] }}</h1>
            <p class="name">{{ $certificate->name }}</p>
            <p>{{ $words['statement'] }}</p>
            <p class="what">{{ $certificate->shownTitle() }}</p>
            <div class="foot">
                <div><p class="line">{{ $certificate->issued_at->translatedFormat('j F Y') }}</p></div>
                @if ($words['signer'] || $words['signature'])
                    <div>
                        @if ($words['signature'])<img src="{{ $words['signature'] }}" alt="">@endif
                        <p class="line">{{ $words['signer'] }}@if ($words['signer_title']), {{ $words['signer_title'] }} @endif</p>
                    </div>
                @endif
            </div>
            <p class="check">{{ __('Certificate :code. To check it, visit :url', ['code' => $certificate->code, 'url' => $certificate->url()]) }}</p>
        </main>
    @endif
</body>
</html>
