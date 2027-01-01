<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Smaller copies of large public pictures, and pages told about them, so a phone does not fetch
 * what only a wide screen shows. Copies are made the first time a picture is shown.
 */
class SmallerPictures
{
    public const WIDTHS = [640, 1280];

    /** Making a copy takes memory and time, so a visit makes only a few; later ones make the rest. */
    private const EACH_VISIT = 4;

    private static function name(Media $media, int $width): string
    {
        return 'sizes/'.pathinfo($media->path, PATHINFO_FILENAME)."-$width.webp";
    }

    /** They are in the public folder, so they go when the picture changes, is removed or is kept for members. */
    public static function forget(Media $media): void
    {
        Storage::disk('uploads')->delete(array_map(fn (int $width) => self::name($media, $width), self::WIDTHS));
    }

    public function into(string $html): string
    {
        $tag = '~<img\b(?![^>]*\bsrcset=)[^>]*?\bsrc="([^"]*/uploads/([A-Za-z0-9\-]+\.(?:jpe?g|png|webp)))"[^>]*>~';

        if (! preg_match_all($tag, $html, $found)) {
            return $html;
        }

        $media = Media::where('disk', 'uploads')->whereIn('path', array_unique($found[2]))->where('width', '>', max(self::WIDTHS))->get()->keyBy('path');
        $disk = Storage::disk('uploads');
        $made = 0;

        return preg_replace_callback($tag, function (array $one) use ($media, $disk, &$made) {
            $picture = $media[$one[2]] ?? null;

            if (! $picture) {
                return $one[0];
            }

            $set = [];

            foreach (self::WIDTHS as $width) {
                $name = self::name($picture, $width);

                if (! $disk->exists($name)) {
                    if ($made >= self::EACH_VISIT || ! $this->make($picture, $name, $width)) {
                        return $one[0];
                    }

                    $made++;
                }

                $set[] = $disk->url($name)." {$width}w";
            }

            $set[] = "$one[1] {$picture->width}w";
            $largest = max(self::WIDTHS);

            return substr($one[0], 0, 4).' srcset="'.e(implode(', ', $set))."\" sizes=\"(max-width: {$largest}px) 100vw, {$largest}px\"".substr($one[0], 4);
        }, $html);
    }

    private function make(Media $media, string $name, int $width): bool
    {
        try {
            $disk = Storage::disk('uploads');
            $copy = (new ImageManager(new Driver))->read($disk->get($media->path))->scaleDown(width: $width)->toWebp(80);

            return $disk->put($name, (string) $copy);
        } catch (Throwable $e) {
            report($e); // the full picture stands in

            return false;
        }
    }
}
