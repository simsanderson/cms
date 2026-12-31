<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Languages::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Transcript') }} - {{ $student->name }}</title>
    @include('theme-switch')
    <style>
        body { margin: 0; padding: 1rem; font-family: system-ui, sans-serif; background: light-dark(#e9e7e2, #16161a); color: light-dark(#1c1b19, #ececec); }
        .tools { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: center; margin-bottom: 1rem; }
        .tools a, .tools button { font: inherit; color: inherit; background: none; border: 1px solid currentColor; border-radius: .375rem; padding: .4rem .9rem; text-decoration: none; cursor: pointer; }
        /* Paper is white whatever the screen is set to. */
        .paper { box-sizing: border-box; max-width: 52rem; margin: 0 auto; background: #fff; color: #1c1b19; padding: clamp(1rem, 5vw, 3rem); overflow-x: auto; }
        h1 { font-size: 1.6rem; margin: 0; } h2 { font-size: 1.05rem; margin: 1.75rem 0 .5rem; }
        .who { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 1rem; border-bottom: 2px solid #1c1b19; padding-bottom: .75rem; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { text-align: start; padding: .35rem .5rem; border-bottom: 1px solid #d8d5cc; vertical-align: top; }
        td.number, th.number { text-align: end; width: 5rem; }
        .sum { font-size: .9rem; margin: .5rem 0 0; }
        .total { margin-top: 2rem; border-top: 2px solid #1c1b19; padding-top: .75rem; font-weight: 600; }
        .foot { font-size: .8rem; color: #55534d; margin-top: 2rem; }
        @page { size: letter; margin: .6in; }
        @media print { body { background: #fff; padding: 0; } .tools { display: none; } .paper { max-width: none; padding: 0; } tr { break-inside: avoid; } }
    </style>
</head>
<body>
    <div class="tools">
        <button type="button" onclick="print()">{{ __('Print or save as PDF') }}</button>
        <a href="{{ $back }}">{{ __('Back') }}</a>
    </div>
    <main class="paper">
        <div class="who">
            <div><h1>{{ __('Transcript') }}</h1><div>{{ \App\Support\Own::t(\App\Models\Setting::group('certificate')['organization'] ?? null) ?: config('app.name') }}</div></div>
            <div><strong>{{ $student->name }}</strong><br>{{ $student->number }}</div>
        </div>
        @forelse ($record['terms'] as $term)
            <h2>{{ $term['name'] }}</h2>
            <table>
                <thead><tr><th>{{ __('Class') }}</th><th class="number">{{ __('Credits') }}</th><th class="number">{{ __('Grade') }}</th></tr></thead>
                <tbody>
                    @foreach ($term['grades'] as $grade)
                        <tr><td>{{ $grade->title }}</td><td class="number">{{ $grade->credits ?: '' }}</td><td class="number">{{ $grade->grade }}</td></tr>
                    @endforeach
                </tbody>
            </table>
            <p class="sum">{{ __('Credits earned: :count', ['count' => $term['earned']]) }}@if ($term['average'] !== null) · {{ __('Grade average: :number', ['number' => number_format($term['average'], 2)]) }}@endif</p>
        @empty
            <p>{{ __('No final grades yet.') }}</p>
        @endforelse
        <p class="total">{{ __('Credits earned: :count', ['count' => $record['earned']]) }}@if ($record['average'] !== null) · {{ __('Overall grade average: :number', ['number' => number_format($record['average'], 2)]) }}@endif</p>
        <p class="foot">{{ __('Printed :date. P passed, I incomplete, W withdrawn.', ['date' => now()->translatedFormat('j F Y')]) }}</p>
    </main>
</body>
</html>
