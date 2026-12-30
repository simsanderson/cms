<?php

namespace App\Http\Controllers\Admin;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Media;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\User;
use App\Services\Certificates;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Services\PayPal;
use App\Services\Progress;
use App\Support\Act;
use App\Support\Audience;
use App\Support\Money;
use App\Support\Notice;
use App\Services\CourseSharing;
use App\Support\SendsCourses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProgramsController extends ListController
{
    use SendsCourses;

    protected array $searchable = ['title'];

    protected array $sortable = ['id', 'title'];

    protected string $defaultSort = 'title';

    protected function title(): string
    {
        return __('Programs');
    }

    protected function query(Request $request): Builder
    {
        return Program::query()->withCount('courses')->with('requires');
    }

    protected function columns(): array
    {
        return ['title' => __('Title'), 'courses' => __('Courses'), 'requires' => __('Required before this program'), 'audience' => __('Who can take it'), 'published' => __('Published')];
    }

    protected function cells(Model $program): array
    {
        return [
            'title' => $program->title, 'courses' => (string) $program->courses_count, 'requires' => $program->requires?->title,
            'audience' => Audience::options()[$program->audience] ?? __('a level that was removed'),
            'published' => $program->published,
        ];
    }

    protected function headerActions(): array
    {
        return [Act::go(__('New program'), '/admin/programs/create')];
    }

    public function send(Request $request, int $id, CourseSharing $sharing)
    {
        return $this->sendToSites($request, Program::findOrFail($id), $sharing);
    }

    protected function actions(Model $program): array
    {
        return [
            Act::go(__('Edit'), "/admin/programs/{$program->id}/edit"),
            Act::go(__('View'), url("programs/{$program->slug}"), true),
            $this->sendAction($program, '/admin/programs'),
            Act::delete("/admin/programs/{$program->id}", __('Delete :name?', ['name' => $program->title])),
        ];
    }

    public function create()
    {
        return $this->editor(new Program(['audience' => 'members']));
    }

    public function edit(int $id)
    {
        return $this->editor(Program::findOrFail($id));
    }

    public function store(Request $request)
    {
        $program = $this->keep(new Program, $request);

        return redirect("/admin/programs/{$program->id}/edit");
    }

    public function update(Request $request, int $id)
    {
        $this->keep(Program::findOrFail($id), $request);

        return back();
    }

    public function destroy(int $id)
    {
        $program = Program::findOrFail($id);

        // Removing it would quietly open whatever waits on it.
        if ($waiting = Program::where('requires_id', $program->id)->value('title')) {
            Notice::error(__('Not deleted'), __('“:name” has to be finished after this one. Change what it requires first.', ['name' => $waiting]));

            return back();
        }

        $program->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    /** Puts a person on the program's list, by the email of their account. */
    public function addStudent(Request $request, int $id)
    {
        $program = Program::findOrFail($id);
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $user = User::where('email', mb_strtolower(trim($data['email'])))->first();

        if (! $user) {
            throw ValidationException::withMessages(['email' => __('No account has that email address.')]);
        }

        ProgramStudent::firstOrCreate(['program_id' => $program->id, 'user_id' => $user->id]);
        app(Progress::class)->settle($program, $user->id);

        return back();
    }

    public function student(Request $request, int $id)
    {
        $data = $request->validate(['finished' => ['sometimes', 'boolean'], 'skip' => ['sometimes', 'boolean']]);
        $student = ProgramStudent::findOrFail($id);

        if (array_key_exists('finished', $data)) {
            $student->finished_at = $data['finished'] ? ($student->finished_at ?? now()) : null;
        }

        $student->fill(array_intersect_key($data, ['skip' => 1]))->save();

        // The certificate goes with being marked finished, and back if that is undone.
        if (array_key_exists('finished', $data)) {
            $program = Program::findOrFail($student->program_id);

            if ($data['finished'] && $program->certificate) {
                app(Certificates::class)->award($program, $student->user_id)?->update(['withdrawn_at' => null]);
            } elseif (! $data['finished']) {
                Certificate::where('program_id', $program->id)->where('user_id', $student->user_id)->update(['withdrawn_at' => now()]);
            }
        }

        Notice::success(__('Saved'));

        return back();
    }

    public function removeStudent(int $id)
    {
        ProgramStudent::findOrFail($id)->delete();

        return back();
    }

    private function keep(Program $program, Request $request): Program
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('programs')->ignore($program->id)],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:100000'],
            'image_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', 'image/%'))],
            'audience' => ['required', Rule::in(array_keys(Audience::options()))],
            'published' => ['boolean'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000000', 'decimal:0,'.PayPal::decimals(Money::currency())],
            'months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'certificate' => ['boolean'],
            'library' => ['boolean'],
            'library_months' => ['nullable', 'integer', 'min:0', 'max:600'],
            'payments' => ['nullable', 'integer', 'min:2', 'max:60', 'required_with:payment_amount', Rule::when(filled($request->input('payments')) && ! ((float) $request->input('price') > 0), 'prohibited')],
            'payment_amount' => ['nullable', 'numeric', 'gt:0', 'max:1000000000', 'required_with:payments', 'decimal:0,'.PayPal::decimals(Money::currency())],
            'approval' => ['boolean', Rule::when($request->boolean('approval') && ! filled($request->input('price')), 'declined')],
            'requires_id' => ['nullable', 'integer', Rule::exists('programs', 'id')],
            'courses' => ['array', 'max:100'],
            'courses.*' => ['integer', 'distinct', Rule::exists('courses', 'id')],
            'translations' => ['nullable', 'array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string', 'max:100000'],
        ]);

        // Following what each one requires must never come back round to this one.
        $seen = [];

        for ($next = $data['requires_id'] ?? null; $next && ! isset($seen[$next]); $next = Program::whereKey($next)->value('requires_id')) {
            $seen[$next] = true;
        }

        if ($program->exists && isset($seen[$program->id])) {
            throw ValidationException::withMessages(['requires_id' => __('That would go in a circle, so neither could ever be started.')]);
        }

        DB::transaction(function () use ($program, $data) {
            $program->fill(array_diff_key($data, ['translations' => 1, 'courses' => 1]));
            $program->price = filled($data['price'] ?? null) ? Money::keep($data['price']) : null;
            $program->payment_amount = filled($data['payment_amount'] ?? null) ? Money::keep($data['payment_amount']) : null;
            $program->translations = CoursesController::translations($data, Program::TRANSLATED);
            $program->save();
            $program->courses()->sync(collect(array_values($data['courses'] ?? []))->mapWithKeys(fn ($id, int $position) => [(int) $id => ['position' => $position]])->all());
        });
        app(Certificates::class)->catchUp($program);
        Notice::success(__('Saved'));

        return $program;
    }

    private function editor(Program $program)
    {
        $image = $program->image_id ? Media::find($program->image_id) : null;
        $options = fn ($records) => $records->map->only(['id', 'title'])->values();

        return Inertia::render('program', [
            'title' => $program->exists ? $program->title : __('New program'),
            'id' => $program->id,
            'record' => [
                'title' => $program->title ?? '', 'slug' => $program->slug ?? '', 'excerpt' => $program->excerpt ?? '', 'body' => $program->body ?? '',
                'image_id' => $program->image_id, 'audience' => $program->audience, 'published' => (bool) $program->published,
                'price' => Money::typed($program->price), 'months' => $program->months ?? '', 'approval' => (bool) $program->approval,
                'certificate' => (bool) $program->certificate, 'library' => (bool) $program->library, 'library_months' => $program->exists ? $program->library_months ?? '' : 0, 'payments' => $program->payments ?? '', 'payment_amount' => Money::typed($program->payment_amount),
                'requires_id' => $program->requires_id, 'courses' => $program->exists ? $program->courses()->pluck('courses.id') : [],
                'translations' => CoursesController::words($program->translations),
            ],
            'image' => $image?->only(['id', 'thumb_url', 'title']),
            'courses' => $options(Course::orderBy('title')->get()),
            'others' => $options(Program::when($program->exists, fn ($query) => $query->whereKeyNot($program->id))->orderBy('title')->get()),
            'students' => $program->exists ? $program->students()->with('user')->get()->sortBy('user.name')->values()->map(fn (ProgramStudent $one) => [
                'id' => $one->id, 'name' => $one->user->name, 'email' => $one->user->email,
                'finished' => $one->finished_at !== null, 'skip' => $one->skip,
            ]) : [],
            'audiences' => collect(Audience::options())->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'currency' => Money::currency(),
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready(),
            'view' => $program->exists ? url("programs/{$program->slug}") : null,
        ]);
    }

    protected function about(): ?string
    {
        return __('Courses grouped into a track, such as a certificate.');
    }
}
