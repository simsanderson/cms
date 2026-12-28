<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlogFollower extends Model
{
    protected $fillable = ['blog_id', 'user_id', 'email', 'language', 'token', 'confirmed_at'];

    protected $casts = ['confirmed_at' => 'datetime'];

    public function blog(): BelongsTo
    {
        return $this->belongsTo(Blog::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
