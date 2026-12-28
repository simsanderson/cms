<?php

namespace App\Support;

use App\Models\Setting;

/**
 * What this site calls its sermons: a church keeps the word, another may say episodes or talks.
 * The section's name, its web address and its fields' names are the site's own.
 */
class SermonSection
{
    public const LABELS = ['name', 'speaker', 'passage', 'series', 'service'];

    /** Fields a site can do without. */
    public const OPTIONAL = ['passage', 'service'];

    /** @return array<string, string> */
    public static function defaults(): array
    {
        return ['name' => __('Sermons'), 'speaker' => __('Speaker'), 'passage' => __('Passage'), 'series' => __('Series'), 'service' => __('Service')];
    }

    /** The site's own word in the reader's language, or the usual one. */
    public static function label(string $key): string
    {
        $own = Setting::group('sermons')[$key] ?? null;

        return filled($own) ? Own::t($own) : self::defaults()[$key];
    }

    public static function name(): string
    {
        return self::label('name');
    }

    public static function shows(string $field): bool
    {
        return (bool) (Setting::group('sermons')[$field.'_on'] ?? true);
    }

    public static function path(): string
    {
        return (Setting::group('sermons')['path'] ?? null) ?: 'sermons';
    }

    public static function url(string $more = ''): string
    {
        return url('/'.self::path().$more);
    }
}
