<?php

namespace App\Services;

use App\Models\Media;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use RuntimeException;
use Throwable;

/**
 * The icon the site installs with. The sizes are cut from a picture in the library and kept
 * with the uploads, so an update leaves them alone and deleting the picture does no harm.
 */
class AppIcon
{
    /** Smallest and largest side taken: below is blurry, above can run a small host out of memory. */
    public const SMALLEST = 512;

    public const LARGEST = 4096;

    /** The address of icon-192.png, icon-512.png, maskable-512.png, apple-touch-icon.png or badge.png. */
    public static function url(string $file): string
    {
        $saved = self::saved();
        $folder = $saved['folder'] ?? null;

        // The small status-bar mark is only the site's own where its picture has a shape to cut out.
        if ($folder && ($file !== 'badge.png' || ! empty($saved['badge']))) {
            return url(Storage::disk('uploads')->url("app-icons/$folder/$file"));
        }

        // The built-in picture is drawn with room to spare, so it serves as its own maskable one.
        return asset('app-icons/'.($file === 'maskable-512.png' ? 'icon-512.png' : $file));
    }

    /** @return array{folder?: string, media?: int, color?: string, badge?: bool} */
    public static function saved(): array
    {
        try {
            return Setting::group('icon');
        } catch (Throwable) {
            return []; // not set up yet
        }
    }

    /** @param  string  $color  what fills the space around a picture where a phone wants a full square */
    public function use(Media $media, string $color): void
    {
        $manager = new ImageManager(new Driver);
        // Opened and made small once: a large picture takes much of a small host's memory.
        $source = $manager->read(Storage::disk($media->disk)->get($media->path))->scaleDown(512, 512);
        $picture = fn () => clone $source;
        // On a solid square, the picture kept within the share of it given.
        $solid = fn (int $size, float $share) => $manager->create($size, $size)->fill($color)
            ->place($picture()->scaleDown((int) ($size * $share), (int) ($size * $share)), 'center');

        $folder = Str::lower(Str::random(12));
        $files = [
            'icon-192.png' => $picture()->contain(192, 192, 'transparent'),
            'icon-512.png' => $picture()->contain(512, 512, 'transparent'),
            // Phones cut this one to a circle or other shape, so the picture stays well inside.
            'maskable-512.png' => $solid(512, 0.8),
            // An iPhone paints see-through parts black, so this one has none.
            'apple-touch-icon.png' => $solid(180, 0.9),
        ];

        $files = array_map(fn ($image) => (string) $image->toPng(), $files);
        $badge = $this->silhouette((string) $picture()->contain(96, 96, 'transparent')->toPng());

        foreach ($files + array_filter(['badge.png' => $badge]) as $name => $png) {
            if (! Storage::disk('uploads')->put("app-icons/$folder/$name", $png)) {
                throw new RuntimeException(__('The icon could not be saved. Check that the uploads folder can be written to.'));
            }
        }

        $before = self::saved()['folder'] ?? null;
        // A new folder each time, so no phone or cache goes on showing the old one.
        Setting::saveGroup('icon', ['folder' => $folder, 'media' => $media->id, 'color' => $color, 'badge' => $badge !== null]);

        if ($before) {
            Storage::disk('uploads')->deleteDirectory("app-icons/$before");
        }
    }

    /** The picture's shape in white, as a phone's status bar wants it. Null if it has no see-through edge. */
    private function silhouette(string $png): ?string
    {
        $image = imagecreatefromstring($png);
        imagesavealpha($image, true);
        imagealphablending($image, false);
        $alpha = fn (int $x, int $y) => (imagecolorat($image, $x, $y) >> 24) & 0x7F;
        $shaped = false;

        // Filled out to the top, bottom or sides, it would be a plain block.
        foreach ([[0, 0], [95, 0], [0, 95], [95, 95]] as [$x, $y]) {
            $shaped = $shaped || $alpha($x, $y) === 127;
        }

        if (! $shaped || $alpha(48, 2) < 127 && $alpha(2, 48) < 127 && $alpha(48, 93) < 127 && $alpha(93, 48) < 127) {
            return null;
        }

        for ($x = 0; $x < 96; $x++) {
            for ($y = 0; $y < 96; $y++) {
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 255, 255, 255, $alpha($x, $y)));
            }
        }

        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    public function reset(): void
    {
        $before = self::saved()['folder'] ?? null;
        Setting::saveGroup('icon', []);

        if ($before) {
            Storage::disk('uploads')->deleteDirectory("app-icons/$before");
        }
    }
}
