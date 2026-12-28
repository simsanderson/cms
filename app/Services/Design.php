<?php

namespace App\Services;

use App\Models\DesignVersion;
use App\Models\Setting;
use App\Models\Template;
use Throwable;

/**
 * Changes to how the site looks, in parts that are published one at a time: "look" (the style
 * and the site's own changes) and "template:{type}". Each can wait as a draft, is kept after it
 * is published, and can be brought back. Anything that changes the design goes through here.
 */
class Design
{
    public const KEPT = 30;

    /** What the public sees now. */
    public static function live(string $piece): array
    {
        if ($piece === 'look') {
            return ['theme' => Setting::group('appearance')['theme'] ?? Theme::BASE, 'style' => Setting::group('appearance')['style'] ?? Theme::BASE, 'design' => Setting::group('design')];
        }

        $type = substr($piece, strlen('template:'));
        $data = ['blocks' => Template::where('type', $type)->first()?->blocks];

        return $type === 'header' ? $data + ['sticky' => (bool) (Setting::group('header')['sticky'] ?? false)] : $data;
    }

    /** What to draw with: the live design, or in a preview what is being previewed. */
    public static function shown(string $piece): array
    {
        return array_merge(self::live($piece), self::overlay()[$piece] ?? []);
    }

    public static function previewing(): bool
    {
        return app()->bound('design.preview');
    }

    /** @return array<string, array<string, mixed>> */
    public static function overlay(): array
    {
        return app()->bound('design.preview') ? app('design.preview') : [];
    }

    public static function draft(string $piece): ?array
    {
        return DesignVersion::where('piece', $piece)->where('draft', true)->first()?->data;
    }

    /** @return array<string, array<string, mixed>> every draft, by piece */
    public static function drafts(): array
    {
        return DesignVersion::where('draft', true)->get()->mapWithKeys(fn (DesignVersion $one) => [$one->piece => $one->data])->all();
    }

    public static function saveDraft(string $piece, array $data): void
    {
        DesignVersion::updateOrCreate(['piece' => $piece, 'draft' => true], ['data' => $data, 'user_id' => auth()->id()]);
    }

    public static function discard(string $piece): void
    {
        DesignVersion::where('piece', $piece)->where('draft', true)->delete();
    }

    /** Makes it live and keeps it. Only the keys given change. */
    public static function publish(string $piece, array $data): void
    {
        $before = self::live($piece);

        // The built-in way, or what was there before history was kept, so the first change can be undone.
        if (! DesignVersion::where('piece', $piece)->where('draft', false)->exists()) {
            DesignVersion::create(['piece' => $piece, 'data' => $before, 'user_id' => null]);
        }

        if ($piece === 'look') {
            if (isset($data['style'])) {
                // What was kept before there were themes to choose was the plain one.
                Setting::saveGroup('appearance', ['style' => $data['style'], 'theme' => $data['theme'] ?? Theme::BASE]);
            }

            if (array_key_exists('design', $data)) {
                Setting::saveGroup('design', $data['design'] ?? []);
            }
        } else {
            $type = substr($piece, strlen('template:'));

            if (array_key_exists('blocks', $data)) {
                $data['blocks'] === null
                    ? Template::where('type', $type)->delete()
                    : Template::updateOrCreate(['type' => $type], ['blocks' => $data['blocks']]);
            }

            if (array_key_exists('sticky', $data)) {
                Setting::saveGroup('header', ['sticky' => (bool) $data['sticky']]);
            }
        }

        $now = self::live($piece);

        if ($now != $before) {
            DesignVersion::create(['piece' => $piece, 'data' => $now, 'user_id' => auth()->id()]);
            $oldest = DesignVersion::where('piece', $piece)->where('draft', false)->latest('id')->skip(self::KEPT)->value('id');

            if ($oldest) {
                DesignVersion::where('piece', $piece)->where('draft', false)->where('id', '<=', $oldest)->delete();
            }
        }
    }

    /** @return list<array{id: int, when: string, who: ?string}> newest first */
    public static function history(string $piece): array
    {
        try {
            return DesignVersion::where('piece', $piece)->where('draft', false)->with('user:id,name')->latest('id')->get()
                ->map(fn (DesignVersion $one) => ['id' => $one->id, 'when' => $one->created_at->translatedFormat('j M Y, H:i'), 'who' => $one->user?->name])->all();
        } catch (Throwable) {
            return [];
        }
    }
}
