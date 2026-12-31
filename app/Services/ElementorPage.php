<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * A page made with the Elementor page builder, turned into this system's own blocks, so that it
 * keeps its layout and every piece of it can still be clicked and changed. The old page's style
 * sheet says which parts were centred and what stood behind them.
 */
class ElementorPage
{
    /** @var array<string, string> an element's number to the colour behind it */
    private array $behind = [];

    /** @var array<string, bool> */
    private array $centred = [];

    /** @var callable(string): string where a piece of the old page is found here */
    private $here;

    /** @var callable(string): string a piece of writing with its links and pictures pointing here */
    private $tidy;

    public function __construct(callable $tidy, callable $here, string $css = '')
    {
        $this->tidy = $tidy;
        $this->here = $here;
        $this->read($css);
    }

    public static function made(string $html): bool
    {
        return str_contains($html, 'elementor-widget');
    }

    /** @return list<array<string, mixed>> */
    public function blocks(string $html): array
    {
        $page = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $page->loadHTML('<?xml encoding="utf-8"?><div id="cms-import">'.$html.'</div>', LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $root = $page->getElementById('cms-import');
        $sections = [];

        foreach ($root ? $this->children($root) : [] as $top) {
            $inside = $this->merged($this->inside($top));

            if ($inside === []) {
                continue;
            }

            $sections[] = $this->block('section', [], ['space' => 'huge', 'width' => 'wide'] + $this->background($top), ['content' => $inside]);
        }

        // The first heading is the page's own, so the title is not said twice.
        $headed = false;
        array_walk_recursive($sections, function (&$value, $key) use (&$headed) {
            if ($key === 'level' && ! $headed) {
                [$value, $headed] = ['1', true];
            }
        });

        return $sections;
    }

    /** @return list<array<string, mixed>> what one box of the old page holds */
    private function inside(DOMElement $element): array
    {
        if ($this->widget($element) !== '') {
            return $this->fromWidget($element);
        }

        $columns = $this->columns($element);

        if (count($columns) > 1) {
            $held = array_values(array_filter(array_map(fn (DOMElement $column) => $this->merged($this->inside($column)), $columns)));

            if (count($held) < 2) {
                return $held[0] ?? [];
            }

            if ($cards = $this->cards($held)) {
                return [$cards];
            }

            // Buttons set side by side are one row of buttons.
            if (collect($held)->every(fn (array $column) => count($column) === 1 && $column[0]['type'] === 'buttons')) {
                return [$this->block('buttons', ['items' => array_merge(...array_map(fn (array $column) => $column[0]['props']['items'], $held))], ['align' => 'center'])];
            }

            return array_map(function (array $row) {
                $slots = [];

                foreach ($row as $i => $column) {
                    $slots['col'.($i + 1)] = $column;
                }

                return $this->block('columns', ['count' => (string) max(2, count($row))], [], $slots);
            }, array_chunk($held, 4));
        }

        $blocks = [];

        foreach ($this->children($element) as $child) {
            array_push($blocks, ...$this->inside($child));
        }

        return $blocks;
    }

    /** @return list<DOMElement> the columns of a box, when it is split into them */
    private function columns(DOMElement $element): array
    {
        $children = $this->children($element);

        // The builder wraps a row of columns in a box or two of its own.
        while (count($children) === 1 && $this->widget($children[0]) === '' && ! $this->has($children[0], 'elementor-column')) {
            $children = $this->children($children[0]);
        }

        return count($children) > 1 && collect($children)->every(fn (DOMElement $child) => $this->has($child, 'elementor-column')) ? $children : [];
    }

    /** The boxes and widgets directly inside, leaving out what is only scaffolding. */
    private function children(DOMElement $element): array
    {
        $found = [];

        foreach ($element->childNodes as $child) {
            if (! $child instanceof DOMElement) {
                continue;
            }

            // What the old page hid on a computer screen was not being read there.
            if ($this->has($child, 'elementor-hidden-desktop')) {
                continue;
            }

            if ($this->has($child, 'elementor-element') || $this->has($child, 'elementor-column')) {
                $found[] = $child;
            } else {
                array_push($found, ...$this->children($child));
            }
        }

        return $found;
    }

    private function widget(DOMElement $element): string
    {
        return Str::before($element->getAttribute('data-widget_type'), '.');
    }

    private function has(DOMElement $element, string $class): bool
    {
        return in_array($class, explode(' ', $element->getAttribute('class')), true);
    }

    /** @return list<array<string, mixed>> */
    private function fromWidget(DOMElement $element): array
    {
        $find = new DOMXPath($element->ownerDocument);
        $style = isset($this->centred[$element->getAttribute('data-id')]) ? ['align' => 'center'] : [];
        $container = $find->query('.//*[contains(concat(" ", @class, " "), " elementor-widget-container ")]', $element)->item(0) ?? $element;

        switch ($this->widget($element)) {
            case 'heading':
                $title = $find->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $container)->item(0);
                $words = $this->words($title ?? $container);

                return $words === '' ? [] : [$this->block('heading', ['text' => $words, 'level' => $title && $title->nodeName > 'h2' ? '3' : '2'], $style)];

            case 'text-editor':
                return $this->writing($this->markup($container), $style);

            case 'button':
                $link = $find->query('.//a', $container)->item(0);

                return $link ? [$this->block('buttons', ['items' => [['label' => $this->words($link), 'url' => ($this->here)($link->getAttribute('href')), 'look' => 'solid']]], $style)] : [];

            case 'image':
                $image = $find->query('.//img', $container)->item(0);

                return $image ? [$this->block('image', ['src' => ($this->here)($image->getAttribute('src')), 'alt' => $image->getAttribute('alt'), 'caption' => '', 'url' => ''], $style)] : [];

            case 'video':
                $settings = json_decode($element->getAttribute('data-settings'), true) ?: [];
                $url = $settings['youtube_url'] ?? $settings['vimeo_url'] ?? '';

                return $url ? [$this->block('video', ['url' => $url, 'title' => ''])] : [];

            case 'icon-box':
                $title = $find->query('.//h1|.//h2|.//h3|.//h4', $container)->item(0);
                $text = $find->query('.//p', $container)->item(0);

                return [$this->block('cards', ['title' => '', 'look' => 'boxes', 'items' => [['title' => $title ? $this->words($title) : '', 'text' => $text ? $this->plain($this->markup($text)) : '']]])];

            case 'html':
                return $this->handMade($container, $style);

            default:
                // Forms are made again here by hand; anything else keeps its words and links.
                return str_contains($this->widget($element), 'form') ? [] : $this->writing($this->markup($container), $style);
        }
    }

    /** A piece written by hand in the old builder: a quotation, a list, a single word or a video. */
    private function handMade(DOMElement $container, array $style): array
    {
        $find = new DOMXPath($container->ownerDocument);
        $kept = [];

        foreach ($find->query('.//text()[not(ancestor::style) and not(ancestor::script)]', $container) as $node) {
            if (($line = Str::squish($node->textContent)) !== '') {
                $kept[] = $line;
            }
        }

        // PayPal's ready-made payment button is only a link to PayPal's own page.
        $pay = $find->query('.//form[starts-with(@action, "https://www.paypal.com/ncp/payment/")]', $container)->item(0);

        if ($pay) {
            $label = $find->query('.//input[@type="submit"]', $pay)->item(0)?->getAttribute('value');

            return [$this->block('buttons', ['items' => [['label' => $label ?: 'PayPal', 'url' => $pay->getAttribute('action'), 'look' => 'solid']]], ['align' => 'center'])];
        }

        if (($sound = $find->query('.//audio', $container))->length === 1) {
            $source = $sound->item(0)->getAttribute('src') ?: ($find->query('.//source', $sound->item(0))->item(0)?->getAttribute('src') ?? '');
            $said = $find->query('.//p', $container);

            return [$this->block('audio', ['url' => ($this->here)($source), 'title' => $said->length ? $this->words($said->item(0)) : '', 'detail' => $said->length > 1 ? $this->words($said->item(1)) : ''])];
        }

        // Parts that fold open: read it in order, so nothing tucked inside them is lost.
        if ($find->query('.//details/summary', $container)->length) {
            return $this->folded($container);
        }

        if ($grid = $this->grid($container)) {
            return $grid;
        }

        // A link dressed up to stand by itself is a button.
        $links = $find->query('.//a', $container);

        if ($links->length === 1 && $kept !== [] && implode(' ', $kept) === $this->words($links->item(0))) {
            return [$this->block('buttons', ['items' => [['label' => $this->words($links->item(0)), 'url' => ($this->here)($links->item(0)->getAttribute('href')), 'look' => 'solid']]], ['align' => 'center'])];
        }

        if ($kept === []) {
            $frame = $find->query('.//iframe', $container)->item(0);

            return $frame ? [$this->block('video', ['url' => $frame->getAttribute('src'), 'title' => $frame->getAttribute('title')])] : [];
        }

        if (preg_match('~^["“]~u', $kept[0]) && count($kept) <= 4) {
            return [$this->block('quote', ['text' => trim($kept[0], '"“” '), 'name' => ltrim($kept[1] ?? '', '—– '), 'detail' => $kept[2] ?? ''], ['width' => 'content'])];
        }

        $items = $find->query('.//li', $container);

        if ($items->length > 1 && $find->query('.//h1|.//h2|.//h3', $container)->length === 0) {
            $steps = [];

            foreach ($items as $item) {
                $steps[] = ['title' => $this->words($item), 'text' => ''];
            }

            $after = $find->query('.//p', $container);

            return [
                $this->block('steps', ['title' => '', 'look' => 'list', 'items' => $steps]),
                ...($after->length ? $this->writing('<p>'.e($this->words($after->item($after->length - 1))).'</p>', $style) : []),
            ];
        }

        if (count($kept) === 1 && mb_strlen($kept[0]) <= 40 && $find->query('.//a', $container)->length === 0) {
            return [$this->block('heading', ['text' => $kept[0], 'level' => '3'], ['align' => 'center'])];
        }

        return $this->writing($this->markup($container), $style);
    }

    /** A hand-made piece with fold-outs: its headings, words and cards, and each fold-out as a question to open. */
    private function folded(DOMElement $container): array
    {
        $find = new DOMXPath($container->ownerDocument);
        $within = $find->query('.//details/summary/../..', $container)->item(0) ?? $container;
        $blocks = [];

        foreach (iterator_to_array($within->childNodes) as $part) {
            if (! $part instanceof DOMElement || in_array($part->nodeName, ['style', 'script'], true)) {
                continue;
            }

            if ($part->nodeName === 'details') {
                $summary = $find->query('./summary', $part)->item(0);
                $lines = [];

                foreach ($find->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//p|.//li|.//span[not(ancestor::p) and not(ancestor::li)]', $part) as $line) {
                    $lines[] = $this->spaced($line);
                }

                $item = ['question' => $summary ? $this->words($summary) : '', 'answer' => implode("\n", array_filter($lines))];
                $last = count($blocks) - 1;

                if (($blocks[$last]['type'] ?? null) === 'questions') {
                    $blocks[$last]['props']['items'][] = $item;
                } else {
                    $blocks[] = $this->block('questions', ['title' => '', 'items' => [$item]]);
                }

                continue;
            }

            if (preg_match('~^h[1-6]$~', $part->nodeName)) {
                $blocks[] = $this->block('heading', ['text' => $this->words($part), 'level' => '3']);

                continue;
            }

            if ($grid = $this->grid($part)) {
                array_push($blocks, ...$grid);

                continue;
            }

            $title = $find->query('.//h1|.//h2', $part)->item(0);

            if ($title) {
                $lines = array_map(fn (DOMElement $line) => $this->words($line), iterator_to_array($find->query('.//h3|.//h4|.//p', $part)));
                $blocks[] = $this->block('heading', ['text' => $this->words($title), 'intro' => implode("\n", array_filter($lines)), 'level' => '2'], ['align' => 'center']);

                continue;
            }

            array_push($blocks, ...$this->writing($part->ownerDocument->saveHTML($part), []));
        }

        return $blocks;
    }

    /** The words of a line whose pieces are set apart by style alone, such as a time before what happens then. */
    private function spaced(DOMElement $element): string
    {
        $find = new DOMXPath($element->ownerDocument);
        $pieces = array_map(fn ($node) => $node->textContent, iterator_to_array($find->query('.//text()', $element)));

        return Str::squish(implode(' ', $pieces));
    }

    /** Boxes set side by side by hand: cards, or columns when a box holds more than one link. */
    private function grid(DOMElement $container): array
    {
        $find = new DOMXPath($container->ownerDocument);
        $card = 'contains(concat(normalize-space(@class), " "), "card ")';
        $cards = iterator_to_array($find->query(".//*[$card]", $container));

        if (count($cards) < 2) {
            return [];
        }

        $blocks = [];
        $title = $find->query(".//h1[not(ancestor::*[$card])]|.//h2[not(ancestor::*[$card])]", $container)->item(0);

        if ($title) {
            $under = $find->query(".//p[not(ancestor::*[$card])]", $container)->item(0);
            $blocks[] = $this->block('heading', ['text' => $this->words($title), 'intro' => $under ? $this->words($under) : '', 'level' => '2'], ['align' => 'center']);
        }

        $plain = collect($cards)->every(fn (DOMElement $one) => $find->query('.//a', $one)->length <= 1);
        $items = $columns = [];

        foreach ($cards as $one) {
            $name = $find->query('.//h2|.//h3|.//h4', $one)->item(0);
            $name = $name ? $this->words($name) : '';
            $picture = $find->query('.//img', $one)->item(0);
            $picture = $picture ? ($this->here)($picture->getAttribute('src')) : '';
            $icon = $find->query('.//*[contains(concat(normalize-space(@class), " "), "icon ")]', $one)->item(0);
            $icon = $icon && mb_strlen($this->words($icon)) <= 4 ? $this->words($icon) : '';
            $label = $find->query('.//span[contains(concat(normalize-space(@class), " "), "label ")]', $one)->item(0);
            $icon = $icon === '' && $label ? $this->words($label) : $icon;
            $link = $find->query('.//a', $one)->item(0);
            $lines = [];

            // Each line of the box, a link being a line of its own.
            foreach ($find->query('.//p|.//a|.//li|.//span[not(ancestor::a) and not(ancestor::p) and not(ancestor::li)]', $one) as $line) {
                if ($label && $line->isSameNode($label)) {
                    continue;
                }

                $words = $line->nodeName === 'li' ? $this->spaced($line) : $this->words($line);

                if ($words === '' || ($plain && $line->nodeName === 'a')) {
                    continue;
                }

                $lines[] = [$words, $line->nodeName === 'a' ? ($this->here)($line->getAttribute('href')) : null];
            }

            if ($plain) {
                $items[] = ['mark' => $icon, 'title' => $name, 'text' => implode("\n", array_column($lines, 0)), 'image' => $picture,
                    'button' => $link ? $this->words($link) : '', 'url' => $link ? ($this->here)($link->getAttribute('href')) : ''];

                continue;
            }

            $text = implode('', array_map(fn (array $line) => $line[1] === null ? '<p>'.e($line[0]).'</p>' : '<p><a href="'.e($line[1]).'">'.e($line[0]).'</a></p>', $lines));
            $columns[] = array_values(array_filter([
                $name === '' ? null : $this->block('heading', ['text' => $name, 'level' => '3']),
                $picture === '' ? null : $this->block('image', ['src' => $picture, 'alt' => $name, 'caption' => '', 'url' => '']),
                $text === '' ? null : $this->block('text', ['html' => $text]),
            ]));
        }

        if ($plain) {
            return [...$blocks, $this->block('cards', ['title' => '', 'look' => 'boxes', 'items' => $items])];
        }

        foreach (array_chunk($columns, 3) as $row) {
            $slots = [];

            foreach ($row as $i => $column) {
                $slots['col'.($i + 1)] = $column;
            }

            $blocks[] = $this->block('columns', ['count' => (string) max(2, count($row))], [], $slots);
        }

        return $blocks;
    }

    private function writing(string $html, array $style): array
    {
        $html = preg_replace('~<(style|script)\b.*?</\1>~is', '', $html);
        $html = trim(($this->tidy)($html));
        // Old styling on the words themselves would fight the site's design and get in the way of editing.
        $html = preg_replace('~(<[a-z][a-z0-9]*\b[^<>]*?)\s(?:class|style)="[^"]*"~i', '$1', $html);
        $html = preg_replace('~(<[a-z][a-z0-9]*\b[^<>]*?)\s(?:class|style)="[^"]*"~i', '$1', $html);
        $html = preg_replace('~</?(?:div|span|section|article)\b[^<>]*>~i', '', $html);

        if ($html !== '' && ! str_contains($html, '<')) {
            $html = '<p>'.$html.'</p>';
        }

        // A link to a PDF standing alone was the PDF shown on the page.
        if (preg_match('~^(?:<p>\s*)?<a [^>]*href="([^"]+\.pdf)"[^>]*>[^<]*</a>(?:\s*</p>)?$~i', $html, $pdf)) {
            return [$this->block('document', ['url' => html_entity_decode($pdf[1]), 'title' => ''])];
        }

        return $html === '' ? [] : [$this->block('text', ['html' => $html], $style)];
    }

    private function markup(DOMElement $element): string
    {
        $out = '';

        foreach ($element->childNodes as $child) {
            $out .= $element->ownerDocument->saveHTML($child);
        }

        return $out;
    }

    private function words(DOMElement $element): string
    {
        $html = preg_replace('~<br\s*/?>~i', ' ', $element->ownerDocument->saveHTML($element));

        return Str::squish(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));
    }

    /** Columns that each hold one small card, or the same heading-and-words, are a set of cards. */
    private function cards(array $columns): ?array
    {
        $items = [];
        $look = 'boxes';

        foreach ($columns as $column) {
            if (count($column) === 1 && $column[0]['type'] === 'cards') {
                array_push($items, ...$column[0]['props']['items']);

                continue;
            }

            $types = implode(' ', array_column($column, 'type'));

            if (! preg_match('~^(heading )?(text )?heading (text|steps)( text)?( buttons)?$|^heading (text )?buttons$~', $types)) {
                return null;
            }

            $item = ['mark' => '', 'title' => '', 'text' => '', 'button' => '', 'url' => ''];
            $seen = false;

            foreach ($column as $block) {
                $props = $block['props'];

                if ($block['type'] === 'heading') {
                    $seen ? null : $item['title'] = $props['text'];
                    // A short word over the real title is the card's mark.
                    if ($seen) {
                        [$item['mark'], $item['title']] = [$item['title'], $props['text']];
                    }
                    $seen = true;
                } elseif ($block['type'] === 'text') {
                    $item['text'] = trim($item['text']."\n".$this->plain($props['html']));
                } elseif ($block['type'] === 'steps') {
                    $item['text'] = trim($item['text']."\n".implode("\n", array_map(fn (array $step) => '• '.$step['title'], $props['items'])));
                } else {
                    [$item['button'], $item['url']] = [$props['items'][0]['label'], $props['items'][0]['url']];
                }
            }

            $items[] = $item;
        }

        return $this->block('cards', ['title' => '', 'look' => $look, 'items' => $items]);
    }

    /** Rows of cards one under another are one set, and small lines belong to the heading they are by. */
    private function merged(array $blocks): array
    {
        $out = [];

        foreach ($blocks as $block) {
            $last = count($out) - 1;
            $before = $out[$last] ?? null;

            if ($block['type'] === 'cards' && ($before['type'] ?? null) === 'cards') {
                array_push($out[$last]['props']['items'], ...$block['props']['items']);

                continue;
            }

            if ($block['type'] === 'heading' && ($before['type'] ?? null) === 'text' && ($line = $this->line($before, 60)) !== null && empty($block['props']['eyebrow'])) {
                $block['props']['eyebrow'] = $line;
                $out[$last] = $block;

                continue;
            }

            if ($block['type'] === 'text' && ($before['type'] ?? null) === 'heading' && empty($before['props']['intro']) && ($line = $this->line($block, 400)) !== null) {
                $out[$last]['props']['intro'] = $line;

                continue;
            }

            $out[] = $block;
        }

        return $out;
    }

    /** The words of a piece of writing that is one short plain line, or nothing. */
    private function line(array $block, int $most): ?string
    {
        $html = $block['props']['html'];

        if (preg_match('~<(a|ul|ol|img|h[1-6]|table|blockquote)\b~i', $html) || substr_count($html, '<p') > 1) {
            return null;
        }

        $words = $this->plain($html);

        return $words !== '' && mb_strlen($words) <= $most ? $words : null;
    }

    private function plain(string $html): string
    {
        $lines = preg_split('~</p>|<br\s*/?>|</li>~i', $html);

        return trim(implode("\n", array_filter(array_map(fn (string $line) => Str::squish(html_entity_decode(strip_tags($line), ENT_QUOTES | ENT_HTML5)), $lines))));
    }

    private function background(DOMElement $element): array
    {
        $colour = $this->behind[$element->getAttribute('data-id')] ?? null;

        if ($colour === null) {
            return [];
        }

        [$red, $green, $blue] = array_map('hexdec', str_split($colour, 2));
        $light = (0.299 * $red + 0.587 * $green + 0.114 * $blue) / 255;

        return ['background' => $light < 0.55 ? 'accent' : ($light > 0.99 ? 'panel' : ($light < 0.95 ? 'tint' : 'none'))];
    }

    private function read(string $css): void
    {
        preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $rules, PREG_SET_ORDER);

        foreach ($rules as [, $selectors, $body]) {
            if (! preg_match_all('~\.elementor-element\.elementor-element-([0-9a-f]+)(?=([^,]*))~', $selectors, $found, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($found as [, $id, $rest]) {
                $own = $rest === '' || str_starts_with($rest, ':not(');

                if ($own && preg_match('~(^|;)\s*text-align\s*:\s*center~', $body)) {
                    $this->centred[$id] = true;
                }

                if ($own && preg_match('~(^|;)\s*background-color\s*:\s*#([0-9a-fA-F]{6})(?:[fF]{2})?\s*(;|$)~', $body, $colour)) {
                    $this->behind[$id] = $colour[2];
                }
            }
        }
    }

    private function block(string $type, array $props, array $style = [], array $slots = []): array
    {
        return ['id' => Str::lower(Str::random(10)), 'type' => $type, 'props' => $props, 'style' => $style ? ['desktop' => $style] : [], ...($slots ? ['slots' => $slots] : [])];
    }
}
