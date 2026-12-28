<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Proof that someone finished a course or program, under the name it had then. */
class Certificate extends Model
{
    protected $fillable = ['code', 'user_id', 'course_id', 'program_id', 'name', 'title', 'issued_at', 'withdrawn_at'];

    protected $casts = ['issued_at' => 'datetime', 'withdrawn_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** The title in the reader's language, unless it has been renamed since. */
    public function shownTitle(): string
    {
        $what = $this->course ?? $this->program;

        return $what && $what->title === $this->title ? $what->shown('title') : $this->title;
    }

    public function url(): string
    {
        return url('/certificate/'.$this->code);
    }
}
