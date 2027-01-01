<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** A file in the media library. */
class Media extends Model
{
    use Trashable;

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('media-focal'));
        static::deleted(fn () => Cache::forget('media-focal'));
    }

    /**
     * Where a chosen part of a picture stays in view: how each such picture's address ends, and the
     * place in it. Public pages and the builder's preview are styled from this.
     *
     * @return array<string, string>
     */
    public static function focalPoints(): array
    {
        return Cache::rememberForever('media-focal', function () {
            $found = [];

            foreach (self::whereNotNull('focal_x')->get() as $media) {
                $place = (int) $media->focal_x.'% '.(int) $media->focal_y.'%';
                $ends = $media->disk === 'local'
                    ? ["/private/{$media->id}/file", "/private/{$media->id}/thumb"]
                    : ["/{$media->path}", '/'.$media->thumbPath()];

                foreach ($ends as $end) {
                    $found[$end] = $place;
                }
            }

            return $found;
        });
    }

    /** The picture as it was before it was cropped or turned, kept out of the public folder. */
    public function originalPath(): string
    {
        return 'originals/'.basename($this->path);
    }

    /** A photograph that can be cropped or turned; a GIF may move, and AVIF not every server writes. */
    public function adjustable(): bool
    {
        return in_array($this->type, ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    /**
     * Whether this person may hand the file on: put it with a lesson or sell it. Editors may use
     * the whole library; others only what they brought in themselves, or what is already there.
     *
     * @param  list<int>  $there  the files already on the thing being saved
     */
    public static function mayUse(User $user, int $id, array $there = []): bool
    {
        return $user->role->editsContent() || in_array($id, $there, true) || self::whereKey($id)->where('user_id', $user->id)->exists();
    }

    protected $fillable = ['disk', 'directory', 'visibility', 'name', 'path', 'width', 'height', 'size', 'type', 'ext', 'alt', 'title', 'audience', 'focal_x', 'focal_y'];

    public function getUrlAttribute(): string
    {
        return $this->disk === 'local' ? "/private/{$this->id}/file" : Storage::disk($this->disk)->url($this->path);
    }

    /** The small copy made at upload, where there is one. */
    public function thumbPath(): string
    {
        return 'thumbs/'.pathinfo($this->path, PATHINFO_FILENAME).'.webp';
    }

    public function getThumbUrlAttribute(): ?string
    {
        if (! str_starts_with($this->type, 'image/')) {
            return null;
        }

        if (! Storage::disk($this->disk)->exists($this->thumbPath())) {
            return $this->url;
        }

        return $this->disk === 'local' ? "/private/{$this->id}/thumb" : Storage::disk($this->disk)->url($this->thumbPath());
    }
}
