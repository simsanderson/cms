<?php

namespace App\Models;

use App\Support\Audience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A course: lessons taken in order. */
class Course extends Model
{
    protected static function booted(): void
    {
        // Its lessons go with it in the database, unannounced: the library keeps what it showed first.
        static::deleting(fn (Course $course) => Video::whereIn('lesson_id', Lesson::where('course_id', $course->id)->select('id'))->get()->each->keepOwnCopy());
    }

    use HasHistory;

    /** What history holds of it, and brings back. */
    public const KEEPS = ['title', 'excerpt', 'body', 'translations'];

    use HasMainImage, HasTranslations, Searchable;

    protected $fillable = ['category', 'library', 'library_months', 'certificate', 'in_order', 'opens_after_days', 'approval', 'price', 'months', 'title', 'slug', 'excerpt', 'body', 'image_id', 'audience', 'published', 'markers'];

    protected $casts = ['library' => 'boolean', 'library_months' => 'integer', 'certificate' => 'boolean', 'in_order' => 'boolean', 'opens_after_days' => 'integer', 'approval' => 'boolean', 'price' => 'integer', 'months' => 'integer', 'published' => 'boolean', 'markers' => 'array'];

    /** Courses are written in the writing box, not built from blocks. */
    public ?array $blocks = null;

    /** What this reader is shown in lists: published, and for them. Editors see every published one. */
    public static function offered(?User $user): Builder
    {
        $audience = new Audience($user);

        return self::where('published', true)
            ->when(! $user?->role->editsContent(), fn ($query) => $query->whereIn('audience', array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)))));
    }

    /** @return array<string, int> each category with how many courses it has for this reader */
    public static function categories(?User $user): array
    {
        return self::offered($user)->whereNotNull('category')->orderBy('category')->pluck('category')->countBy()->all();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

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
