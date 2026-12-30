<?php

namespace App\Services;

use App\Blocks\Blocks;
use App\Support\Money;

/** What differs between two kept versions of something, in words a person can read. */
class Changes
{
    /** Past this many lines a part is shown as replaced rather than matched up line by line. */
    private const MOST = 1200;

    /**
     * @return list<array{label: string, lines: list<array{kind: string, text: string}>}>
     */
    public static function between(array $before, array $after): array
    {
        $changed = [];

        foreach (self::parts($before, $after) as [$label, $old, $new]) {
            if ($old !== $new) {
                $changed[] = ['label' => $label, 'lines' => self::lines($old, $new)];
            }
        }

        return $changed;
    }

    /** @return iterable<array{0: string, 1: list<string>, 2: list<string>}> */
    private static function parts(array $before, array $after): iterable
    {
        $labels = ['title' => __('Title'), 'excerpt' => __('Summary'), 'body' => __('Text'), 'price' => __('Price'), 'was_price' => __('Price before'), 'place' => __('Place'), 'address' => __('Address'), 'video_url' => __('Video')];

        foreach ($labels as $field => $label) {
            $show = fn (array $data) => in_array($field, ['price', 'was_price'], true) && isset($data[$field])
                ? [number_format($data[$field] / 100, 2)] : self::plain($data[$field] ?? '');

            yield [$label, $show($before), $show($after)];
        }

        $words = fn (array $data) => collect(Blocks::words($data['blocks'] ?? null))->flatMap(fn (string $text) => self::plain($text))->values()->all();
        yield [__('Blocks'), $words($before), $words($after)];

        // Blocks moved, added without words, or set differently.
        if ($words($before) === $words($after) && ($before['blocks'] ?? null) != ($after['blocks'] ?? null)) {
            yield [__('Layout'), [], [__('The layout or settings of the blocks changed.')]];
        }

        if (($before['design'] ?? null) != ($after['design'] ?? null)) {
            yield [__('Design'), [], [__('The design changed.')]];
        }

        $languages = array_keys(($before['translations'] ?? []) + ($after['translations'] ?? []));

        foreach ($languages as $code) {
            $all = function (array $data) use ($code) {
                $one = $data['translations'][$code] ?? [];
                unset($one['mark']);

                return collect($one)->flatten()->flatMap(fn ($text) => self::plain($text))->values()->all();
            };

            yield [Languages::AVAILABLE[$code] ?? $code, $all($before), $all($after)];
        }
    }

    /** @return list<string> the words, one line for each paragraph or item */
    private static function plain(mixed $value): array
    {
        $text = preg_replace('~<(br|/p|/div|/li|/h[1-6]|/tr|/blockquote)[^>]*>~i', "\n", (string) $value);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return array_values(array_filter(array_map(fn (string $line) => trim(preg_replace('~\s+~u', ' ', $line)), explode("\n", $text)), 'strlen'));
    }

    /**
     * The lines taken out and put in, with one unchanged line either side so they can be placed.
     *
     * @return list<array{kind: string, text: string}>
     */
    private static function lines(array $old, array $new): array
    {
        $line = fn (string $kind) => fn (string $text) => ['kind' => $kind, 'text' => $text];

        if (count($old) > self::MOST || count($new) > self::MOST) {
            return [...array_map($line('removed'), $old), ...array_map($line('added'), $new)];
        }

        // The longest run of lines both have, in order.
        $n = count($old);
        $m = count($new);
        $same = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $same[$i][$j] = $old[$i] === $new[$j] ? $same[$i + 1][$j + 1] + 1 : max($same[$i + 1][$j], $same[$i][$j + 1]);
            }
        }

        $all = [];

        for ($i = 0, $j = 0; $i < $n || $j < $m;) {
            if ($i < $n && $j < $m && $old[$i] === $new[$j]) {
                $all[] = ['kind' => 'same', 'text' => $old[$i]];
                $i++;
                $j++;
            } elseif ($i < $n && ($j >= $m || $same[$i + 1][$j] >= $same[$i][$j + 1])) {
                $all[] = ['kind' => 'removed', 'text' => $old[$i++]];
            } else {
                $all[] = ['kind' => 'added', 'text' => $new[$j++]];
            }
        }

        return array_values(array_filter($all, fn (array $one, int $at) => $one['kind'] !== 'same'
            || ($all[$at - 1]['kind'] ?? 'same') !== 'same' || ($all[$at + 1]['kind'] ?? 'same') !== 'same', ARRAY_FILTER_USE_BOTH));
    }
}
