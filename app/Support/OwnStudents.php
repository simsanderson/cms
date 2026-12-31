<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Course;
use App\Models\Registration;
use App\Models\User;
use App\Services\Academy;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where the site runs a school, a teacher sees what is handed in and asked by the students of their own classes,
 * and in courses that name them to grade. Editors and the principal see all of it.
 */
class OwnStudents
{
    private function __construct(
        /** @var array<int, list<int>> course => the students of their classes in it */
        private array $students,
        /** @var list<int> courses that name them */
        private array $named,
    ) {}

    /** Null when this person is not held to their own students. */
    public static function for(User $user): ?self
    {
        if (! Academy::on() || $user->role->editsContent() || $user->holds(Role::Principal)) {
            return null;
        }

        $students = Registration::where('status', 'registered')
            ->whereHas('schoolClass', fn ($query) => $query->whereJsonContains('teachers', $user->id))
            ->with('schoolClass')->get()
            ->groupBy(fn (Registration $one) => $one->schoolClass->course_id)
            ->map(fn ($places) => $places->pluck('user_id')->unique()->values()->all())->all();
        $named = Course::whereNotNull('markers')->get(['id', 'markers'])
            ->filter(fn (Course $course) => in_array($user->id, array_map('intval', (array) $course->markers), true))
            ->pluck('id')->all();

        return new self($students, $named);
    }

    public function has(int $course, ?int $student): bool
    {
        return in_array($course, $this->named, true) || in_array($student, $this->students[$course] ?? [], true);
    }

    /** Handed-in work they may see. */
    public static function submissions(Builder $query, User $user): Builder
    {
        return ($own = self::for($user)) ? $query->where(function ($query) use ($own) {
            $query->whereRaw('0 = 1')->orWhereHas('work', fn ($work) => $work->whereIn('course_id', $own->named));

            foreach ($own->students as $course => $students) {
                $query->orWhere(fn ($query) => $query->whereIn('user_id', $students)->whereHas('work', fn ($work) => $work->where('course_id', $course)));
            }
        }) : $query;
    }

    /** Questions they may see. */
    public static function questions(Builder $query, User $user): Builder
    {
        return ($own = self::for($user)) ? $query->where(function ($query) use ($own) {
            $query->whereIn('course_id', $own->named);

            foreach ($own->students as $course => $students) {
                $query->orWhere(fn ($query) => $query->where('course_id', $course)->whereIn('user_id', $students));
            }
        }) : $query;
    }
}
