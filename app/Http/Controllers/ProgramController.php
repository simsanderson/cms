<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Program;
use App\Services\Enrollment;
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

    public function show(string $slug, Enrollment $enrollment)
    {
        $program = Program::where('slug', $slug)->firstOrFail();

        if (! $this->mayRead($program)) {
            return $this->refuse($program);
        }

        $courses = $program->courses()->when(! auth()->user()?->role->editsContent(), fn ($query) => $query->where('published', true))->get();

        return response()->view('courses.program', ['program' => $program, 'courses' => $courses, 'first' => $enrollment->needs($program, auth()->user())])
            ->header('Cache-Control', 'private, no-store');
    }
}
