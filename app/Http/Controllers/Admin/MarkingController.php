<?php

namespace App\Http\Controllers\Admin;

use App\Support\OwnStudents;
use App\Models\Submission;
use App\Services\Coursework;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Models\Course;
use App\Models\Work;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class MarkingController extends ListController
{
    protected array $sortable = ['id'];

    protected string $defaultSort = 'id';

    // The longest waiting comes first.
    protected string $defaultDirection = 'asc';

    protected array $searchable = ['text'];

    protected function title(): string
    {
        return __('Grading');
    }

    protected function emptyText(): ?string
    {
        return __('Nothing is waiting to be graded.');
    }

    protected function query(Request $request): Builder
    {
        return OwnStudents::submissions(Submission::query()->with(['user', 'work.course']), $request->user());
    }

    protected function searchMore(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->orWhereHas('work', fn ($work) => $work->where('title', 'like', $like));
    }

    protected function columns(): array
    {
        return ['student' => __('Student'), 'work' => __('Work'), 'course' => __('Course'), 'id' => __('Handed in'), 'status' => __('Status')];
    }

    protected function cells(Model $one): array
    {
        return [
            'student' => $one->user->name, 'work' => $one->work->title, 'course' => $one->work->course->title,
            'id' => $one->created_at->translatedFormat('j F Y'), 'status' => $one->statusLabel(),
        ];
    }

    protected function filters(): array
    {
        return [
            'status' => ['label' => __('Status'), 'default' => 'waiting',
                'options' => ['waiting' => __('Waiting to be graded'), 'done' => __('Graded')],
                'apply' => fn ($query, string $value) => $value === 'waiting' ? $query->where('status', 'waiting') : $query->where('status', '!=', 'waiting')],
            'course' => ['label' => __('Course'),
                'options' => Course::whereIn('id', Work::whereIn('id', OwnStudents::submissions(Submission::query(), auth()->user())->select('work_id'))->select('course_id'))->orderBy('title')->pluck('title', 'id')->all(),
                'apply' => fn ($query, string $value) => $query->whereHas('work', fn ($work) => $work->where('course_id', (int) $value))],
        ];
    }

    protected function actions(Model $one): array
    {
        return [Act::go($one->status === 'waiting' ? __('Grade') : __('Open'), "/admin/marking/{$one->id}")];
    }

    public function show(int $id)
    {
        $one = OwnStudents::submissions(Submission::with(['user', 'work.course']), auth()->user())->findOrFail($id);

        return Inertia::render('mark', [
            'title' => $one->work->title,
            'id' => $one->id,
            'kind' => $one->work->kind,
            'course' => $one->work->course->title,
            'instructions' => \App\Support\Html::clean($one->work->body),
            'student' => $one->user->only(['name', 'email']),
            'handed' => $one->created_at->translatedFormat('j F Y'),
            'text' => $one->text,
            'file' => $one->file ? ['name' => $one->file_name, 'url' => url("/my-work/{$one->id}/file")] : null,
            'answers' => collect($one->answers)->map(fn (array $answer) => [
                'q' => $answer['q'], 'ok' => $answer['ok'],
                'given' => in_array($answer['type'], ['one', 'many'], true)
                    ? collect((array) $answer['given'])->map(fn ($at) => $answer['options'][(int) $at] ?? '')->implode(', ')
                    : (string) $answer['given'],
                'right' => $answer['type'] === 'text' ? implode(' / ', $answer['answers']) : collect($answer['right'])->map(fn (int $at) => $answer['options'][$at])->implode(', '),
            ]),
            'record' => ['status' => $one->status === 'waiting' ? 'passed' : $one->status, 'score' => $one->score ?? '', 'comment' => $one->comment ?? ''],
            'current' => $one->statusLabel(),
        ]);
    }

    public function update(Request $request, int $id, Coursework $coursework)
    {
        $one = OwnStudents::submissions(Submission::with(['user', 'work.course']), auth()->user())->findOrFail($id);
        $data = $request->validate([
            'status' => ['required', Rule::in(['passed', 'redo'])],
            'score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'comment' => ['nullable', 'string', 'max:5000'],
        ]);
        $one->update($data + ['marked_by' => $request->user()->id, 'marked_at' => now()]);

        ($failed = $coursework->tellStudent($one))
            ? Notice::error(__('Graded, but they could not be told'), implode(', ', $failed))
            : Notice::success(__('Graded'));

        return redirect('/admin/marking');
    }



    protected function about(): ?string
    {
        return __('Assignments and written answers students handed in.');
    }
}
