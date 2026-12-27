<?php

namespace App\Support;

use App\Models\Order;
use App\Services\Usps;
use Illuminate\Support\Collection;

/**
 * Pirate Ship has no connection a site like ours can use, but it takes a spreadsheet of who to
 * send to, and tracking numbers can be brought back the same way.
 */
class PirateShip
{
    public const COLUMNS = ['Order ID', 'Name', 'Email', 'Phone', 'Address Line 1', 'Address Line 2', 'City', 'State', 'Zip', 'Country', 'Weight (oz)', 'Length', 'Width', 'Height', 'Items'];

    /** @param Collection<int, Order> $orders */
    public static function sheet(Collection $orders): string
    {
        $box = Usps::options();
        $out = fopen('php://temp', 'r+');
        fputcsv($out, self::COLUMNS, escape: '');

        foreach ($orders as $order) {
            $address = $order->address ?? [];
            $goods = $order->items->where('kind', 'physical');
            // A weight that is not all known is left for Pirate Ship to ask.
            $weight = $goods->every(fn ($item) => (float) $item->weight > 0)
                ? round($box['packing'] + $goods->sum(fn ($item) => (float) $item->weight * $item->quantity), 2) : '';

            fputcsv($out, array_map(self::harmless(...), [
                $order->number(), $order->name, $order->email, $order->phone, $address['line1'] ?? '', $address['line2'] ?? '',
                $address['city'] ?? '', Regions::code($address['country'] ?? '', $address['region'] ?? ''), $address['postcode'] ?? '', $address['country'] ?? '',
                $weight, $box['length'], $box['width'], $box['height'],
                $goods->map(fn ($item) => $item->quantity.' x '.$item->label())->implode('; '),
            ]), escape: '');
        }

        rewind($out);

        return stream_get_contents($out);
    }

    /** What a buyer typed must not run as a formula when the file is opened. */
    private static function harmless(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && str_contains("=+-@\t\r", $value[0]) ? "'".$value : $value;
    }

    /**
     * Order numbers and tracking numbers from what was pasted: two on a line, or a whole export
     * with headings that name them.
     *
     * @return array<int, string> order number => tracking number
     */
    public static function tracking(string $pasted): array
    {
        $lines = array_values(array_filter(preg_split('/\R/', trim($pasted)), fn (string $line) => trim($line) !== ''));

        if ($lines === []) {
            return [];
        }

        $delimiter = str_contains($lines[0], "\t") ? "\t" : ',';
        $rows = array_map(fn (string $line) => array_map(fn ($cell) => trim((string) $cell, " '"), str_getcsv($line, $delimiter, '"', '')), $lines);
        $number = 0;
        $tracking = 1;

        $heading = fn (string $pattern) => array_key_first(preg_grep($pattern, $rows[0]));

        if (($column = $heading('/tracking/i')) !== null) {
            $tracking = $column;
            $number = $heading('/order/i');
            array_shift($rows);

            if ($number === null) {
                return [];
            }
        }

        $found = [];

        foreach ($rows as $row) {
            $order = ltrim($row[$number] ?? '', '#');

            if (ctype_digit($order) && filled($row[$tracking] ?? null)) {
                $found[(int) $order] = mb_substr($row[$tracking], 0, 200);
            }
        }

        return $found;
    }
}
