<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** A course as taught in one term: by whom, when, where and to how many. */
class SchoolClass extends Model
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected $table = 'academy_classes';

    protected $fillable = ['term_id', 'course_id', 'requires_course_id', 'section', 'days', 'starts_at', 'ends_at', 'room', 'seats', 'credits', 'teachers', 'published', 'pass_fail'];

    protected $casts = ['days' => 'array', 'teachers' => 'array', 'seats' => 'integer', 'credits' => 'float', 'published' => 'boolean', 'pass_fail' => 'boolean', 'released_at' => 'datetime', 'term_id' => 'integer', 'course_id' => 'integer', 'requires_course_id' => 'integer'];

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function requires(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'requires_course_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class, 'class_id');
    }

    public function name(): string
    {
        return $this->course->title.($this->section ? ' ('.$this->section.')' : '');
    }

    /** @return array<string, string> each day of the week in the reader's language */
    public static function dayNames(string $form = 'l'): array
    {
        return collect(self::DAYS)->mapWithKeys(fn (string $day, int $at) => [$day => Carbon::parse('2024-01-01')->addDays($at)->translatedFormat($form)])->all();
    }

    /** "Mon, Wed 09:00–10:30 · Room 2" */
    public function when(): string
    {
        $days = implode(', ', array_values(array_intersect_key(self::dayNames('D'), array_flip($this->days ?? []))));
        $hours = implode('–', array_filter([$this->starts_at, $this->ends_at]));

        return implode(' · ', array_filter([trim("$days $hours"), $this->room]));
    }

    public function teacherNames(): string
    {
        return User::whereIn('id', $this->teachers ?? [])->orderBy('name')->pluck('name')->implode(', ');
    }

    public function taken(): int
    {
        return $this->registrations()->where('status', 'registered')->count();
    }

    public function full(): bool
    {
        return $this->seats !== null && $this->taken() >= $this->seats;
    }

    public function teaches(User $user): bool
    {
        return in_array($user->id, array_map('intval', $this->teachers ?? []), true);
    }
}
