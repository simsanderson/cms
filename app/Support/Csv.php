<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** A list to open in a spreadsheet. */
class Csv
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function download(string $name, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads accents as written
            // A spreadsheet runs a cell that starts like a formula, so those are made plain text.
            $safe = fn (mixed $cell) => preg_match('/^[=+\-@\t\r]/', (string) $cell) ? "'".$cell : (string) $cell;
            fputcsv($out, array_map($safe, $headings), escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map($safe, $row), escape: '');
            }
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
