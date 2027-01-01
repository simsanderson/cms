<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/** Takes files in and throws them away. */
class MediaLibrary
{
    /**
     * What may be uploaded, and the ending each is stored under. The ending follows what is inside
     * the file, never the name it came with, so nothing can arrive as a script. No SVG or HTML.
     */
    public const TYPES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif',
        'application/pdf' => 'pdf', 'audio/mpeg' => 'mp3', 'video/mp4' => 'mp4', 'video/webm' => 'webm',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'application/vnd.oasis.opendocument.text' => 'odt', 'application/msword' => 'doc',
        // Sets of handouts and songs. Only ever downloaded: the server never opens one.
        'application/zip' => 'zip',
    ];

    public const MAX_KILOBYTES = 20480;

    /** The longest side a photograph keeps: more than any screen shows, and far less than a phone takes. */
    public const LARGEST_SIDE = 2560;

    /** A sold or handed-out file sent in pieces. Pictures keep to the smaller size. */
    public const MAX_LARGE_KILOBYTES = 1048576;

    /** With `fit`, a photograph too large for any screen is made smaller before it is kept. */
    public function add(UploadedFile $file, bool $fit = false): Media
    {
        if ($fit) {
            $this->shrink($file);
        }

        $type = (string) $file->getMimeType();
        $extension = self::TYPES[$type] ?? abort(422);
        $name = (string) Str::uuid();
        $size = getimagesize($file->getRealPath()) ?: [null, null];
        $path = $file->storeAs('', "$name.$extension", 'uploads');

        $media = Media::forceCreate([
            'user_id' => auth()->id(),
            'disk' => 'uploads', 'name' => $name, 'path' => $path, 'type' => $type, 'ext' => $extension,
            'size' => (int) filesize($file->getRealPath()), 'width' => $size[0], 'height' => $size[1],
            'title' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 200, ''),
        ]);

        $this->thumb($media, $file);

        return $media;
    }

    /** New contents at the same address, so every link to it now gives the new file. */
    public function replace(Media $media, UploadedFile $file): Media
    {
        $this->shrink($file);
        $size = getimagesize($file->getRealPath()) ?: [null, null];
        $disk = Storage::disk($media->disk);
        $disk->put($media->path, file_get_contents($file->getRealPath()));
        $media->forceFill(['size' => $disk->size($media->path), 'width' => $size[0], 'height' => $size[1]])->save();
        $this->thumb($media, $file);

        return $media;
    }

    private function thumb(Media $media, UploadedFile $file): void
    {
        if (str_starts_with($media->type, 'image/')) {
            try {
                $thumb = (new ImageManager(new Driver))->read($file->getRealPath())->scaleDown(400, 400)->toWebp(80);
                Storage::disk($media->disk)->put($media->thumbPath(), (string) $thumb);
            } catch (Throwable $e) {
                report($e); // the full picture stands in for it
            }
        }
    }

    private function shrink(UploadedFile $file): void
    {
        // Not GIF, which may move, nor AVIF, which not every server can write.
        $size = in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) ? getimagesize($file->getRealPath()) : false;

        if (! $size || max($size[0], $size[1]) <= self::LARGEST_SIDE) {
            return;
        }

        try {
            $image = (new ImageManager(new Driver))->read($file->getRealPath())->scaleDown(self::LARGEST_SIDE, self::LARGEST_SIDE);
            $written = (string) match ($file->getMimeType()) {
                'image/png' => $image->toPng(),
                'image/webp' => $image->toWebp(85),
                default => $image->toJpeg(85),
            };
            file_put_contents($file->getRealPath(), $written);
            clearstatcache();
        } catch (Throwable $e) {
            report($e); // kept as it came
        }
    }

    public function remove(Media $media): void
    {
        Storage::disk($media->disk)->delete([$media->path, $media->thumbPath()]);
        $media->forceDelete();
    }
}
