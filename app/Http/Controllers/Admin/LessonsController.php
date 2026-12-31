<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Media;
use App\Services\FileAccess;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Support\Notice;
use App\Support\Reorder;
use App\Support\VideoLink;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class LessonsController extends Controller
{
    public function create(int $course)
    {
        return $this->editor(Course::findOrFail($course), new Lesson(['published' => true]));
    }

    public function store(Request $request, int $course)
    {
        $course = Course::findOrFail($course);
        $lesson = new Lesson(['position' => (int) $course->lessons()->max('position') + 1]);
        $lesson->course_id = $course->id;
        $this->keep($lesson, $request);

        return redirect("/admin/courses/{$course->id}/edit");
    }

    public function edit(int $id)
    {
        $lesson = Lesson::findOrFail($id);

        return $this->editor($lesson->course, $lesson);
    }

    public function update(Request $request, int $id)
    {
        $this->keep(Lesson::findOrFail($id), $request);

        return back();
    }

    /** One place earlier or later in its course. */
    public function move(Request $request, int $id)
    {
        $by = (int) $request->validate(['by' => ['required', Rule::in([-1, 1])]])['by'];
        $lesson = Lesson::findOrFail($id);
        $order = $lesson->course->lessons()->pluck('id')->all();
        $at = array_search($lesson->id, $order, true);

        if (isset($order[$at + $by])) {
            [$order[$at], $order[$at + $by]] = [$order[$at + $by], $order[$at]];

            foreach ($order as $position => $one) {
                Lesson::whereKey($one)->update(['position' => $position]);
            }
        }

        return back();
    }

    /** The whole order at once, as left by dragging. */
    public function order(Request $request, int $course)
    {
        Reorder::keep(Course::findOrFail($course)->lessons(), $request);

        return back();
    }

    public function destroy(int $id)
    {
        Lesson::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function keep(Lesson $lesson, Request $request): void
    {
        $kind = fn (string $type) => Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', "{$type}/%"));
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:200000'],
            'part' => ['nullable', 'string', 'max:200'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:6000'],
            'video_url' => ['nullable', 'string', 'max:500', function (string $name, mixed $value, Closure $fail) {
                if (! VideoLink::embed($value)) {
                    $fail(__('Use the address of a YouTube or Vimeo video.'));
                }
            }],
            'video_id' => ['nullable', 'integer', $kind('video')],
            'audio_id' => ['nullable', 'integer', $kind('audio')],
            'files' => ['array', 'max:30'],
            'files.*' => ['integer', 'distinct', Rule::exists('media', 'id')],
            'published' => ['boolean'],
            'translations' => ['nullable', 'array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.body' => ['nullable', 'string', 'max:200000'],
        ], ['video_id.exists' => __('Choose a video file.'), 'audio_id.exists' => __('Choose an audio file.')]);

        // What is already with a lesson of this course may be used in another of them.
        $there = Lesson::where('course_id', $lesson->course_id)->get()->flatMap(fn (Lesson $one) => [$one->video_id, $one->audio_id, ...($one->files ?? [])])
            ->filter()->map(fn ($id) => (int) $id)->values()->all();

        foreach (['video_id' => [$data['video_id'] ?? null], 'audio_id' => [$data['audio_id'] ?? null], 'files' => $data['files'] ?? []] as $field => $ids) {
            foreach (array_filter($ids) as $id) {
                if (! Media::mayUse($request->user(), (int) $id, $there)) {
                    throw ValidationException::withMessages([$field => __('Use a file you uploaded yourself.')]);
                }
            }
        }

        $lesson->fill(array_diff_key($data, ['translations' => 1]));
        $lesson->files = array_map(intval(...), array_values($data['files'] ?? [])) ?: null;
        $lesson->translations = CoursesController::translations($data, ['title', 'body']);
        $lesson->save();
        $lesson->keepFiles(app(FileAccess::class));
        Notice::success(__('Saved'));
    }

    private function editor(Course $course, Lesson $lesson)
    {
        $media = fn (?Media $one) => $one?->only(['id', 'title', 'ext']);

        return Inertia::render('lesson', [
            'title' => $lesson->exists ? $lesson->title : __('New lesson'),
            'id' => $lesson->id,
            'course' => $course->only(['id', 'title']),
            'record' => [
                'title' => $lesson->title ?? '', 'part' => $lesson->part ?? '', 'body' => $lesson->body ?? '', 'video_url' => $lesson->video_url ?? '', 'minutes' => $lesson->minutes ?? '',
                'video_id' => $lesson->video_id, 'audio_id' => $lesson->audio_id, 'files' => $lesson->files ?? [],
                'published' => (bool) $lesson->published, 'translations' => CoursesController::words($lesson->translations),
            ],
            'parts' => Lesson::where('course_id', $course->id)->whereNotNull('part')->orderBy('position')->pluck('part')->unique()->values(),
            'video' => $media($lesson->video),
            'audio' => $media($lesson->audio),
            'documents' => $lesson->documents()->map($media)->all(),
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready() && Gate::allows('content'),
            'view' => $lesson->exists ? url("courses/{$course->slug}/{$lesson->id}") : null,
        ]);
    }
}
