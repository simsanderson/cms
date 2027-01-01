<?php

namespace App\Http\Controllers\Admin;

use App\Support\Field;
use App\Models\Setting;
use App\Models\Event;
use App\Models\EventSignup;
use App\Models\Form;
use App\Models\User;
use App\Services\Events;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Support\Act;
use App\Support\Audience;
use App\Support\Notice;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeZone;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Events and who has signed up for them. */
class EventsController extends ListController
{
    protected array $searchable = ['title', 'place'];

    protected array $sortable = ['starts_at', 'title'];

    protected string $defaultSort = 'starts_at';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Events');
    }

    protected function query(Request $request): Builder
    {
        return Event::query()->withSum(['signups as coming' => fn ($query) => $query->where('starts_at', '>', now()->utc())->where('waiting', false)], 'people');
    }

    protected function columns(): array
    {
        return ['title' => __('Title'), 'starts_at' => __('Next'), 'place' => __('Place'), 'coming' => __('Signed up'), 'published' => __('Published')];
    }

    protected function cells(Model $event): array
    {
        $next = $event->occurrences(now(), 1)[0] ?? null;

        return [
            'title' => $event->title, 'starts_at' => $next ? $event->when($next) : __('Over'), 'place' => $event->place,
            'coming' => $event->signup ? (string) (int) $event->coming : '', 'published' => $event->published,
        ];
    }

    protected function headerActions(): array
    {
        $heading = Setting::group('events')['title'] ?? '';

        return [
            Act::form(__('Page heading'), '/admin/events/heading', [
                Field::make('title', __('Heading on the events page'), help: __('Left empty, the page is headed Events.')),
            ], ['title' => $heading], submit: __('Save')),
            Act::go(__('New event'), '/admin/events/create'),
        ];
    }

    public function heading(Request $request)
    {
        Setting::saveGroup('events', ['title' => trim((string) $request->validate(['title' => ['nullable', 'string', 'max:100']])['title'])]);
        Notice::success(__('Saved'));

        return back();
    }

    protected function actions(Model $event): array
    {
        return [
            Act::go(__('Edit'), "/admin/events/{$event->id}/edit"),
            $event->signup ? Act::go(__('Sign-ups'), "/admin/events/{$event->id}/signups") : null,
            Act::go(__('View'), url("events/{$event->slug}"), true),
            Act::send(__('Copy'), "/admin/events/{$event->id}/copy"),
            Act::delete("/admin/events/{$event->id}", $event->coming
                ? __('Delete :name? Those signed up are told it is off.', ['name' => $event->title])
                : __('Delete :name?', ['name' => $event->title])),
        ];
    }

    public function signups(Request $request, int $id)
    {
        $event = Event::findOrFail($id);
        $search = trim((string) $request->query('search'));
        $found = $event->signups()->when($search !== '', function ($query) use ($search) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('email', 'like', $like));
        })->orderByDesc('starts_at')->orderBy('name')->paginate(50);

        return Inertia::render('list', [
            'title' => __('Signed up: :name', ['name' => $event->title]),
            'columns' => collect(['date' => __('Date'), 'name' => __('Name'), 'email' => __('Email'), 'people' => __('People'), 'place' => __('Place'), 'note' => __('Note')])
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'sortable' => false])->values(),
            'rows' => collect($found->items())->map(fn (EventSignup $one) => [
                'id' => $one->id,
                'cells' => [
                    'date' => $one->starts_at->copy()->setTimezone($event->timezone)->translatedFormat('j M Y'), 'name' => $one->name,
                    'email' => $one->email, 'people' => (string) $one->people, 'note' => $one->note,
                    'place' => $one->checked_in_at ? __('Here') : ($one->waiting ? __('Waiting list') : __('Signed up')),
                ],
                'actions' => [
                    Act::send($one->checked_in_at ? __('Not here') : __('Check in'), "/admin/events/{$event->id}/signups/{$one->id}/check-in"),
                    Act::send(__('Remove'), "/admin/events/{$event->id}/signups/{$one->id}", 'delete', __('Remove :name? They are not told.', ['name' => $one->name]), true),
                ],
            ]),
            'headerActions' => [Act::go(__('Download (spreadsheet)'), "/admin/events/{$event->id}/signups/download", true), Act::go(__('Back'), '/admin/events')],
            'searchable' => true, 'search' => $search, 'sort' => '', 'direction' => 'desc', 'page' => $found->currentPage(), 'lastPage' => $found->lastPage(),
        ]);
    }

    /** Ticks someone off at the door, or takes the tick away. */
    public function checkIn(int $id, int $signup)
    {
        $one = Event::findOrFail($id)->signups()->findOrFail($signup);
        $one->update(['checked_in_at' => $one->checked_in_at ? null : now()]);
        Notice::success($one->checked_in_at ? __(':name is checked in', ['name' => $one->name]) : __('Saved'));

        return back();
    }

    public function download(int $id)
    {
        $event = Event::findOrFail($id);
        $rows = $event->signups()->orderByDesc('starts_at')->orderBy('name')->get()->map(fn (EventSignup $one) => [
            $one->starts_at->copy()->setTimezone($event->timezone)->format('Y-m-d'), $one->name, $one->email, $one->people, $one->note, $one->waiting ? __('Waiting list') : __('Signed up'),
        ]);

        return Csv::download("{$event->slug}-signups.csv", [__('Date'), __('Name'), __('Email'), __('People'), __('Note'), __('Place')], $rows);
    }

    public function copy(int $id)
    {
        $event = Event::findOrFail($id);
        $copy = $event->replicate();
        $copy->title = mb_substr(__(':name (copy)', ['name' => $event->title]), 0, 200);
        $copy->published = false;
        $base = mb_substr($event->slug, 0, 180).'-copy';

        for ($copy->slug = $base, $n = 2; Event::where('slug', $copy->slug)->exists(); $n++) {
            $copy->slug = "$base-$n";
        }

        $copy->save();
        Notice::success(__('Copied. The copy is a draft.'));

        return redirect("/admin/events/{$copy->id}/edit");
    }

    public function remove(int $id, int $signup, Events $events)
    {
        EventSignup::where('event_id', $id)->findOrFail($signup)->delete();
        $events->moveUp(Event::findOrFail($id));
        Notice::success(__('Removed'));

        return back();
    }

    public function create()
    {
        return $this->editor(new Event(['audience' => 'all', 'party' => 10, 'notify' => [auth()->id()]]));
    }

    public function edit(int $id)
    {
        return $this->editor(Event::findOrFail($id));
    }

    public function store(Request $request, Events $events)
    {
        $event = $this->keep(new Event, $request, $events);

        return redirect("/admin/events/{$event->id}/edit");
    }

    public function update(Request $request, int $id, Events $events)
    {
        $this->keep(Event::findOrFail($id), $request, $events);

        return back();
    }

    public function destroy(int $id, Events $events)
    {
        $event = Event::findOrFail($id);

        if ($event->published) {
            $event->signups()->where('starts_at', '>', now()->utc())->get()->each(fn (EventSignup $one) => $events->cancelled($event, $one));
        }

        $event->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function staff(): \Illuminate\Support\Collection
    {
        return User::where('role', '!=', 'member')->orderBy('name')->get()->filter(fn (User $user) => Gate::forUser($user)->allows('content'));
    }

    private function keep(Event $event, Request $request, Events $events): Event
    {
        if (! $request->filled('slug')) {
            $base = $slug = Str::slug(Str::limit((string) $request->input('title'), 80, '')) ?: 'event';

            for ($i = 2; Event::where('slug', $slug)->whereKeyNot($event->id)->exists(); $i++) {
                $slug = "$base-$i";
            }

            $request->merge(['slug' => $slug]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            // That word is where cancelling lives.
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'not_in:signup', Rule::unique('events')->ignore($event->id)],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:100000'],
            'image_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', 'image/%'))],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'all_day' => ['boolean'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['exclude_if:all_day,true', 'required', 'date_format:H:i'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'end_time' => ['exclude_if:all_day,true', 'nullable', 'date_format:H:i'],
            'repeats' => ['nullable', Rule::in(Event::REPEATS)],
            'repeat_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'skipped' => ['nullable', 'string', 'max:5000', function (string $name, mixed $value, Closure $fail) {
                foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $date) {
                    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                        $fail(__('Write each date as year-month-day, such as 2027-03-09.'));
                    }
                }
            }],
            'place' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:300'],
            'online_url' => ['nullable', 'url:http,https', 'max:500'],
            'audience' => ['required', Rule::in(array_keys(Audience::options()))],
            'published' => ['boolean'],
            'signup' => ['boolean'],
            'form_id' => ['nullable', 'integer', 'exists:forms,id'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'party' => ['required', 'integer', 'min:1', 'max:100'],
            'notify' => ['array'],
            'notify.*' => ['integer'],
            'notify_emails' => ['nullable', 'string', 'max:2000', function (string $name, mixed $value, Closure $fail) {
                foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) as $email) {
                    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $fail(__('“:email” is not an email address.', ['email' => $email]));
                    }
                }
            }],
            'translations' => ['nullable', 'array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string', 'max:100000'],
        ]);

        $allDay = (bool) ($data['all_day'] ?? false);
        $at = fn (string $date, string $time) => CarbonImmutable::createFromFormat('Y-m-d H:i', "$date $time", $data['timezone'])->utc();
        $start = $at($data['start_date'], $allDay ? '00:00' : $data['start_time']);
        $endDate = $data['end_date'] ?? $data['start_date'];
        $end = match (true) {
            $allDay => $at($endDate, '23:59'),
            filled($data['end_time'] ?? null) => $at($endDate, $data['end_time']),
            default => null,
        };

        if (! $end && $endDate !== $data['start_date']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['end_time' => __('Say what time it ends on that day.')]);
        }

        if ($end && $end->lessThanOrEqualTo($start)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['end_time' => __('It has to end after it starts.')]);
        }

        [$zone, $repeated, $was] = [$event->timezone ?? $data['timezone'], (bool) $event->repeats, $event->exists];
        $event->fill(array_diff_key($data, array_flip(['translations', 'start_date', 'start_time', 'end_date', 'end_time', 'skipped', 'notify'])));
        $event->forceFill([
            'starts_at' => $start, 'ends_at' => $end, 'all_day' => $allDay, 'repeats' => $data['repeats'] ?? null,
            'repeat_until' => ($data['repeats'] ?? null) ? $data['repeat_until'] ?? null : null,
            'skipped' => array_values(array_unique(preg_split('/[\s,;]+/', (string) ($data['skipped'] ?? ''), -1, PREG_SPLIT_NO_EMPTY))) ?: null,
            'notify' => $this->staff()->whereIn('id', $data['notify'] ?? [])->pluck('id')->values()->all(),
        ]);
        $event->translations = CoursesController::translations($data, Event::TRANSLATED);
        $event->save();

        // Drafts have nobody to tell; one put back on show still has those who signed up before.
        if ($was && $event->published) {
            $events->follow($event, $zone, $repeated);
        }

        Notice::success(__('Saved'));

        // More places may open some to those waiting.
        $events->moveUp($event);

        return $event;
    }

    private function editor(Event $event)
    {
        $local = fn ($at) => $at && $event->timezone ? $at->copy()->setTimezone($event->timezone) : null;
        $start = $local($event->starts_at);
        $end = $local($event->ends_at);

        return Inertia::render('event', [
            'title' => $event->exists ? $event->title : __('New event'),
            'id' => $event->id,
            'record' => [
                'title' => $event->title ?? '', 'slug' => $event->slug ?? '', 'excerpt' => $event->excerpt ?? '', 'body' => $event->body ?? '', 'image_id' => $event->image_id,
                // Empty on a new one, for the screen to put in the zone of whoever is writing it.
                'timezone' => $event->timezone ?? '', 'all_day' => (bool) $event->all_day,
                'start_date' => $start?->format('Y-m-d') ?? '', 'start_time' => $start?->format('H:i') ?? '',
                'end_date' => $end && ! $end->isSameDay($start) ? $end->format('Y-m-d') : '', 'end_time' => $end && ! $event->all_day ? $end->format('H:i') : '',
                'repeats' => $event->repeats ?? '', 'repeat_until' => $event->repeat_until?->format('Y-m-d') ?? '', 'skipped' => implode("\n", $event->skipped ?? []),
                'place' => $event->place ?? '', 'address' => $event->address ?? '', 'online_url' => $event->online_url ?? '',
                'audience' => $event->audience, 'published' => (bool) $event->published, 'signup' => (bool) $event->signup, 'form_id' => (string) ($event->form_id ?? ''),
                'capacity' => $event->capacity ?? '', 'party' => $event->party ?? 10, 'notify' => $event->notify ?? [], 'notify_emails' => $event->notify_emails ?? '',
                'translations' => CoursesController::words($event->translations),
            ],
            'image' => $event->image?->only(['id', 'title', 'thumb_url']),
            'zones' => DateTimeZone::listIdentifiers(),
            'forms' => Form::orderBy('name')->get(['id', 'name']),
            'staff' => $this->staff()->map->only(['id', 'name'])->values(),
            'audiences' => collect(Audience::options())->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready(),
            'view' => $event->exists ? url("events/{$event->slug}") : null,
        ]);
    }

    protected function about(): ?string
    {
        return __('What is coming up, and who has signed up.');
    }
}
