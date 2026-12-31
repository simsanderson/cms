<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\OpensCourses;
use App\Models\Course;
use App\Models\Submission;
use App\Models\Work;
use App\Services\Coursework;
use App\Services\MediaLibrary;
use App\Services\Progress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WorkController extends Controller
{
    use OpensCourses;

    public function show(Request $request, string $slug, int $work)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($shut = $this->shut($course)) {
            return $shut;
        }

        $work = $this->find($course, $work);
        $user = $request->user();

        return response()->view('courses.work', [
            'course' => $course, 'work' => $work,
            'handed' => $user ? $work->submissions()->where('user_id', $user->id)->orderByDesc('id')->get()->each->setRelation('work', $work) : collect(),
            'takes' => $user && $work->takes($user->id),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, string $slug, int $work, Coursework $coursework)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($shut = $this->shut($course)) {
            return $shut;
        }

        $work = $this->find($course, $work);
        $user = $request->user();
        $back = redirect('/courses/'.$course->slug.'/work/'.$work->id);

        // Pressed twice, it is still handed in once.
        return Cache::lock("work:{$work->id}:{$user->id}", 30)->block(10, function () use ($request, $work, $user, $coursework, $back) {
            if (! $work->takes($user->id)) {
                return $back;
            }

            if ($work->kind === 'test') {
                $rules = [];

                foreach ($work->questions ?? [] as $question) {
                    $rules["a.{$question['id']}"] = match ($question['type']) {
                        'many' => ['required', 'array', 'max:20'],
                        'one' => ['required', 'integer'],
                        'text' => ['required', 'string', 'max:500'],
                        default => ['required', 'string', 'max:20000'],
                    };
                }

                $request->validate($rules, ['a.*.required' => __('Answer this question.')]);
                $made = $coursework->mark($work, (array) $request->input('a'));
            } else {
                $data = $request->validate([
                    'text' => ['nullable', 'required_without:file', 'string', 'max:100000'],
                    'file' => ['nullable', 'file', 'max:'.MediaLibrary::MAX_KILOBYTES, 'mimetypes:'.implode(',', array_keys(MediaLibrary::TYPES))],
                ], [
                    'text.required_without' => __('Write your answer, or choose a file.'),
                    'file.mimetypes' => __('That kind of file cannot be uploaded.'), 'file.max' => __('That file is too large.'),
                ]);
                $file = $request->file('file');
                $made = ['status' => 'waiting', 'text' => $data['text'] ?? null];

                if ($file) {
                    // Kept where the web server cannot hand it out, under a name of our own.
                    $made['file'] = $file->storeAs("submissions/{$user->id}", Str::uuid().'.'.MediaLibrary::TYPES[$file->getMimeType()], 'local');
                    $made['file_name'] = Str::limit($file->getClientOriginalName(), 190, '');
                }
            }

            $submission = Submission::create($made + ['work_id' => $work->id, 'user_id' => $user->id]);

            if ($submission->status === 'waiting') {
                $coursework->tellMarkers($submission);
            }

            return $back;
        });
    }

    /** What was handed in, for the one who did and those who mark it. */
    public function file(Request $request, Submission $submission)
    {
        abort_unless($submission->user_id === $request->user()->id || (Gate::allows('mark') && (\App\Support\OwnStudents::for($request->user())?->has($submission->work->course_id, $submission->user_id) ?? true)), 404);
        abort_unless($submission->file && Storage::disk('local')->exists($submission->file), 404);
        $extension = pathinfo($submission->file, PATHINFO_EXTENSION);
        $name = (Str::slug(pathinfo($submission->file_name, PATHINFO_FILENAME)) ?: 'file').'.'.$extension;

        return Storage::disk('local')->download($submission->file, $name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private function find(Course $course, int $id): Work
    {
        $work = $course->works()->findOrFail($id);
        abort_unless($work->published || auth()->user()?->writes($work->course_id), 404);
        abort_if(app(Progress::class)->opensOn($course, auth()->user()) !== null, 403, __('These lessons are not open yet.'));
        // In a course taken in order, what follows a lesson waits for that lesson.
        $lessons = $course->lessons()->where('published', true)->get();
        abort_if($work->lesson_id && $lessons->contains('id', $work->lesson_id) && ! app(Progress::class)->open($course, auth()->user(), $lessons)->contains($work->lesson_id), 403, __('Finish the earlier lessons first.'));

        return $work;
    }
}
