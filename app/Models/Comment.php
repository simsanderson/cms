<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a reader says under a post, shown once staff have let it through. */
class Comment extends Model
{
    protected $fillable = ['post_id', 'user_id', 'name', 'email', 'body', 'approved'];

    protected $casts = ['approved' => 'boolean'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }
}
