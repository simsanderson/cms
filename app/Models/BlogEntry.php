<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A letter or post on a blog: typed on the page, sent as a PDF, or both. */
class BlogEntry extends Model
{
    use HasMainImage, HasTranslations, Searchable;

    protected $fillable = ['title', 'slug', 'written_on', 'excerpt', 'body', 'pdf_id', 'image_id', 'published', 'notify'];

    protected $casts = [
        'written_on' => 'date', 'published' => 'boolean', 'notify' => 'boolean', 'published_at' => 'datetime', 'notified_at' => 'datetime',
        'sent_to' => 'integer', 'blog_id' => 'integer', 'pdf_id' => 'integer', 'image_id' => 'integer',
    ];

    public ?array $blocks = null;

    protected static function booted(): void
    {
        // The moment it first went out: who was following by then is told.
        static::saving(function (BlogEntry $entry) {
            if ($entry->published) {
                $entry->published_at ??= now();
            }
        });
    }

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function pdf(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'pdf_id');
    }

    public function path(): string
    {
        return '/blogs/'.$this->blog->slug.'/'.$this->slug;
    }
}
