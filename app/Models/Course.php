<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A course: lessons taken in order. */
class Course extends Model
{
    use HasMainImage, HasTranslations, Searchable;

    protected $fillable = ['library', 'library_months', 'certificate', 'in_order', 'approval', 'price', 'months', 'title', 'slug', 'excerpt', 'body', 'image_id', 'audience', 'published', 'markers'];

    protected $casts = ['library' => 'boolean', 'library_months' => 'integer', 'certificate' => 'boolean', 'in_order' => 'boolean', 'approval' => 'boolean', 'price' => 'integer', 'months' => 'integer', 'published' => 'boolean', 'markers' => 'array'];

    /** Courses are written in the writing box, not built from blocks. */
    public ?array $blocks = null;

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class);
    }

    public function works(): HasMany
    {
        return $this->hasMany(Work::class)->orderBy('position')->orderBy('id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->orderBy('id');
    }
}
