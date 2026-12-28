<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One writer's own page: prayer letters, a column, a diary. */
class Blog extends Model
{
    use HasMainImage;

    protected $fillable = ['name', 'slug', 'about', 'user_id', 'image_id', 'published'];

    protected $casts = ['published' => 'boolean', 'user_id' => 'integer', 'image_id' => 'integer'];

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(BlogEntry::class);
    }

    public function followers(): HasMany
    {
        return $this->hasMany(BlogFollower::class);
    }

    /** Editors write anywhere; a writer only on their own. */
    public function writtenBy(?User $user): bool
    {
        return $user && $user->role->isStaff() && ($user->role->editsContent() || $this->user_id === $user->id);
    }
}
