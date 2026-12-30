<?php

namespace App\Http\Controllers\Admin;

use App\Models\Application;
use App\Models\Enrollment;
use App\Models\FormEntry;
use App\Models\Course;
use App\Models\Program;
use App\Services\Admissions;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ApplicationsController extends ListController
{
    protected array $sortable = ['id'];

    protected string $defaultSort = 'id';

    // The longest waiting comes first.
    protected string $defaultDirection = 'asc';

    protected array $searchable = ['note'];

    protected function title(): string
    {
        return __('Applications');
    }

    protected function query(Request $request): Builder
    {
        return Application::query()->with(['user', 'course', 'program']);
    }

    protected function searchMore(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->orWhereHas('course', fn ($course) => $course->where('title', 'like', $like))
            ->orWhereHas('program', fn ($program) => $program->where('title', 'like', $like));
    }

    protected function columns(): array
    {
        return ['who' => __('Who'), 'what' => __('Applied for'), 'note' => __('What they wrote'), 'id' => __('When'), 'status' => __('Status')];
    }

    protected function cells(Model $one): array
    {
        return [
            'who' => $one->user->name.' ('.$one->user->email.')', 'what' => $one->what()->title, 'note' => $one->note,
            'id' => $one->created_at->translatedFormat('j F Y'), 'status' => $one->statusLabel(),
        ];
    }

    protected function filters(): array
    {
        $courses = Course::whereIn('id', Application::whereNotNull('course_id')->select('course_id'))->pluck('title', 'id');
        $programs = Program::whereIn('id', Application::whereNotNull('program_id')->select('program_id'))->pluck('title', 'id');

        return [
            'status' => ['label' => __('Status'), 'default' => 'waiting',
                'options' => ['waiting' => __('Waiting for an answer'), 'approved' => __('Approved'), 'declined' => __('Not approved')],
                'apply' => fn ($query, string $value) => $query->where('status', $value)],
            'for' => ['label' => __('Applied for'),
                'options' => $programs->mapWithKeys(fn ($title, $id) => ["p$id" => $title])->all() + $courses->mapWithKeys(fn ($title, $id) => ["c$id" => $title])->all(),
                'apply' => fn ($query, string $value) => $query->where($value[0] === 'p' ? 'program_id' : 'course_id', (int) substr($value, 1))],
        ];
    }

    protected function bulk(): array
    {
        return [
            ['label' => __('Approve'), 'url' => '/admin/applications/approve', 'confirm' => __('Approve everyone ticked? Each is told, and sent the link to pay where there is a price.')],
            ['label' => __('Decline'), 'url' => '/admin/applications/decline', 'confirm' => __('Decline everyone ticked? Each is told by email.')],
        ];
    }

    public function approveMany(Request $request, Admissions $admissions)
    {
        return $this->many($request, fn (Application $one) => $admissions->approve($one, $request->user()->id)[1]);
    }

    public function declineMany(Request $request, Admissions $admissions)
    {
        return $this->many($request, fn (Application $one) => $admissions->decline($one, $request->user()->id, null));
    }

    private function many(Request $request, Closure $answer)
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']])['ids'];
        $done = 0;
        $failed = [];

        // Only those still waiting: one already answered is not answered again.
        foreach (Application::with(['user', 'course', 'program'])->whereKey($ids)->where('status', 'waiting')->get() as $one) {
            $failed = [...$failed, ...$answer($one)];
            $done++;
        }

        $failed === []
            ? Notice::success(trans_choice(':count application answered|:count applications answered', $done))
            : Notice::error(__('Answered, but some emails were not sent'), implode(', ', array_unique($failed)));

        return back();
    }

    protected function actions(Model $one): array
    {
        return [
            Act::go(__('Open'), "/admin/applications/{$one->id}"),
            ...$this->answers($one),
        ];
    }

    /** @return list<array<string, mixed>|null> */
    private function answers(Model $one): array
    {
        return [
            $one->status !== 'approved' ? Act::send(__('Approve'), "/admin/applications/{$one->id}/approve") : null,
            $one->status !== 'declined' ? Act::form(__('Decline'), "/admin/applications/{$one->id}/decline", [
                Field::make('about', __('What happens'), 'note', help: __('They are told by email that it was not approved.')),
                Field::make('reason', __('What to tell them (optional)'), 'textarea'),
            ], ['reason' => ''], submit: __('Decline')) : null,
        ];
    }

    /** Everything known about who is asking, to be read before answering. */
    public function show(Request $request, int $id)
    {
        $one = Application::with(['user', 'course', 'program'])->findOrFail($id);
        $user = $one->user;
        $said = fn (?array $answers, string $base) => collect($answers)->map(fn (array $answer) => [
            'label' => $answer['label'], 'value' => (string) $answer['value'],
            'url' => isset($answer['file']) ? "$base/{$answer['key']}" : null,
        ])->values();
        // Forms sent with their address, for those who may read forms.
        $forms = $request->user()->can('content')
            ? FormEntry::with('form')->where('answers', 'like', '%'.addcslashes(json_encode($user->email), '%_\\').'%')->latest('id')->limit(20)->get()
            : collect();

        return Inertia::render('application', [
            'title' => __('Application'),
            'applied' => $one->what()->title, 'status' => $one->statusLabel(), 'note' => $one->note,
            'at' => $one->created_at->translatedFormat('j F Y'),
            'person' => ['name' => $user->name, 'email' => $user->email, 'since' => __('Account made :date', ['date' => $user->created_at->translatedFormat('j F Y')])],
            'answers' => $said($user->answers, "/admin/users/{$user->id}/files"),
            'forms' => $forms->map(fn (FormEntry $entry) => [
                'id' => $entry->id, 'name' => $entry->form->name, 'at' => $entry->created_at->translatedFormat('j F Y'),
                'answers' => $said($entry->answers, "/admin/forms/{$entry->form_id}/entries/{$entry->id}/files"),
            ])->values(),
            'courses' => Enrollment::running()->where('user_id', $user->id)->with('course')->get()->pluck('course.title')->filter()->unique()->values(),
            'actions' => array_values(array_filter($this->answers($one))),
        ]);
    }

    public function approve(Request $request, int $id, Admissions $admissions)
    {
        [$did, $failed] = $admissions->approve(Application::with(['user', 'course', 'program'])->findOrFail($id), $request->user()->id);

        match (true) {
            $did === 'blocked' => Notice::error(__('Approved, but nothing was sent'), __('Something else still stands in the way, such as a program they have to finish first or who it is for.')),
            $failed !== [] => Notice::error(__('Approved, but the email to them was not sent'), implode(', ', $failed)),
            default => Notice::success($did === 'sent' ? __('Approved. The link to pay is on its way.') : __('Approved and enrolled')),
        };

        return back();
    }

    public function decline(Request $request, int $id, Admissions $admissions)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:2000']]);
        $failed = $admissions->decline(Application::with(['user', 'course', 'program'])->findOrFail($id), $request->user()->id, $data['reason'] ?? null);

        $failed ? Notice::error(__('Declined, but the email to them was not sent'), implode(', ', $failed)) : Notice::success(__('Declined'));

        return back();
    }

    protected function about(): ?string
    {
        return __('People asking to join a course or program. Read, then approve or decline.');
    }
}
