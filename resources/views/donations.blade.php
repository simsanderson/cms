<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('Donations in :year', ['year' => $year]) }}</title>
    <style>
        body { font: 1rem/1.5 system-ui, sans-serif; max-width: 40rem; margin: 2rem auto; padding: 0 1rem; color: #18181b; background: #fff; }
        table { width: 100%; border-collapse: collapse; margin: 1.5rem 0; }
        th, td { border-bottom: 1px solid #d4d4d8; padding: .4rem .25rem; text-align: start; }
        td:last-child, th:last-child { text-align: end; }
        button { font: inherit; padding: .4rem 1rem; }
        @media print { .no-print { display: none; } }
        @media (prefers-color-scheme: dark) { body { color: #fafafa; background: #18181b; } }
    </style>
</head>
<body>
    <h1>{{ config('app.name') }}</h1>
    <h2>{{ __('Donations in :year', ['year' => $year]) }}</h2>
    <p>{{ $person->name }}<br>{{ $person->email }}</p>
    @if ($lines->isEmpty())
        <p>{{ __('No donations are recorded for this year.') }}</p>
    @else
        <table>
            <thead><tr><th>{{ __('Date') }}</th><th>{{ __('What') }}</th><th>{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @foreach ($lines as $line)
                    <tr><td>{{ $line['at']->translatedFormat('j M Y') }}</td><td>{{ $line['what'] }}</td><td>{{ \App\Support\Money::show($line['amount'], $line['currency']) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot>
                @foreach ($lines->groupBy('currency') as $currency => $some)
                    <tr><th colspan="2">{{ __('Total') }}</th><th>{{ \App\Support\Money::show((int) $some->sum('amount'), $currency) }}</th></tr>
                @endforeach
            </tfoot>
        </table>
    @endif
    <p class="no-print"><button type="button" onclick="window.print()">{{ __('Print') }}</button></p>
</body>
</html>
