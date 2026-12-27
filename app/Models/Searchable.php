<?php

namespace App\Models;

use App\Blocks\Blocks;
use Illuminate\Support\Str;

/** Keeps a page's or post's words ready to be searched. */
trait Searchable
{
    public static function bootSearchable(): void
    {
        static::saving(function (self $record) {
            $record->search_text = $record->searchText();
        });
    }

    /** The words as a reader of this language sees them: title first, then the rest. */
    public function words(string $language): string
    {
        $other = $this->translations[$language] ?? [];
        $field = fn (string $name) => filled($other[$name] ?? null) ? $other[$name] : $this->getAttribute($name);
        $parts = [$field('title'), $field('excerpt')];

        if ($this->blocks === null) {
            $parts[] = $field('body');
        } else {
            $written = Blocks::words($this->blocks);
            $parts = [...$parts, ...array_values(array_merge($written, array_intersect_key(array_filter($other['blocks'] ?? [], 'filled'), $written)))];
        }

        return self::plain(implode(' ', array_filter($parts, 'is_string')));
    }

    public function searchText(): string
    {
        $languages = ['', ...array_keys($this->translations ?? [])];

        return self::fold(implode(' ', array_map($this->words(...), $languages)));
    }

    public static function plain(string $html): string
    {
        // A space where a tag was, so paragraphs do not run into each other.
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::squish(preg_replace('/\[form:[a-z0-9-]+\]/i', ' ', $text));
    }

    /** So that "reunion" finds "Reunión". */
    public static function fold(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
