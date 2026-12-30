<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One video in the library: an uploaded file or a YouTube or Vimeo link, found by topic and speaker. */
class Video extends Model
{
    use HasTranslations;

    protected $fillable = ['title', 'slug', 'body', 'speaker', 'topic', 'video_url', 'video_id', 'image_id', 'published'];

    protected $casts = ['published' => 'boolean', 'video_id' => 'integer', 'image_id' => 'integer'];

    public ?array $blocks = null;

    protected static function booted(): void
    {
        static::saving(function (Video $video) {
            $video->search_text = mb_strtolower(implode(' ', [$video->title, $video->speaker, $video->topic, strip_tags((string) $video->body)]));
        });
    }

    /** Found by who and the topic too. */
    public function words(string $language): string
    {
        $mine = $this->translations[$language] ?? [];

        return Page::plain(implode(' ', [($mine['title'] ?? null) ?: $this->title, ($mine['body'] ?? null) ?: $this->body, $this->speaker, $this->topic]));
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'video_id');
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }
}
