<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Work;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Support\Notice;
use App\Support\Reorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Writing the assignments and tests of a course. */
class WorksController extends Controller
{
    public function create(int $course)
    {
        return $this->editor(Course::findOrFail($course), new Work(['kind' => 'assignment', 'published' => true, 'pass_mark' => 70]));
    }

    public function store(Request $request, int $course)
    {
        $course = Course::findOrFail($course);
        $work = new Work(['position' => (int) $course->works()->max('position') + 1]);
        $work->course_id = $course->id;
        $this->keep($work, $request);

        return redirect("/admin/courses/{$course->id}/edit");
    }

    public function edit(int $id)
    {
        $work = Work::findOrFail($id);

        return $this->editor($work->course, $work);
    }

    public function update(Request $request, int $id)
    {
        $this->keep(Work::findOrFail($id), $request);

        return back();
    }

    public function move(Request $request, int $id)
    {
        $by = (int) $request->validate(['by' => ['required', Rule::in([-1, 1])]])['by'];
        $work = Work::findOrFail($id);
        $order = $work->course->works()->pluck('id')->all();
        $at = array_search($work->id, $order, true);

        if (isset($order[$at + $by])) {
            [$order[$at], $order[$at + $by]] = [$order[$at + $by], $order[$at]];

            foreach ($order as $position => $one) {
                Work::whereKey($one)->update(['position' => $position]);
            }
        }

        return back();
    }

    /** The whole order at once, as left by dragging. */
    public function order(Request $request, int $course)
    {
        Reorder::keep(Course::findOrFail($course)->works(), $request);

        return back();
    }

    public function destroy(int $id)
    {
        $work = Work::findOrFail($id);
        $work->removeFiles();
        $work->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function keep(Work $work, Request $request): void
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(Work::KINDS)],
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:100000'],
            'lesson_id' => ['nullable', 'integer', Rule::exists('lessons', 'id')->where('course_id', $work->course_id)],
            'published' => ['boolean'],
            'pass_mark' => ['required', 'integer', 'min:0', 'max:100'],
            'attempts' => ['nullable', 'integer', 'min:1', 'max:100'],
            'questions' => ['exclude_unless:kind,test', 'required', 'array', 'max:100'],
            'questions.*.id' => ['nullable', 'alpha_num', 'max:20'],
            'questions.*.q' => ['required', 'string', 'max:1000'],
            'questions.*.type' => ['required', Rule::in(Work::QUESTIONS)],
            'questions.*.options' => ['array', 'max:20'],
            'questions.*.options.*' => ['nullable', 'string', 'max:500'],
            'questions.*.right' => ['array', 'max:20'],
            'questions.*.right.*' => ['integer', 'min:0'],
            'questions.*.answers' => ['array', 'max:20'],
            'questions.*.answers.*' => ['nullable', 'string', 'max:500'],
            'translations' => ['nullable', 'array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.body' => ['nullable', 'string', 'max:100000'],
        ], ['questions.required' => __('A test needs at least one question.')]);

        $work->fill(array_diff_key($data, ['translations' => 1, 'questions' => 1]));
        $work->questions = $data['kind'] === 'test' ? self::questions(array_values($data['questions'])) : null;
        $work->translations = CoursesController::translations($data, ['title', 'body']);
        $work->save();
        Notice::success(__('Saved'));
    }

    /** Each as it is kept, or a word on what is missing from it. */
    public static function questions(array $questions): array
    {
        return array_map(function (array $one, int $i) {
            $filled = fn (array $list) => array_filter(array_map(fn ($text) => trim((string) $text), $list), fn (string $text) => $text !== '');
            $kept = ['id' => ($one['id'] ?? null) ?: Str::random(8), 'q' => $one['q'], 'type' => $one['type'], 'options' => [], 'right' => [], 'answers' => []];
            $fail = fn (string $why) => throw ValidationException::withMessages(["questions.$i.q" => $why]);

            if (in_array($one['type'], ['one', 'many'], true)) {
                // Blank choices are dropped, and the marks move with the ones that stay.
                $options = $filled($one['options'] ?? []);
                $places = array_keys($options);
                $kept['options'] = array_values($options);
                $kept['right'] = array_values(array_unique(array_filter(array_map(fn ($at) => array_search((int) $at, $places, true), $one['right'] ?? []), fn ($at) => $at !== false)));

                if (count($kept['options']) < 2) {
                    $fail(__('Give at least two choices.'));
                }

                if ($kept['right'] === [] || ($one['type'] === 'one' && count($kept['right']) > 1)) {
                    $fail($one['type'] === 'one' ? __('Mark the one right choice.') : __('Mark the right choices.'));
                }
            }

            if ($one['type'] === 'text') {
                $kept['answers'] = array_values($filled($one['answers'] ?? []));

                if ($kept['answers'] === []) {
                    $fail(__('Write at least one answer that counts as right.'));
                }
            }

            return $kept;
        }, $questions, array_keys($questions));
    }

    private function editor(Course $course, Work $work)
    {
        return Inertia::render('work', [
            'title' => $work->exists ? $work->title : __('New assignment or test'),
            'id' => $work->id,
            'course' => $course->only(['id', 'title']),
            'lessons' => $course->lessons->map->only(['id', 'title'])->values(),
            'record' => [
                'kind' => $work->kind, 'title' => $work->title ?? '', 'body' => $work->body ?? '', 'lesson_id' => $work->lesson_id,
                'published' => (bool) $work->published, 'pass_mark' => $work->pass_mark, 'attempts' => $work->attempts ?? '',
                'questions' => $work->questions ?? [], 'translations' => CoursesController::words($work->translations),
            ],
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready() && Gate::allows('content'),
            'view' => $work->exists ? url("courses/{$course->slug}/work/{$work->id}") : null,
        ]);
    }
}
