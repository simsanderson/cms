<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\OpensCourses;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Media;
use App\Services\Enrollment;
use App\Services\Progress;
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

    public function show(string $slug, Enrollment $enrollment, Progress $progress)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if (! $this->mayRead($course)) {
            return $this->refuse($course);
        }

        ['open' => $open, 'buy' => $buy] = $enrollment->course($course, auth()->user());

        // Shut and not for sale: nothing here for them.
        if (! $open && ! $buy) {
            return $this->shut($course);
        }

        $user = auth()->id();
        $done = $user ? $progress->lessons($course, $user) : collect();
        $lessons = $this->lessons($course);

        return response()->view('courses.show', [
            'progress' => $user ? $progress->course($course, $user) : null, 'done' => $done,
            'next' => $lessons->first(fn (Lesson $one) => ! $done->contains($one->id)),
            'course' => $course, 'open' => $open, 'lessons' => $lessons, 'works' => $open ? $this->works($course) : collect(),
            'programs' => $open ? collect() : $course->programs()->where('published', true)->whereNotNull('price')->get(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function lesson(Request $request, string $slug, int $lesson, Progress $progress)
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
            'done' => $user ? $progress->lessons($course, $user->id) : collect(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** The student says they have finished a lesson, or takes it back. */
    public function finished(Request $request, string $slug, int $lesson, Progress $progress)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($shut = $this->shut($course)) {
            return $shut;
        }

        $lessons = $this->lessons($course);
        $at = $lessons->search(fn (Lesson $one) => $one->id === $lesson);
        abort_if($at === false, 404);
        $done = $request->boolean('done');
        $progress->mark($lesson, $request->user()->id, $done);

        if (! $done) {
            return redirect("/courses/{$course->slug}/{$lesson}");
        }

        $progress->finish($course, $request->user()->id);
        $after = $lessons[$at + 1] ?? null;

        return redirect('/courses/'.$course->slug.($after ? '/'.$after->id : ''));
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
