<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A student's question about a course, or an answer under one. Only its asker and staff see it. */
class CourseQuestion extends Model
{
    protected $fillable = ['course_id', 'lesson_id', 'user_id', 'parent_id', 'name', 'body', 'staff', 'answered_at'];

    protected $casts = ['staff' => 'boolean', 'answered_at' => 'datetime'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('created_at')->orderBy('id');
    }

    /** Where its asker reads it. */
    public function path(): string
    {
        return '/courses/'.$this->course->slug.($this->lesson_id ? '/'.$this->lesson_id : '').'#questions';
    }
}
