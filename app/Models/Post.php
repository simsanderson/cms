<?php

namespace App\Models;

use App\Support\Audience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use HasHistory, HasMainImage, HasTranslations, Searchable, Trashable;

    protected $fillable = ['audience', 'image_id', 'title', 'slug', 'excerpt', 'body', 'blocks', 'design', 'published', 'published_at', 'section_id', 'byline_id', 'search_title', 'search_description'];

    protected $casts = ['blocks' => 'array', 'design' => 'array', 'design_draft' => 'array', 'published' => 'boolean', 'published_at' => 'datetime'];

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function byline()
    {
        return $this->belongsTo(Byline::class);
    }

    /** Out for readers: published, and its time has come. One set for later waits. */
    public function scopeOut(Builder $query): void
    {
        $query->where('published', true)->where(fn (Builder $query) => $query->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function isOut(): bool
    {
        return $this->published && ! $this->published_at?->isFuture();
    }

    /** Only what this person may open; staff who write see everything that is out. */
    public function scopeFor(Builder $query, ?User $user): void
    {
        $audience = new Audience($user);
        $query->out()->when(! $user?->role->editsContent(), fn (Builder $query) => $query->whereIn('audience', array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)))));
    }

    protected static function booted(): void
    {
        // The date is when it first went out, and stays through later edits.
        static::saving(function (Post $post) {
            if ($post->published) {
                $post->published_at ??= now();
            }
        });
    }
}
