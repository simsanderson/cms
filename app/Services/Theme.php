<?php

namespace App\Services;

use Throwable;

/**
 * A theme's design choices, kept in one file (themes/{name}/theme.json) and given to the
 * public pages as CSS variables: color.accent is var(--color-accent). Each colour is a
 * pair, light then dark. Under "styles", a variation changes only what differs from the rest.
 *
 * Over the theme lie the site's own changes, kept in the database so that an update never
 * touches them, and over those one page's. Each layer holds only what it changes.
 * See docs/THEMING.md.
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

    /** What a site or a page may change. */
    private const EDITABLE = [
        'color' => ['background', 'text', 'muted', 'surface', 'tint', 'link', 'accent', 'on-accent', 'surround', 'footer', 'on-footer', 'header', 'on-header', 'dark', 'on-dark'],
        'font' => ['body', 'heading'],
        'text' => ['size', 'h1', 'h2', 'h3', 'line'],
        'width' => ['content', 'wide', 'page', 'header'],
        'corner' => ['small', 'large'],
        'button' => ['corner', 'weight'],
    ];

    /** @return list<array{group: string, key: string, label: string}> */
    public static function fields(): array
    {
        $labels = [
            'color' => [__('Page background'), __('Text'), __('Quiet text'), __('Cards and menus'), __('Shaded rows'), __('Links'), __('Buttons'), __('Words on buttons'), __('Around the page'), __('Footer'), __('Words in the footer'), __('Header'), __('Words in the header'), __('Dark sections'), __('Words on dark sections')],
            'font' => [__('Text font'), __('Heading font')],
            'text' => [__('Text size'), __('Largest heading'), __('Middle heading'), __('Small heading'), __('Line height')],
            'width' => [__('Width of the writing'), __('Width of wide rows'), __('Width of the whole page'), __('Width of the header and footer')],
            'corner' => [__('Small corners'), __('Large corners')],
            'button' => [__('Button corners'), __('Button text weight')],
        ];
        $fields = [];

        foreach (self::EDITABLE as $group => $keys) {
            foreach ($keys as $i => $key) {
                $fields[] = ['group' => $group, 'key' => $key, 'label' => $labels[$group][$i]];
            }
        }

        return $fields;
    }

    /**
     * Only what may be changed, and only values that fit. A colour is [light, dark], where
     * either may be left as it is (null).
     *
     * @param  list<string>  $bad  filled with "group.key" for each value that did not fit
     * @return array<string, array<string, mixed>>
     */
    public static function clean(mixed $design, array &$bad = []): array
    {
        $clean = [];

        foreach (self::EDITABLE as $group => $keys) {
            foreach ($keys as $key) {
                $value = $design[$group][$key] ?? null;
                $sent = $group === 'color' ? [$value[0] ?? null, $value[1] ?? null] : [$value];
                $sent = array_map(fn ($one) => $one === '' ? null : $one, $sent);

                foreach ($sent as $i => $one) {
                    if ($one !== null && (! is_string($one) || strlen($one) > 200 || ! preg_match(self::SHAPES[$group], $one))) {
                        $bad[] = "$group.$key";
                        $sent[$i] = null;
                    }
                }

                if (array_filter($sent, fn ($one) => $one !== null) !== []) {
                    $clean[$group][$key] = $group === 'color' ? $sent : $sent[0];
                }
            }
        }

        return $clean;
    }

    /** One layer of changes laid over what is under it. */
    public static function layer(array $under, mixed $changes): array
    {
        foreach (self::clean($changes) as $group => $values) {
            foreach ($values as $key => $value) {
                // A newer theme may no longer have what the site changed: the change still counts.
                $under[$group][$key] = $group === 'color'
                    ? [$value[0] ?? $under[$group][$key][0] ?? $value[1], $value[1] ?? $under[$group][$key][1] ?? $value[0]]
                    : $value;
            }
        }

        return $under;
    }

    /** The site's own changes to its theme. */
    public static function site(): array
    {
        try {
            return self::clean(Design::shown('look')['design']);
        } catch (Throwable) {
            return []; // not set up yet
        }
    }

    /** What a public page wears: the theme in the chosen style, the site's changes, then the page's. */
    public static function current(?array $page = null): array
    {
        return self::layer(self::layer(self::style(), self::site()), $page);
    }

    public static function path(string $name = 'plain', string $file = 'theme.json'): string
    {
        return base_path("themes/$name/$file");
    }

    /** @return array<string, mixed> */
    public static function read(?string $name = null): array
    {
        $name ??= self::name();

        return once(fn () => json_decode((string) file_get_contents(self::path($name)), true, flags: JSON_THROW_ON_ERROR));
    }

    /** Every theme shipped, the plain one first. @return array<string, array{name: string, description: string}> */
    public static function themes(): array
    {
        $known = [
            'plain' => [__('Plain'), __('Simple and quiet, for any site.')],
            'church' => [__('Church'), __('Warm and steady: the next event, sermons, service times and donations.')],
            'recovery' => [__('Recovery ministry'), __('Hopeful and calm: a help line always in reach, steps and weekly meetings.')],
            'nonprofit' => [__('Nonprofit'), __('Bold: one clear call, three ways in, numbers and stories.')],
            'store' => [__('Store'), __('Clean and roomy, with the products in front.')],
            'school' => [__('School and courses'), __('Clear and orderly, with courses in front.')],
        ];

        return array_map(fn (array $one) => ['name' => $one[0], 'description' => $one[1]], array_filter($known, fn (string $key) => is_file(self::path($key)), ARRAY_FILTER_USE_KEY));
    }

    /** The theme this site wears. */
    public static function name(): string
    {
        try {
            $name = (string) (Design::shown('look')['theme'] ?? '');
        } catch (Throwable) {
            return self::BASE; // not set up yet
        }

        return preg_match('/^[a-z0-9-]+$/', $name) && is_file(self::path($name)) ? $name : self::BASE;
    }

    /** The plain theme's name, and the key of every theme's own look, under which its variations are listed. */
    public const BASE = 'plain';

    /** @return array<string, string> key => name shown */
    public static function styles(?string $theme = null): array
    {
        $theme ??= self::name();
        $known = [
            'ocean' => __('Ocean'), 'forest' => __('Forest'), 'plum' => __('Plum'), 'parchment' => __('Parchment'),
            'wine' => __('Wine'), 'slate' => __('Slate'), 'sunrise' => __('Sunrise'), 'teal' => __('Teal'), 'ink' => __('Ink'), 'berry' => __('Berry'), 'navy' => __('Navy'),
        ];
        $names = [self::BASE => $theme === self::BASE ? __('Plain') : __('As designed')];

        foreach (self::read($theme)['styles'] ?? [] as $key => $style) {
            $names[$key] = $known[$key] ?? (string) ($style['name'] ?? $key);
        }

        return $names;
    }

    /** The theme's own layout rules, beyond what its values can say. */
    public static function sheet(): string
    {
        $file = self::path(self::name(), 'style.css');

        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    /** The style this site has chosen, or the theme's own look. */
    public static function chosen(): string
    {
        try {
            $key = Design::shown('look')['style'];
        } catch (Throwable) {
            return self::BASE; // not set up yet
        }

        return isset(self::read()['styles'][$key]) ? $key : self::BASE;
    }

    /** @return array<string, mixed> the theme's tokens with one style's changes laid over them */
    public static function style(?string $key = null, ?string $name = null): array
    {
        $theme = self::read($name);
        $changes = $theme['styles'][$key ?? ($name === null ? self::chosen() : self::BASE)] ?? [];
        unset($theme['styles'], $changes['name']);

        return array_replace_recursive($theme, $changes);
    }

    /**
     * What is wrong with a set of tokens, one entry for each bad or unknown name.
     *
     * @return list<string>
     */
    public static function problems(array $theme): array
    {
        $bad = [];

        foreach (array_diff_key($theme, ['name' => 1, 'styles' => 1]) as $group => $values) {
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
        $theme ??= self::current();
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
        return self::current()['color'][$name][(int) $dark];
    }
}
