<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\User;
use App\Support\Audience;

/** What a person may start: a program's requirement, and the courses that are part of one. */
class Enrollment
{
    /** The program still to be finished before this one, if there is one. */
    public function needs(Program $program, ?User $user): ?Program
    {
        $first = $program->requires;

        if (! $first || $user?->role->editsContent()) {
            return null;
        }

        $done = $user && ProgramStudent::where('user_id', $user->id)->where(fn ($query) => $query
            ->where(fn ($query) => $query->where('program_id', $first->id)->whereNotNull('finished_at'))
            ->orWhere(fn ($query) => $query->where('program_id', $program->id)->where('skip', true)))->exists();

        return $done ? null : $first;
    }

    /**
     * Whether a course that is part of programs is open through any of them. One that is in no
     * published program stands on its own.
     *
     * @return array{open: bool, first: ?Program} and, when shut, what finishing would open it
     */
    public function course(Course $course, ?User $user): array
    {
        $programs = $course->programs()->where('published', true)->get();

        if ($programs->isEmpty() || $user?->role->editsContent()) {
            return ['open' => true, 'first' => null];
        }

        $audience = new Audience($user);
        $first = null;

        foreach ($programs->filter(fn (Program $program) => $audience->allows($program->audience)) as $program) {
            $needed = $this->needs($program, $user);

            if (! $needed) {
                return ['open' => true, 'first' => null];
            }

            $first ??= $needed;
        }

        return ['open' => false, 'first' => $first];
    }
}
