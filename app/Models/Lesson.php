<?php

namespace App\Models;

use App\Services\FileAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** Any of written words, documents, audio and video, alone or together. */
class Lesson extends Model
{
    use HasHistory;

    /** What history holds of it, and brings back. */
    public const KEEPS = ['title', 'body', 'video_url', 'translations'];

    use HasTranslations;

    protected $fillable = ['part', 'minutes', 'title', 'body', 'video_url', 'video_id', 'audio_id', 'files', 'published', 'position'];

    protected $casts = ['files' => 'array', 'published' => 'boolean', 'position' => 'integer', 'minutes' => 'integer', 'video_id' => 'integer', 'audio_id' => 'integer'];

    public ?array $blocks = null;

    protected static function booted(): void
    {
        // The library keeps what it showed.
        static::deleting(fn (Lesson $lesson) => Video::where('lesson_id', $lesson->id)->get()->each->keepOwnCopy());
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'video_id');
    }

    public function audio(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'audio_id');
    }

    /** @return Collection<int, Media> the documents, in the order chosen */
    public function documents(): Collection
    {
        $ids = $this->files ?? [];
        $found = Media::whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $found->get($id))->filter()->values();
    }

    /** Takes its files out of the public folder: students are handed them through the course. */
    public function keepFiles(FileAccess $files): void
    {
        foreach (Media::whereIn('id', array_filter([$this->video_id, $this->audio_id, ...($this->files ?? [])]))->where('disk', '!=', 'local')->get() as $media) {
            // One that the public is also shown stays where it is, or it would break there.
            if (! FileAccess::publicUse($media->id)) {
                $files->set($media, 'staff');
            }
        }
    }

    public function uses(int $media): bool
    {
        return $this->video_id === $media || $this->audio_id === $media || in_array($media, $this->files ?? [], true);
    }

    /** The title of a lesson that has this file, if one does. */
    public static function using(int $media): ?string
    {
        return self::where('video_id', $media)->orWhere('audio_id', $media)->orWhereJsonContains('files', $media)->value('title');
    }
}
