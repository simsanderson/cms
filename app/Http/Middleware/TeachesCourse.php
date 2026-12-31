<?php

namespace App\Http\Middleware;

use App\Models\Lesson;
use App\Models\Work;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The lessons, assignments and tests of a course are written by those who run courses and by its teachers. */
class TeachesCourse
{
    public function handle(Request $request, Closure $next): Response
    {
        $at = $request->route()->uri();
        // The course is named in the address, or is the one the lesson or assignment is in.
        $course = match (true) {
            str_contains($at, 'lessons/{id}') => Lesson::findOrFail($request->route('id'))->course_id,
            str_contains($at, 'work/{id}') => Work::findOrFail($request->route('id'))->course_id,
            default => $request->route('course') ?? $request->route('id'),
        };

        abort_unless($request->user()->writes((int) $course), 403);

        return $next($request);
    }
}
