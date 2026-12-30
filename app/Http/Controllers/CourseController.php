<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\OpensCourses;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Media;
use App\Services\Enrollment;
use App\Services\Progress;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CourseController extends Controller
{
    use OpensCourses;

    public function index(Request $request)
    {
        $words = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        $category = is_string($request->query('category')) && $request->query('category') !== '' ? $request->query('category') : null;

        return view('courses.index', [
            'words' => $words, 'category' => $category, 'categories' => Course::categories(auth()->user()),
            'courses' => Course::offered(auth()->user())
                ->when($category, fn ($query) => $query->where('category', $category))
                ->when($words !== '', fn ($query) => $query->where(function ($query) use ($words) {
                    foreach (['title', 'excerpt', 'body'] as $column) {
                        Search::orContains($query, $column, $words);
                    }
                }))
                ->with('image')->orderBy('title')->simplePaginate(24)->withQueryString(),
        ]);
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
        $may = $progress->open($course, auth()->user(), $lessons);

        return response()->view('courses.show', [
            'may' => $may, 'opensOn' => $progress->opensOn($course, auth()->user()),
            'progress' => $user ? $progress->course($course, $user) : null, 'done' => $done,
            'next' => $lessons->first(fn (Lesson $one) => $may->contains($one->id) && ! $done->contains($one->id)),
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
        $user = $request->user();
        $may = $progress->open($course, $user, $lessons);

        // Taken in order, and not there yet.
        if (! $may->contains($lesson)) {
            return $user ? redirect('/courses/'.$course->slug) : redirect()->guest(route('login'));
        }

        // So their own page can take them back to where they were.
        if ($user) {
            DB::table('course_visits')->upsert(
                ['user_id' => $user->id, 'course_id' => $course->id, 'lesson_id' => $lesson, 'created_at' => now(), 'updated_at' => now()],
                ['user_id', 'course_id'], ['lesson_id', 'updated_at'],
            );
        }

        return response()->view('courses.lesson', [
            'course' => $course, 'lessons' => $lessons, 'lesson' => $lessons[$at], 'works' => $this->works($course)->where('lesson_id', $lesson),
            'before' => $at > 0 ? $lessons[$at - 1] : null, 'after' => $lessons[$at + 1] ?? null,
            'done' => $user ? $progress->lessons($course, $user->id) : collect(), 'may' => $may,
            // Skipping forward is held back until a video has been watched once. Those who write the course may skip.
            'held' => $progress->videos($lessons[$at]) !== [] && ! $user?->role->editsContent() && ! ($user && $progress->watched($lessons[$at], $user->id)),
            'at' => $user ? $progress->positions($lessons[$at], $user->id) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Keeps the student's own note on a lesson; saving it empty removes it. */
    public function note(Request $request, string $slug, int $lesson, Progress $progress)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($this->shut($course)) {
            abort(403);
        }

        $lessons = $this->lessons($course);
        abort_unless($lessons->contains('id', $lesson) && $progress->open($course, $request->user(), $lessons)->contains($lesson), 404);
        $body = trim((string) ($request->validate(['note' => ['nullable', 'string', 'max:20000']])['note'] ?? ''));
        $mine = DB::table('lesson_notes')->where('lesson_id', $lesson)->where('user_id', $request->user()->id);

        if ($body === '') {
            $mine->delete();
        } else {
            DB::table('lesson_notes')->updateOrInsert(['lesson_id' => $lesson, 'user_id' => $request->user()->id], ['body' => $body, 'updated_at' => now()]);
        }

        return redirect("/courses/{$course->slug}/{$lesson}#notes")->with('note_saved', true);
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
        $user = $request->user();

        if (! $progress->open($course, $user, $lessons)->contains($lesson)) {
            return redirect('/courses/'.$course->slug);
        }

        if ($done && ! $user->role->editsContent() && ! $progress->watched($lessons[$at], $user->id)) {
            return redirect("/courses/{$course->slug}/{$lesson}")->withErrors(['watch' => __('Watch the video to the end to finish this lesson.')]);
        }

        $progress->mark($lesson, $request->user()->id, $done);

        if (! $done) {
            return redirect("/courses/{$course->slug}/{$lesson}");
        }

        $progress->finish($course, $request->user()->id);
        $after = $lessons[$at + 1] ?? null;

        return redirect('/courses/'.$course->slug.($after ? '/'.$after->id : ''));
    }

    /** The player saying how far a video has been watched. */
    public function watched(Request $request, string $slug, int $lesson, Progress $progress)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($this->shut($course)) {
            abort(403);
        }

        $lessons = $this->lessons($course);
        $found = $lessons->firstWhere('id', $lesson);
        abort_unless($found && $progress->open($course, $request->user(), $lessons)->contains($lesson), 404);
        $data = $request->validate([
            'source' => ['required', Rule::in($progress->videos($found))],
            'seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'ended' => ['required', 'boolean'],
        ]);
        $progress->watch($found, $request->user()->id, $data['source'], (int) $data['seconds'], (bool) $data['ended']);

        return response()->json(['watched' => $progress->watched($found, $request->user()->id)]);
    }

    /** A lesson's file, only through the course, so it is for those the course is for. */
    public function file(string $slug, int $lesson, Media $media)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($shut = $this->shut($course)) {
            return $shut;
        }

        $lessons = $this->lessons($course);
        $found = app(Progress::class)->open($course, auth()->user(), $lessons)->contains($lesson) ? $lessons->firstWhere('id', $lesson) : null;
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
