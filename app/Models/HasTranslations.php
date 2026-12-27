<?php

namespace App\Models;

/**
 * A page or post in other languages: translations[code] holds title, excerpt and body, and the
 * mark of the original they were made from. What has no translation shows as written.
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

    /** Changes when the original words do, so a translation can be seen to be behind. */
    public function wordsMark(): string
    {
        return sha1(implode("\0", array_map(fn (string $field) => (string) $this->getAttribute($field), self::TRANSLATED)));
    }
}
