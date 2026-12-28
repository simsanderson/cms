<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** An assignment or a test in a course. */
class Work extends Model
{
    use HasTranslations;

    public const KINDS = ['assignment', 'test'];

    /** One right choice, several, a short answer that can be matched, or writing that staff read. */
    public const QUESTIONS = ['one', 'many', 'text', 'written'];

    protected $fillable = ['lesson_id', 'kind', 'position', 'title', 'body', 'questions', 'pass_mark', 'attempts', 'published'];

    protected $casts = ['questions' => 'array', 'published' => 'boolean', 'pass_mark' => 'integer', 'attempts' => 'integer', 'position' => 'integer', 'lesson_id' => 'integer'];

    public ?array $blocks = null;

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    /** Whether this person may hand it in (again). */
    public function takes(int $user): bool
    {
        $handed = $this->submissions()->where('user_id', $user)->orderByDesc('id')->get();
        $last = $handed->first();

        if (! $last) {
            return true;
        }

        if ($last->status !== 'redo' || $handed->contains('status', 'passed')) {
            return false;
        }

        if ($this->kind !== 'test' || ! $this->attempts) {
            return true;
        }

        // Enrolling again gives the tries afresh.
        $since = Enrollment::running()->where('user_id', $user)->where(fn ($query) => $query->where('course_id', $this->course_id)
            ->orWhereIn('program_id', $this->course->programs()->pluck('programs.id')))->min('created_at');

        return $handed->when($since, fn ($handed) => $handed->where('created_at', '>=', Carbon::parse($since)))->count() < $this->attempts;
    }

    /** The files handed in go with it; the database takes the rows itself and would leave them. */
    public function removeFiles(): void
    {
        Storage::disk('local')->delete($this->submissions()->whereNotNull('file')->pluck('file')->all());
    }
}
