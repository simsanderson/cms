<?php

namespace App\Http\Controllers\Admin;

use App\Models\Course;
use App\Models\Media;
use App\Models\User;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Services\PayPal;
use App\Support\Act;
use App\Support\Audience;
use App\Support\Money;
use App\Support\Notice;
use App\Services\Certificates;
use App\Services\CourseSharing;
use App\Support\SendsCourses;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CoursesController extends ListController
{
    use SendsCourses;

    protected array $searchable = ['title'];

    protected array $sortable = ['id', 'title'];

    protected string $defaultSort = 'title';

    protected function title(): string
    {
        return __('Courses');
    }

    protected function query(Request $request): Builder
    {
        return Course::query()->withCount('lessons');
    }

    protected function columns(): array
    {
        return ['title' => __('Title'), 'lessons' => __('Lessons'), 'audience' => __('Who can take it'), 'published' => __('Published')];
    }

    protected function cells(Model $course): array
    {
        return [
            'title' => $course->title, 'lessons' => (string) $course->lessons_count,
            'audience' => Audience::options()[$course->audience] ?? __('a level that was removed'),
            'published' => $course->published,
        ];
    }

    protected function headerActions(): array
    {
        return [Act::go(__('New course'), '/admin/courses/create')];
    }

    public function send(Request $request, int $id, CourseSharing $sharing)
    {
        return $this->sendToSites($request, Course::findOrFail($id), $sharing);
    }

    protected function actions(Model $course): array
    {
        return [
            Act::go(__('Edit'), "/admin/courses/{$course->id}/edit"),
            Act::go(__('View'), url("courses/{$course->slug}"), true),
            $this->sendAction($course, '/admin/courses'),
            Act::delete("/admin/courses/{$course->id}", __('Delete :name?', ['name' => $course->title])),
        ];
    }

    public function create()
    {
        return $this->editor(new Course(['audience' => 'members']));
    }

    public function edit(int $id)
    {
        return $this->editor(Course::findOrFail($id));
    }

    public function store(Request $request)
    {
        $course = $this->keep(new Course, $request);

        // Straight back to it, where lessons are added.
        return redirect("/admin/courses/{$course->id}/edit");
    }

    public function update(Request $request, int $id)
    {
        $this->keep(Course::findOrFail($id), $request);

        return back();
    }

    public function destroy(int $id)
    {
        $course = Course::findOrFail($id);
        $course->works->each->removeFiles();
        $course->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function keep(Course $course, Request $request): Course
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('courses')->ignore($course->id)],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'category' => ['nullable', 'string', 'max:100'],
            'body' => ['nullable', 'string', 'max:100000'],
            'image_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', 'image/%'))],
            'audience' => ['required', Rule::in(array_keys(Audience::options()))],
            'published' => ['boolean'],
            'in_order' => ['boolean'],
            'opens_after_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'certificate' => ['boolean'],
            'library' => ['boolean'],
            'library_months' => ['nullable', 'integer', 'min:0', 'max:600'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000000', 'decimal:0,'.PayPal::decimals(Money::currency())],
            'months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'approval' => ['boolean', Rule::when($request->boolean('approval') && ! filled($request->input('price')), 'declined')],
            'markers' => ['array'],
            'markers.*' => ['integer'],
            'translations' => ['nullable', 'array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string', 'max:100000'],
        ]);

        $course->fill(array_diff_key($data, ['translations' => 1]));
        $course->price = filled($data['price'] ?? null) ? Money::keep($data['price']) : null;
        $course->translations = self::translations($data, Course::TRANSLATED);
        $course->save();
        app(Certificates::class)->catchUp($course);
        Notice::success(__('Saved'));

        return $course;
    }

    /** The languages something was written in, or null. */
    public static function translations(array $data, array $parts): ?array
    {
        $kept = [];

        foreach (array_keys(Languages::others()) as $code) {
            $words = array_filter(array_intersect_key($data['translations'][$code] ?? [], array_flip($parts)), 'filled');

            if ($words) {
                $kept[$code] = $words;
            }
        }

        return $kept ?: null;
    }

    /** What the screen needs to write in other languages. */
    public static function words(?array $translations): object
    {
        return (object) collect(Languages::others())->map(fn ($name, $code) => [
            'title' => $translations[$code]['title'] ?? '', 'excerpt' => $translations[$code]['excerpt'] ?? '', 'body' => $translations[$code]['body'] ?? '',
        ])->all();
    }

    private function editor(Course $course)
    {
        $image = $course->image_id ? Media::find($course->image_id) : null;

        return Inertia::render('course', [
            'title' => $course->exists ? $course->title : __('New course'),
            'id' => $course->id,
            // A teacher writes what is taught; the price and who sees it are for those who run courses.
            'teaching' => ! Gate::allows('courses'),
            'record' => [
                'title' => $course->title ?? '', 'slug' => $course->slug ?? '', 'excerpt' => $course->excerpt ?? '', 'category' => $course->category ?? '', 'body' => $course->body ?? '',
                'image_id' => $course->image_id, 'audience' => $course->audience, 'published' => (bool) $course->published, 'in_order' => (bool) $course->in_order, 'opens_after_days' => $course->opens_after_days ?: '', 'certificate' => (bool) $course->certificate, 'library' => (bool) $course->library, 'library_months' => $course->exists ? $course->library_months ?? '' : 0,
                'price' => Money::typed($course->price), 'months' => $course->months ?? '', 'approval' => (bool) $course->approval,
                'translations' => self::words($course->translations),
                'markers' => $course->markers ?? [],
            ],
            'image' => $image?->only(['id', 'thumb_url', 'title']),
            'lessons' => $course->exists ? $course->lessons->map->only(['id', 'title', 'published'])->values() : [],
            'works' => $course->exists ? $course->works->map->only(['id', 'title', 'kind', 'published'])->values() : [],
            'staff' => User::where('role', '!=', 'member')->orderBy('name')->get()->filter(fn (User $user) => Gate::forUser($user)->allows('mark'))->map->only(['id', 'name'])->values(),
            'audiences' => collect(Audience::options())->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'currency' => Money::currency(),
            'categories' => Course::whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready(),
            'view' => $course->exists ? url("courses/{$course->slug}") : null,
        ]);
    }

    protected function filters(): array
    {
        $categories = Course::whereNotNull('category')->distinct()->orderBy('category')->pluck('category');

        return [
            'category' => ['label' => __('Category'), 'options' => $categories->mapWithKeys(fn (string $one) => [$one => $one])->all(),
                'apply' => fn ($query, string $value) => $query->where('category', $value)],
            'published' => $this->publishedFilter(),
        ];
    }

    protected function about(): ?string
    {
        return __('Courses and their lessons.');
    }
}
