<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A course: lessons taken in order. */
class Course extends Model
{
    use HasMainImage, HasTranslations, Searchable;

    protected $fillable = ['title', 'slug', 'excerpt', 'body', 'image_id', 'audience', 'published'];

    protected $casts = ['published' => 'boolean'];

    /** Courses are written in the writing box, not built from blocks. */
    public ?array $blocks = null;

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class);
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }
}
