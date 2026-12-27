<?php

namespace App\Models;

use App\Blocks\Blocks;

/**
 * A page or post in other languages: translations[code] holds title, excerpt and body, and the
 * mark of the original they were made from. What has no translation shows as written.
 * A page made of blocks keeps their words under translations[code][blocks], by where each is.
 */
trait HasTranslations
{
    public const TRANSLATED = ['title', 'excerpt', 'body'];

    public function initializeHasTranslations(): void
    {
        $this->mergeCasts(['translations' => 'array']);
        $this->mergeFillable(['translations']);
    }

    /** One part in the language of whoever is looking. */
    public function shown(string $field): ?string
    {
        $translated = $this->translations[app()->getLocale()][$field] ?? null;

        return filled($translated) ? $translated : $this->getAttribute($field);
    }

    /** The blocks as the reader sees them, in their language. */
    public function shownBlocks(): string
    {
        return Blocks::render($this->blocks, $this->translations[app()->getLocale()]['blocks'] ?? []);
    }

    /** Changes when the original words do, so a translation can be seen to be behind. */
    public function wordsMark(): string
    {
        $words = array_map(fn (string $field) => (string) $this->getAttribute($field), self::TRANSLATED);

        // Added only where there are blocks, so what was translated before stays current.
        if ($this->blocks !== null) {
            $words[] = json_encode(Blocks::words($this->blocks));
        }

        return sha1(implode("\0", $words));
    }
}
