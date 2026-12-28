<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Course;
use App\Services\Enrollment;

trait OpensCourses
{
    use ReadsContent;

    /** What to answer when this person may not be in the course, or its programs do not let them in yet. */
    private function shut(Course $course)
    {
        if (! $this->mayRead($course)) {
            return $this->refuse($course);
        }

        ['open' => $open, 'first' => $first] = app(Enrollment::class)->course($course, auth()->user());

        return match (true) {
            $open => null,
            auth()->guest() => redirect()->guest(route('login')),
            $first === null => abort(403, __('This is for other members.')),
            default => response()->view('courses.shut', ['course' => $course, 'first' => $first], 403),
        };
    }
}
