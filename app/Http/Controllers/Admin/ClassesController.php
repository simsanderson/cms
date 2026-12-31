<?php

namespace App\Http\Controllers\Admin;

use App\Support\Today;
use App\Models\Course;
use App\Models\Registration;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Models\User;
use App\Services\Academy;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** The classes, their class lists and attendance. Teachers see their own. */
class ClassesController extends SimpleController
{
    protected string $model = SchoolClass::class;

    protected string $path = '/admin/academy/classes';

    protected array $searchable = ['section', 'room'];

    protected array $sortable = ['id'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Classes');
    }

    protected function newLabel(): string
    {
        return __('New class');
    }

    protected function query(Request $request): Builder
    {
        return SchoolClass::query()->with(['course', 'term'])
            ->withCount(['registrations as seated' => fn ($query) => $query->where('status', 'registered')])
            ->when(! Gate::allows('learning'), fn ($query) => $query->whereJsonContains('teachers', $request->user()->id));
    }

    protected function searchMore(Builder $query, string $search): void
    {
        $query->orWhereHas('course', fn ($course) => Search::orContains($course->whereRaw('0 = 1'), 'title', $search));
    }

    protected function columns(): array
    {
        return ['class' => __('Class'), 'term' => __('Term'), 'when' => __('When'), 'teachers' => __('Teachers'), 'seats' => __('Students')];
    }

    protected function cells(Model $class): array
    {
        return [
            'class' => $class->name(), 'term' => $class->term->name, 'when' => $class->when(), 'teachers' => $class->teacherNames(),
            'seats' => $class->seats === null ? (string) $class->seated : $class->seated.' / '.$class->seats,
        ];
    }

    protected function headerActions(): array
    {
        if (! Gate::allows('learning')) {
            return [];
        }

        // Without a term there is nowhere to put a class.
        return Term::exists() ? parent::headerActions() : [Act::go(__('Add a term first'), '/admin/academy/terms')];
    }

    protected function actions(Model $class): array
    {
        $url = "{$this->path}/{$class->id}";

        return array_values(array_filter([
            Act::go(__('Attendance'), $url),
            Gate::allows('learning') || $class->teaches(auth()->user()) ? (Gate::allows('mark') ? Act::go(__('Grades'), $url.'/grades') : null) : null,
            auth()->user()->writes($class->course_id) ? Act::go(__('Lessons and tests'), "/admin/courses/{$class->course_id}/edit") : null,
            Gate::allows('learning') ? Act::form(__('Edit'), $url, $this->fields(), $this->values($class), 'put', heading: __('Edit :name', ['name' => $class->name()])) : null,
            Gate::allows('learning') ? Act::delete($url, __('Delete :name? Its class list, attendance and gradebook go with it. Released grades stay on transcripts.', ['name' => $class->name()])) : null,
        ]));
    }

    protected function fields(): array
    {
        $courses = Course::orderBy('title')->pluck('title', 'id')->all();

        return [
            Field::make('term_id', __('Term'), 'select', Term::orderByDesc('starts_on')->pluck('name', 'id')->all()),
            Field::make('course_id', __('Course'), 'select', $courses, __('What is taught and handed in comes from the course.')),
            Field::make('section', __('Section'), help: __('Only if the course is taught more than once in the term.')),
            Field::make('teachers', __('Teachers'), 'multiselect', User::where('role', '!=', 'member')->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('days', __('Days'), 'multiselect', SchoolClass::dayNames()),
            Field::make('starts_at', __('Starts'), 'time'),
            Field::make('ends_at', __('Ends'), 'time'),
            Field::make('room', __('Room')),
            Field::make('seats', __('Seats'), 'number', help: __('Leave empty for no limit.')),
            Field::make('credits', __('Credits'), 'number'),
            Field::make('pass_fail', __('Pass or fail'), 'toggle', help: __('Off gives letter grades.')),
            Field::make('requires_course_id', __('Required course'), 'select', ['' => __('Nothing')] + $courses),
            Field::make('published', __('Students can see it'), 'toggle'),
        ];
    }

    protected function values(?Model $class): array
    {
        return [
            'term_id' => (string) ($class?->term_id ?? Term::orderByDesc('starts_on')->value('id')),
            'course_id' => (string) ($class?->course_id ?? Course::orderBy('title')->value('id')),
            'section' => $class?->section ?? '', 'teachers' => array_map('strval', $class?->teachers ?? []), 'days' => $class?->days ?? [],
            'starts_at' => $class?->starts_at ?? '', 'ends_at' => $class?->ends_at ?? '', 'room' => $class?->room ?? '',
            'seats' => $class?->seats ?? '', 'credits' => $class?->credits ?? '',
            'requires_course_id' => (string) ($class?->requires_course_id ?? ''), 'published' => $class?->published ?? true,
            'pass_fail' => $class?->pass_fail ?? false,
        ];
    }

    protected function rules(?Model $class): array
    {
        return [
            'term_id' => ['required', Rule::exists('academy_terms', 'id')],
            'course_id' => ['required', Rule::exists('courses', 'id')],
            'section' => ['nullable', 'string', 'max:40'],
            'teachers' => ['array'], 'teachers.*' => [Rule::exists('users', 'id')->whereNot('role', 'member')],
            'days' => ['array'], 'days.*' => [Rule::in(SchoolClass::DAYS)],
            'starts_at' => ['nullable', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:80'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'credits' => ['nullable', 'numeric', 'min:0', 'max:99'],
            'requires_course_id' => ['nullable', Rule::exists('courses', 'id'), 'different:course_id'],
            'published' => ['boolean'],
            'pass_fail' => ['boolean'],
        ];
    }

    protected function prepared(array $data): array
    {
        return ['teachers' => array_map('intval', $data['teachers'] ?? []), 'days' => $data['days'] ?? []] + $data;
    }

    /** More seats let in those waiting. */
    protected function saveRelations(Model $class, array $data): void
    {
        app(Academy::class)->fill($class->load(['course', 'term']));
    }

    public function destroy(int $id)
    {
        $class = SchoolClass::with('registrations.schoolClass')->findOrFail($id);

        // Nobody is moved in from the line of a class that is going.
        $class->registrations()->where('status', 'waiting')->update(['status' => 'dropped']);
        $class->registrations()->where('status', 'registered')->with('schoolClass')->get()->each(fn (Registration $one) => app(Academy::class)->drop($one));
        $class->delete();
        Notice::success(__('Deleted'));

        return redirect($this->path);
    }

    public function show(Request $request, int $id)
    {
        $class = $this->mine($request, $id);
        $days = DB::table('academy_attendance')->where('class_id', $class->id)->get();
        $date = $this->date($class, (string) $request->query('date'));
        $today = $days->where('date', $date)->pluck('state', 'user_id');
        $places = $class->registrations()->whereIn('status', ['registered', 'waiting'])->with('user')->orderBy('queued_at')->orderBy('id')->get()
            ->sortBy(fn (Registration $one) => [$one->status !== 'registered', mb_strtolower($one->user->name)])->values();

        return Inertia::render('class', [
            'title' => $class->name(),
            'id' => $class->id,
            'about' => array_values(array_filter([$class->term->name, $class->when(), $class->teacherNames()])),
            'seats' => ['taken' => $places->where('status', 'registered')->count(), 'of' => $class->seats],
            'manage' => Gate::allows('learning'),
            'grades' => Gate::allows('mark'),
            'writes' => $request->user()->writes($class->course_id) ? $class->course_id : null,
            'date' => $date,
            'from' => $class->term->starts_on->toDateString(), 'to' => $class->term->ends_on->toDateString(),
            'held' => $days->pluck('date')->unique()->sortDesc()->values(),
            'students' => $places->map(function (Registration $one) use ($days, $today) {
                $mine = $days->where('user_id', $one->user_id);

                return [
                    'place' => $one->id, 'user' => $one->user_id, 'name' => $one->user->name, 'email' => $one->user->email,
                    'waiting' => $one->status === 'waiting', 'state' => $today[$one->user_id] ?? null,
                    'came' => $mine->whereIn('state', ['present', 'late'])->count(), 'missed' => $mine->where('state', 'absent')->count(),
                ];
            }),
        ]);
    }

    public function add(Request $request, int $id, Academy $academy)
    {
        $class = SchoolClass::with(['course', 'term'])->findOrFail($id);
        $email = mb_strtolower(trim($request->validate(['email' => ['required', 'email']])['email']));
        $user = User::whereRaw('lower(email) = ?', [$email])->first()
            ?? throw ValidationException::withMessages(['email' => __('There is no account with that email.')]);
        $place = $academy->register($class, $user, byStaff: true);
        Notice::success($place->status === 'registered' ? __('Registered') : __('The class is full: added to the waiting list'));

        return back();
    }

    public function remove(int $id, int $place, Academy $academy)
    {
        $academy->drop(Registration::where('class_id', $id)->with('schoolClass')->findOrFail($place));
        Notice::success(__('Removed from the class'));

        return back();
    }

    public function attendance(Request $request, int $id)
    {
        $class = $this->mine($request, $id);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$class->term->starts_on->toDateString(), 'before_or_equal:'.$class->term->ends_on->toDateString()],
            'marks' => ['required', 'array'], 'marks.*' => [Rule::in(Academy::STATES)],
        ]);
        $mine = $class->registrations()->where('status', 'registered')->pluck('user_id')->flip();

        foreach ($data['marks'] as $user => $state) {
            if (isset($mine[$user])) {
                DB::table('academy_attendance')->updateOrInsert(['class_id' => $class->id, 'user_id' => $user, 'date' => $data['date']], ['state' => $state]);
            }
        }

        Notice::success(__('Attendance saved'));

        return back();
    }

    private function mine(Request $request, int $id): SchoolClass
    {
        $class = SchoolClass::with(['course', 'term'])->findOrFail($id);
        abort_unless(Gate::allows('learning') || $class->teaches($request->user()), 403);

        return $class;
    }

    /** The day asked for, held inside the term; otherwise today, or the nearest day of the term. */
    private function date(SchoolClass $class, string $asked): string
    {
        $date = preg_match('~^\d{4}-\d{2}-\d{2}$~', $asked) ? $asked : Today::date()->toDateString();

        return min(max($date, $class->term->starts_on->toDateString()), $class->term->ends_on->toDateString());
    }

    protected function about(): ?string
    {
        return __('Classes taught this term: who, when and who is registered.');
    }
}
