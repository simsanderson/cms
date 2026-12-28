<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Course;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Services\Enrollment;
use App\Services\Progress;
use App\Support\Audience;

class ProgramController extends Controller
{
    use ReadsContent;

    public function index()
    {
        $user = auth()->user();
        $audience = new Audience($user);

        return view('courses.programs', ['programs' => Program::where('published', true)
            ->when(! $user?->role->editsContent(), fn ($query) => $query->whereIn('audience', array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)))))
            ->with('image')->orderBy('title')->simplePaginate(24)]);
    }

    public function show(string $slug, Enrollment $enrollment, Progress $progress)
    {
        $program = Program::where('slug', $slug)->firstOrFail();

        if (! $this->mayRead($program)) {
            return $this->refuse($program);
        }

        $courses = $program->courses()->when(! auth()->user()?->role->editsContent(), fn ($query) => $query->where('published', true))->get();

        $user = auth()->id();
        $complete = $user ? $courses->filter(fn (Course $course) => $progress->course($course, $user)->complete)->pluck('id') : collect();
        $finished = $user && ProgramStudent::where('program_id', $program->id)->where('user_id', $user)->whereNotNull('finished_at')->exists();

        return response()->view('courses.program', ['complete' => $complete, 'finished' => $finished, 'program' => $program, 'courses' => $courses, 'first' => $enrollment->needs($program, auth()->user())])
            ->header('Cache-Control', 'private, no-store');
    }
}
