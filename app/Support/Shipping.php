<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The ways this site sends things. A way with countries is offered only there; ways with none
 * are for everywhere not named. A way may be for one shipping class only, offered when the cart
 * holds something of it. With no ways set up, nothing is charged for sending.
 */
class Shipping
{
    /** @return list<array{name: string, price: int, extra: int, free_over: ?int, countries: list<string>, only?: string}> */
    public static function methods(): array
    {
        return Setting::group('store')['shipping'] ?? [];
    }

    /** @return list<array{name: string, price: int}> what each way costs for this much, to there */
    public static function for(string $country, int $items, int $subtotal, array $classes = []): array
    {
        $held = array_map(mb_strtolower(...), array_filter($classes));
        $methods = collect(self::methods())->filter(fn (array $one) => ($one['only'] ?? '') === '' || in_array(mb_strtolower($one['only']), $held, true));
        $there = $methods->filter(fn (array $one) => in_array($country, $one['countries'], true));

        if ($there->isEmpty()) {
            $there = $methods->filter(fn (array $one) => $one['countries'] === []);
        }

        return $there->map(fn (array $one) => [
            'name' => $one['name'],
            'price' => $one['free_over'] !== null && $subtotal >= $one['free_over'] ? 0 : $one['price'] + $one['extra'] * max(0, $items - 1),
        ])->values()->all();
    }
}
