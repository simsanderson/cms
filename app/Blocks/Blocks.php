<?php

namespace App\Blocks;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * A page's blocks: a list of ['id', 'type', 'props', 'style', 'slots'], where slots hold more
 * blocks. Our own shape, so the editor can be changed without touching what is written.
 */
class Blocks
{
    public const MAX = 200;

    public const DEPTH = 4;

    public const ITEMS = 30;

    public const DEVICES = ['desktop', 'tablet', 'phone'];

    /** What can be set for each block on each screen size. Only these words ever reach a class name. */
    public const STYLE = [
        'space' => ['none', 'small', 'medium', 'large', 'huge'],
        'align' => ['start', 'center', 'end'],
        'background' => ['none', 'panel', 'tint', 'accent', 'dark'],
        'width' => ['content', 'wide', 'full'],
        'columns' => ['1', '2', '3', '4'],
        'hide' => ['yes', 'no'],
    ];

    private const CLASSES = ['space' => 's', 'align' => 'a', 'background' => 'bg', 'width' => 'w', 'columns' => 'c', 'hide' => 'h'];

    private const LENGTHS = ['text' => 300, 'textarea' => 5000, 'rich' => 100000, 'url' => 500, 'image' => 500, 'file' => 500, 'form' => 100];

    private const TYPES = [
        Types\Section::class, Types\Columns::class, Types\Slideshow::class, Types\Gallery::class, Types\Divider::class, Types\Quote::class,
        Types\Heading::class, Types\Text::class, Types\Image::class, Types\Buttons::class, Types\Video::class, Types\Audio::class, Types\Document::class,
        Types\Hero::class, Types\Give::class, Types\Products::class, Types\Courses::class, Types\CourseSearch::class, Types\Steps::class, Types\Cards::class, Types\Team::class, Types\Stories::class,
        Types\Questions::class, Types\Downloads::class, Types\Numbers::class, Types\HelpLine::class, Types\Times::class,
        Types\FormBlock::class, Types\SignupForm::class, Types\NewsFront::class, Types\AdSpot::class, Types\NewsletterSignup::class, Types\LatestPosts::class, Types\UpcomingEvents::class, Types\LatestSermons::class, Types\Site\SearchBox::class,
        Types\Site\PageTitle::class, Types\Site\PageImage::class, Types\Site\PageContent::class,
        Types\Site\SiteName::class, Types\Site\MainMenu::class, Types\Site\HeaderButtons::class, Types\Site\SearchLink::class,
        Types\Site\LanguageSwitch::class, Types\Site\ThemeToggle::class, Types\Site\MemberNumber::class,
        Types\Site\FooterMenu::class, Types\Site\Copyright::class,
        Types\Site\PostDate::class, Types\Site\PostList::class, Types\Site\SearchResults::class,
        Types\Site\ProductList::class, Types\Site\ProductPictures::class, Types\Site\ProductPrice::class, Types\Site\CartLink::class, Types\Site\CheckoutSteps::class,
    ];

    /** @return array<string, Block> */
    public static function all(): array
    {
        static $all;

        return $all ??= collect(self::TYPES)->map(fn (string $class) => new $class)->keyBy(fn (Block $block) => $block->key())->all();
    }

    /** What the editors need to know, in the reader's language. */
    public static function describe(?string $template = null): array
    {
        return array_values(array_map(fn (Block $block) => [
            'key' => $block->key(), 'label' => $block->label(), 'group' => $block->group(),
            'fields' => $block->fields(), 'slots' => $block->slots(),
        ], array_filter(self::all(), fn (Block $block) => $block->where() === [] || in_array($template, $block->where(), true))));
    }

    /** Whether a block of this kind is anywhere in there. */
    public static function has(array $blocks, string $type): bool
    {
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) === $type) {
                return true;
            }

            foreach ($block['slots'] ?? [] as $inside) {
                if (self::has($inside, $type)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Takes what came in and gives back only what a block may hold.
     *
     * @return list<array<string, mixed>>
     */
    public static function clean(mixed $blocks): array
    {
        $count = 0;
        $seen = [];

        return self::cleanList($blocks, 1, $count, $seen);
    }

    private static function cleanList(mixed $blocks, int $depth, int &$count, array &$seen): array
    {
        $clean = [];

        foreach (is_array($blocks) ? $blocks : [] as $one) {
            $type = is_array($one) && is_string($one['type'] ?? null) ? (self::all()[$one['type']] ?? null) : null;

            if (! $type || $depth > self::DEPTH || $count >= self::MAX) {
                continue;
            }

            $count++;
            $id = $one['id'] ?? '';
            $id = is_string($id) && preg_match('/^[A-Za-z0-9-]{6,60}$/', $id) && ! isset($seen[$id]) ? $id : Str::lower(Str::random(10));
            $seen[$id] = true;
            $block = ['id' => $id, 'type' => $type->key(), 'props' => self::cleanProps($type->fields(), $one['props'] ?? []), 'style' => self::cleanStyle($one['style'] ?? [])];

            foreach ($type->slots() as $slot) {
                $block['slots'][$slot] = self::cleanList($one['slots'][$slot] ?? [], $depth + 1, $count, $seen);
            }

            $clean[] = $block;
        }

        return $clean;
    }

    private static function cleanProps(array $fields, mixed $props): array
    {
        $props = is_array($props) ? $props : [];
        $clean = [];

        foreach ($fields as $field) {
            $value = $props[$field['name']] ?? null;
            $clean[$field['name']] = match ($field['type']) {
                'items' => array_values(array_map(fn ($item) => self::cleanProps($field['fields'], $item),
                    array_slice(array_filter(is_array($value) ? $value : [], 'is_array'), 0, self::ITEMS))),
                'select' => is_scalar($value) && isset($field['options'][(string) $value]) ? (string) $value : $field['default'],
                'url', 'image', 'file' => self::safeUrl($value),
                default => is_string($value) ? mb_substr($value, 0, self::LENGTHS[$field['type']] ?? 300) : '',
            };
        }

        return $clean;
    }

    /** A web address, a path on this site, an email, a phone number or a place on the page. Nothing that runs. */
    public static function safeUrl(mixed $url): string
    {
        $url = is_string($url) ? trim($url) : '';

        return strlen($url) <= self::LENGTHS['url'] && preg_match('~^(?:https?://|mailto:|tel:|\#|/(?![/\\\\]))[^\s<>"\\\\]*$~i', $url) ? $url : '';
    }

    private static function cleanStyle(mixed $style): array
    {
        $clean = [];

        foreach (self::DEVICES as $device) {
            foreach (self::STYLE as $name => $allowed) {
                $value = $style[$device][$name] ?? null;

                if (is_scalar($value) && in_array((string) $value, $allowed, true)) {
                    $clean[$device][$name] = (string) $value;
                }
            }
        }

        return $clean;
    }

    /** The class names for one block's style. */
    public static function classes(array $style): string
    {
        $classes = [];

        foreach (['desktop' => '', 'tablet' => 't-', 'phone' => 'p-'] as $device => $prefix) {
            foreach ($style[$device] ?? [] as $name => $value) {
                if (isset(self::CLASSES[$name]) && in_array($value, self::STYLE[$name], true)) {
                    $classes[] = $prefix.self::CLASSES[$name].'-'.$value;
                }
            }
        }

        return implode(' ', $classes);
    }

    /** How many blocks there are, those inside others too. */
    public static function count(mixed $blocks): int
    {
        $count = 0;

        foreach (is_array($blocks) ? $blocks : [] as $block) {
            $count++;

            foreach (is_array($block['slots'] ?? null) ? $block['slots'] : [] as $inside) {
                $count += self::count($inside);
            }
        }

        return $count;
    }

    /**
     * The blocks as the page shows them.
     *
     * @param  array<string, string>  $words  translations by path, laid over what was written
     * @param  bool  $editing  for the builder: each piece of wording is marked so it can be typed over
     */
    public static function render(?array $blocks, array $words = [], bool $editing = false): string
    {
        return implode('', array_map(fn (array $block) => self::draw($block, $editing), self::clean(self::translated($blocks ?? [], $words))));
    }

    private static function draw(array $block, bool $editing): string
    {
        $type = self::all()[$block['type']];

        if (! $editing && $type->isEmpty($block['props'])) {
            return '';
        }

        $slots = [];

        foreach ($type->slots() as $slot) {
            $slots[$slot] = implode('', array_map(fn (array $child) => self::draw($child, $editing), $block['slots'][$slot]));
        }

        $inner = view('blocks.'.$type->key(), [
            'p' => $block['props'], 'slots' => $slots, 'editing' => $editing,
            // What is left empty is not shown, except where it can be typed into.
            'show' => fn (mixed $value): bool => $editing || filled($value),
            'at' => fn (string $path): Htmlable => new HtmlString($editing ? ' data-edit="'.e($path).'" data-label="'.e(self::labelAt($type, $path)).'"' : ''),
            // A picture that can be changed by pressing it in the builder.
            'picture' => fn (string $path): Htmlable => new HtmlString($editing ? ' data-picture="'.e($path).'"' : ''),
        ] + $type->data($block['props']))->render();
        // Nothing to show takes no room.
        if (! $editing && $slots === [] && trim($inner) === '') {
            return '';
        }

        if ($type->bare($block['props']) && self::classes($block['style']) === '') {
            return $inner;
        }

        $columns = $type->key() === 'columns' ? ' columns-'.$block['props']['count'] : '';

        // The name lets a site's own CSS pick out one block.
        return '<div class="'.trim('blk blk-'.$type->key().$columns.' '.self::classes($block['style'])).'" data-block="'.$block['id'].'"><div class="in">'.$inner.'</div></div>';
    }

    /** What the field at "title" or "items.2.text" is called. */
    private static function labelAt(Block $type, string $path): string
    {
        $parts = explode('.', $path);
        $field = collect($type->fields())->firstWhere('name', $parts[0]);
        $field = count($parts) === 3 ? collect($field['fields'] ?? [])->firstWhere('name', $parts[2]) : $field;

        return (string) ($field['label'] ?? '');
    }

    /**
     * Every piece of wording in the blocks, by where it is: "id.field" or "id.field.2.sub".
     *
     * @return array<string, string>
     */
    public static function words(?array $blocks): array
    {
        $words = [];
        $blocks ??= [];
        self::walk($blocks, function (string $path, string $value) use (&$words) {
            if (filled($value)) {
                $words[$path] = $value;
            }
        });

        return $words;
    }

    private static function translated(array $blocks, array $words): array
    {
        if ($words !== []) {
            self::walk($blocks, function (string $path, string &$value) use ($words) {
                if (filled($words[$path] ?? null)) {
                    $value = (string) $words[$path];
                }
            });
        }

        return $blocks;
    }

    /** Calls $do with each text, which it may change. */
    private static function walk(array &$blocks, callable $do): void
    {
        foreach ($blocks as &$block) {
            $type = self::all()[$block['type'] ?? ''] ?? null;

            if (! $type) {
                continue;
            }

            foreach ($type->fields() as $field) {
                $name = $field['name'];

                if ($field['type'] === 'items') {
                    foreach ($block['props'][$name] ?? [] as $i => $item) {
                        foreach ($field['fields'] as $sub) {
                            if (in_array($sub['type'], ['text', 'textarea', 'rich'], true) && is_string($item[$sub['name']] ?? null)) {
                                $do("{$block['id']}.$name.$i.{$sub['name']}", $block['props'][$name][$i][$sub['name']]);
                            }
                        }
                    }
                } elseif (in_array($field['type'], ['text', 'textarea', 'rich'], true) && is_string($block['props'][$name] ?? null)) {
                    $do("{$block['id']}.$name", $block['props'][$name]);
                }
            }

            foreach ($type->slots() as $slot) {
                if (isset($block['slots'][$slot])) {
                    self::walk($block['slots'][$slot], $do);
                }
            }
        }
    }

    /** Every text in the blocks passed through $change, addresses and all: for moving files. */
    public static function rewrite(?array $blocks, callable $change): ?array
    {
        if ($blocks === null) {
            return null;
        }

        array_walk_recursive($blocks, function (&$value, $key) use ($change) {
            if (is_string($value) && ! in_array($key, ['id', 'type'], true)) {
                $value = $change($value, (string) $key);
            }
        });

        return $blocks;
    }
}
