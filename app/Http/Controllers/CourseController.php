<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\OpensCourses;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Media;
use App\Support\Audience;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CourseController extends Controller
{
    use OpensCourses;

    public function index()
    {
        $user = auth()->user();
        $audience = new Audience($user);

        return view('courses.index', ['courses' => Course::where('published', true)
            ->when(! $user?->role->editsContent(), fn ($query) => $query->whereIn('audience', array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)))))
            ->with('image')->orderBy('title')->simplePaginate(24)]);
    }

    public function show(string $slug)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($shut = $this->shut($course)) {
            return $shut;
        }

        return view('courses.show', ['course' => $course, 'lessons' => $this->lessons($course), 'works' => $this->works($course)]);
    }

    public function lesson(Request $request, string $slug, int $lesson)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($shut = $this->shut($course)) {
            return $shut;
        }

        $lessons = $this->lessons($course);
        $at = $lessons->search(fn (Lesson $one) => $one->id === $lesson);
        abort_if($at === false, 404);

        // So their own page can take them back to where they were.
        if ($user = $request->user()) {
            DB::table('course_visits')->upsert(
                ['user_id' => $user->id, 'course_id' => $course->id, 'lesson_id' => $lesson, 'created_at' => now(), 'updated_at' => now()],
                ['user_id', 'course_id'], ['lesson_id', 'updated_at'],
            );
        }

        return response()->view('courses.lesson', [
            'course' => $course, 'lessons' => $lessons, 'lesson' => $lessons[$at], 'works' => $this->works($course)->where('lesson_id', $lesson),
            'before' => $at > 0 ? $lessons[$at - 1] : null, 'after' => $lessons[$at + 1] ?? null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** A lesson's file, only through the course, so it is for those the course is for. */
    public function file(string $slug, int $lesson, Media $media)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($shut = $this->shut($course)) {
            return $shut;
        }

        $found = $this->lessons($course)->firstWhere('id', $lesson);
        $disk = Storage::disk($media->disk);
        abort_unless($found?->uses($media->id) && $disk->exists($media->path), 404);

        $inline = preg_match('~^(audio|video|image)/|^application/pdf$~', $media->type);
        $name = (str($media->title)->slug()->value() ?: $media->name).'.'.$media->ext;
        $response = response()->file($disk->path($media->path), [
            'Content-Type' => $media->type,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    private function works(Course $course)
    {
        return $course->works()->when(! auth()->user()?->role->editsContent(), fn ($query) => $query->where('published', true))->get();
    }

    private function lessons(Course $course)
    {
        return $course->lessons()->when(! auth()->user()?->role->editsContent(), fn ($query) => $query->where('published', true))->get();
    }
}
