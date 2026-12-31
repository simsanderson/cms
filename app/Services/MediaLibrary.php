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

    /** A sold or handed-out file sent in pieces. Pictures keep to the smaller size. */
    public const MAX_LARGE_KILOBYTES = 1048576;

    public function add(UploadedFile $file): Media
    {
        $type = (string) $file->getMimeType();
        $extension = self::TYPES[$type] ?? abort(422);
        $name = (string) Str::uuid();
        $size = getimagesize($file->getRealPath()) ?: [null, null];
        $path = $file->storeAs('', "$name.$extension", 'uploads');

        $media = Media::forceCreate([
            'user_id' => auth()->id(),
            'disk' => 'uploads', 'name' => $name, 'path' => $path, 'type' => $type, 'ext' => $extension,
            'size' => $file->getSize(), 'width' => $size[0], 'height' => $size[1],
            'title' => Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 200, ''),
        ]);

        if (str_starts_with($type, 'image/')) {
            try {
                $thumb = (new ImageManager(new Driver))->read($file->getRealPath())->scaleDown(400, 400)->toWebp(80);
                Storage::disk('uploads')->put($media->thumbPath(), (string) $thumb);
            } catch (Throwable $e) {
                report($e); // the full picture stands in for it
            }
        }

        return $media;
    }

    public function remove(Media $media): void
    {
        Storage::disk($media->disk)->delete([$media->path, $media->thumbPath()]);
        $media->forceDelete();
    }
}
