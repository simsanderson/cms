<?php

namespace App\Http\Controllers\Admin;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\MemberLevel;
use App\Models\Program;
use App\Models\User;
use App\Services\Enrollment as Enrolling;
use App\Services\PaymentPlans;
use App\Services\Progress;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class EnrollmentsController extends ListController
{
    protected array $sortable = ['id', 'ends_at'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected array $searchable = ['id'];

    protected function title(): string
    {
        return __('Enrollments');
    }

    protected function query(Request $request): Builder
    {
        return Enrollment::query()->with(['user', 'course', 'program', 'memberLevel', 'order.plan']);
    }

    protected function searchMore(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->orWhereHas('course', fn ($course) => $course->where('title', 'like', $like))
            ->orWhereHas('program', fn ($program) => $program->where('title', 'like', $like))
            ->orWhereHas('memberLevel', fn ($level) => $level->where('name', 'like', $like));
    }

    protected function columns(): array
    {
        return ['student' => __('Student'), 'what' => __('Enrolled in'), 'progress' => __('Progress'), 'id' => __('Since'), 'ends_at' => __('Until'), 'how' => __('Paid by'), 'status' => __('Status')];
    }

    protected function cells(Model $one): array
    {
        return [
            'student' => $one->user->name.' ('.$one->user->email.')',
            'what' => $one->course?->title ?? $one->program?->title ?? __('Membership: :name', ['name' => $one->memberLevel?->name]),
            'progress' => $this->progress($one),
            'id' => $one->created_at->translatedFormat('j F Y'),
            'ends_at' => $one->ends_at?->translatedFormat('j F Y') ?? __('No end'),
            'how' => $one->order ? __('Order :number', ['number' => $one->order->number()]) : __('Without payment'),
            'status' => match (true) {
                $one->ended_at !== null => __('Ended'),
                (bool) $one->ends_at?->isPast() => __('Expired'),
                default => __('Running'),
            },
        ];
    }

    private function progress(Model $one): string
    {
        $progress = app(Progress::class);

        if ($one->course) {
            $at = $progress->course($one->course, $one->user_id);

            return __(':done of :total lessons', ['done' => $at->done, 'total' => $at->of]);
        }

        if (! $one->program) {
            return '';
        }

        $at = $progress->program($one->program, $one->user_id);

        return __(':done of :total courses', ['done' => $at->done, 'total' => $at->of]);
    }

    protected function headerActions(): array
    {
        $choices = Course::orderBy('title')->get()->mapWithKeys(fn (Course $one) => ["course:{$one->id}" => __('Course: :name', ['name' => $one->title])])->all()
            + Program::orderBy('title')->get()->mapWithKeys(fn (Program $one) => ["program:{$one->id}" => __('Program: :name', ['name' => $one->title])])->all()
            + MemberLevel::orderBy('rank')->get()->mapWithKeys(fn (MemberLevel $one) => ["level:{$one->id}" => __('Membership: :name', ['name' => $one->name])])->all();

        return [$choices ? Act::form(__('Enroll someone'), '/admin/enrollments', [
            Field::make('email', __('Student'), 'person') + ['search' => '/admin/enrollments/people', 'pick' => 'email'],
            Field::make('what', __('Enroll in'), 'select', $choices),
        ], ['email' => '', 'what' => array_key_first($choices)], submit: __('Enroll')) : null];
    }

    protected function actions(Model $one): array
    {
        $running = $one->ended_at === null && ! $one->ends_at?->isPast();

        return [
            $one->order && auth()->user()->can('users') ? Act::go(__('Order'), "/admin/orders/{$one->order_id}") : null,
            $running ? Act::send(__('End enrollment'), "/admin/enrollments/{$one->id}", 'delete', $one->order?->plan?->running() ? __('End this enrollment now? Any payment is not given back, and the payments still to come are stopped.') : __('End this enrollment now? Any payment is not given back.'), true) : null,
        ];
    }

    public function store(Request $request, Enrolling $enrolling)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'what' => ['required', 'regex:/^(course|program|level):\d+$/']]);
        $user = User::where('email', mb_strtolower(trim($data['email'])))->first();

        if (! $user) {
            throw ValidationException::withMessages(['email' => __('No account has that email address.')]);
        }

        [$kind, $id] = explode(':', $data['what']);
        $what = match ($kind) {
            'course' => Course::findOrFail($id),
            'program' => Program::findOrFail($id),
            default => MemberLevel::findOrFail($id),
        };

        if (! $enrolling->of($what, $user)) {
            $enrolling->enroll($what, $user->id, $what->months);
        }

        Notice::success(__('Enrolled'));

        return back();
    }

    public function destroy(int $id, PaymentPlans $plans)
    {
        $one = Enrollment::with('order.plan')->findOrFail($id);
        Enrollment::whereKey($id)->whereNull('ended_at')->update(['ended_at' => now()]);
        $plan = $one->order?->plan;

        $plan && ! $plans->stop($plan)
            ? Notice::error(__('Ended, but PayPal would not stop the payments just now'), __('It will be tried again. You can also cancel it in PayPal.'))
            : Notice::success(__('Ended'));

        return back();
    }

    protected function filters(): array
    {
        return [
            'status' => ['label' => __('Status'), 'options' => ['running' => __('Running'), 'ended' => __('Ended')],
                'apply' => fn ($query, string $value) => $value === 'running' ? $query->running() : $query->whereNotIn('id', Enrollment::running()->select('id'))],
            'course' => ['label' => __('Course'),
                'options' => \App\Models\Course::whereIn('id', Enrollment::select('course_id'))->orderBy('title')->pluck('title', 'id')->all(),
                'apply' => fn ($query, string $value) => $query->where('course_id', (int) $value)],
        ];
    }

    protected function about(): ?string
    {
        return __('Who is in which course, and how far they have got.');
    }
}
