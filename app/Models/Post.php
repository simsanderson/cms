<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use HasHistory, HasMainImage, HasTranslations, Searchable;

    protected $fillable = ['audience', 'image_id', 'title', 'slug', 'excerpt', 'body', 'blocks', 'design', 'published', 'published_at'];

    protected $casts = ['blocks' => 'array', 'design' => 'array', 'design_draft' => 'array', 'published' => 'boolean', 'published_at' => 'datetime'];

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
