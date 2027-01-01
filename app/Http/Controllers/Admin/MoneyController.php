<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Money\Report;
use App\Support\Csv;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

/** What came in, month by month and from where. */
class MoneyController extends Controller
{
    public function index(Request $request)
    {
        $year = $this->year($request);
        $from = Carbon::create($year)->startOfYear();
        $lines = Report::lines($from, $from->copy()->endOfYear());
        $sources = Report::sources();

        return Inertia::render('money', [
            'year' => $year,
            'tables' => $lines->groupBy('currency')->map(function ($lines, string $currency) use ($sources) {
                $used = array_values(array_filter(array_keys($sources), fn (string $key) => $lines->contains('source', $key)));
                $show = fn ($some) => $some->isEmpty() ? '' : Money::show((int) $some->sum('amount'), $currency);

                return [
                    'currency' => $currency,
                    'sources' => array_map(fn (string $key) => $sources[$key], $used),
                    'months' => $lines->groupBy(fn (array $line) => $line['at']->month)->sortKeys()->map(fn ($month, int $number) => [
                        'name' => Carbon::create(2000, $number)->translatedFormat('F'),
                        'cells' => array_map(fn (string $key) => $show($month->where('source', $key)), $used),
                        'total' => $show($month),
                    ])->values(),
                    'cells' => array_map(fn (string $key) => $show($lines->where('source', $key)), $used),
                    'total' => $show($lines),
                ];
            })->values(),
        ]);
    }

    public function download(Request $request)
    {
        $year = $this->year($request);
        $from = Carbon::create($year)->startOfYear();
        $sources = Report::sources();

        return Csv::download("money-{$year}.csv", [__('Date'), __('From'), __('What'), __('Name'), __('Email'), __('Amount'), __('Currency')],
            Report::lines($from, $from->copy()->endOfYear())->map(fn (array $line) => [
                $line['at']->format('Y-m-d'), $sources[$line['source']] ?? $line['source'], $line['what'], $line['name'], $line['email'],
                Money::typed($line['amount'], $line['currency']), $line['currency'],
            ]));
    }

    private function year(Request $request): int
    {
        return min((int) now()->year, max(2000, (int) $request->query('year', now()->year)));
    }
}
