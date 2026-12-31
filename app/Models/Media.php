<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A file in the media library. */
class Media extends Model
{
    use Trashable;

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

    protected $fillable = ['disk', 'directory', 'visibility', 'name', 'path', 'width', 'height', 'size', 'type', 'ext', 'alt', 'title', 'audience'];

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
