<?php

namespace App\Http\Controllers\Admin;

use App\Support\OwnStudents;
use App\Models\CourseQuestion;
use App\Services\Notifier;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class QuestionsController extends ListController
{
    protected array $sortable = ['created_at'];

    protected string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    protected array $searchable = ['body', 'name'];

    protected function title(): string
    {
        return __('Questions');
    }

    protected function query(Request $request): Builder
    {
        return OwnStudents::questions(CourseQuestion::query()->with('course')->whereNull('parent_id'), $request->user());
    }

    protected function columns(): array
    {
        return ['name' => __('Student'), 'body' => __('Question'), 'course' => __('Course'), 'created_at' => __('Asked'), 'status' => __('Status')];
    }

    protected function cells(Model $one): array
    {
        return [
            'name' => $one->name, 'body' => Str::limit($one->body, 90), 'course' => $one->course->title,
            'created_at' => $one->created_at->translatedFormat('j F Y'), 'status' => $one->answered_at ? __('Answered') : __('Waiting'),
        ];
    }

    protected function filters(): array
    {
        return [
            'status' => ['label' => __('Status'), 'default' => 'waiting',
                'options' => ['waiting' => __('Waiting'), 'answered' => __('Answered')],
                'apply' => fn ($query, string $value) => $value === 'waiting' ? $query->whereNull('answered_at') : $query->whereNotNull('answered_at')],
            'course' => ['label' => __('Course'),
                'options' => Course::whereIn('id', OwnStudents::questions(CourseQuestion::query(), auth()->user())->select('course_id'))->orderBy('title')->pluck('title', 'id')->all(),
                'apply' => fn ($query, string $value) => $query->where('course_id', (int) $value)],
        ];
    }

    protected function actions(Model $one): array
    {
        return [
            Act::go($one->answered_at ? __('Open') : __('Answer'), "/admin/questions/{$one->id}"),
            Act::delete("/admin/questions/{$one->id}", __('Delete this question and its answers?')),
        ];
    }

    public function show(int $id)
    {
        $one = OwnStudents::questions(CourseQuestion::with(['course', 'lesson', 'user', 'replies'])->whereNull('parent_id'), auth()->user())->findOrFail($id);

        return Inertia::render('question', [
            'title' => __('Question'),
            'id' => $one->id,
            'course' => $one->course->title,
            'lesson' => $one->lesson?->title,
            'email' => $one->user?->email,
            'said' => collect([$one])->concat($one->replies)->map(fn (CourseQuestion $said) => [
                'id' => $said->id, 'name' => $said->name, 'staff' => $said->staff, 'body' => $said->body,
                'at' => $said->created_at->translatedFormat('j F Y'),
            ])->values(),
        ]);
    }

    public function answer(Request $request, int $id, Notifier $notifier)
    {
        $one = OwnStudents::questions(CourseQuestion::with(['course', 'user'])->whereNull('parent_id'), $request->user())->findOrFail($id);
        $body = trim($request->validate(['answer' => ['required', 'string', 'max:5000']])['answer']);

        $one->replies()->create([
            'course_id' => $one->course_id, 'lesson_id' => $one->lesson_id, 'user_id' => $request->user()->id,
            'name' => $request->user()->name, 'body' => $body, 'staff' => true,
        ]);
        $one->update(['answered_at' => now()]);

        $failed = $one->user ? $notifier->send([$one->user], fn () => __('Your question was answered'),
            fn () => $one->course->shown('title').': '.Str::limit($body, 500), url($one->path()), [], 'answered') : [];

        $failed
            ? Notice::error(__('Answered, but they could not be told'), implode(', ', $failed))
            : Notice::success(__('Answered'));

        return redirect('/admin/questions');
    }

    public function destroy(int $id)
    {
        OwnStudents::questions(CourseQuestion::whereNull('parent_id'), auth()->user())->findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return redirect('/admin/questions');
    }



    protected function about(): ?string
    {
        return __('What students asked under a lesson.');
    }
}
