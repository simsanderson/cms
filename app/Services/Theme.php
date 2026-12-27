<?php

namespace App\Services;

/**
 * A theme's design choices, kept in one file (themes/{name}/theme.json) and given to the
 * public pages as CSS variables: color.accent is var(--color-accent). Each colour is a
 * pair, light then dark. See docs/THEMING.md.
 */
class Theme
{
    /** What a value may look like, by group. Anything else never reaches a page. */
    private const SHAPES = [
        'color' => '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i',
        'font' => '/^[\p{L}0-9 ,\'"_-]+$/u',
        'text' => '/^[0-9]*\.?[0-9]+(?:rem|em|px|%)?$/',
        'space' => '/^(?:0|[0-9]*\.?[0-9]+(?:rem|em|px))$/',
        'width' => '/^[0-9]*\.?[0-9]+(?:rem|em|px|ch|%)$/',
        'corner' => '/^(?:0|[0-9]*\.?[0-9]+(?:rem|em|px))$/',
        'shadow' => '/^(?:none|[0-9a-f#. -]+(?:(?:rem|em|px)[0-9a-f#. -]*)*)$/i',
        'button' => '/^[0-9. ]+(?:(?:rem|em|px)[0-9. ]*)*$/',
    ];

    public static function path(string $name = 'plain'): string
    {
        return base_path("themes/$name/theme.json");
    }

    /** @return array<string, mixed> */
    public static function read(string $name = 'plain'): array
    {
        return once(fn () => json_decode((string) file_get_contents(self::path($name)), true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * What is wrong with a set of tokens, one entry for each bad or unknown name.
     *
     * @return list<string>
     */
    public static function problems(array $theme): array
    {
        $bad = [];

        foreach (array_diff_key($theme, ['name' => 1]) as $group => $values) {
            if (! isset(self::SHAPES[$group]) || ! is_array($values)) {
                $bad[] = (string) $group;

                continue;
            }

            foreach ($values as $key => $value) {
                if (! self::fits($group, $key, $value)) {
                    $bad[] = "$group.$key";
                }
            }
        }

        return $bad;
    }

    private static function fits(string $group, int|string $key, mixed $value): bool
    {
        if (! preg_match('/^[a-z0-9-]+$/', (string) $key)) {
            return false;
        }

        $values = $group === 'color' ? (is_array($value) && count($value) === 2 ? $value : [null]) : [$value];

        foreach ($values as $one) {
            if (! is_string($one) || strlen($one) > 200 || ! preg_match(self::SHAPES[$group], $one)) {
                return false;
            }
        }

        return true;
    }

    /** The variables for a page's <style>. A value that does not fit is left out. */
    public static function css(?array $theme = null): string
    {
        $theme ??= self::read();
        $plain = $both = '';

        foreach (array_intersect_key($theme, self::SHAPES) as $group => $values) {
            foreach (is_array($values) ? $values : [] as $key => $value) {
                if (! self::fits($group, $key, $value)) {
                    continue;
                }

                if ($group === 'color') {
                    $plain .= "--color-$key:$value[0];";
                    $both .= "--color-$key:light-dark($value[0],$value[1]);";
                } else {
                    $plain .= "--$group-$key:$value;";
                }
            }
        }

        // The light colours first, for a browser too old to know light-dark().
        return ":root{color-scheme:light dark;$plain}@supports (color:light-dark(#000,#fff)){:root{{$both}}}";
    }

    /** One colour for places that take a single value, such as the browser's own bar. */
    public static function color(string $name, bool $dark = false): string
    {
        return self::read()['color'][$name][(int) $dark];
    }
}
