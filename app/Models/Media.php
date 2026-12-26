<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** A file in the media library. */
class Media extends Model
{
    protected $fillable = ['disk', 'directory', 'visibility', 'name', 'path', 'width', 'height', 'size', 'type', 'ext', 'alt', 'title'];

    public function getUrlAttribute(): string
    {
        return Storage::disk($this->disk)->url($this->path);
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

        return Storage::disk($this->disk)->exists($this->thumbPath()) ? Storage::disk($this->disk)->url($this->thumbPath()) : $this->url;
    }
}
