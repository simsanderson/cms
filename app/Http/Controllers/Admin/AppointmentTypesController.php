<?php

namespace App\Http\Controllers\Admin;

use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\User;
use App\Services\Appointments;
use App\Support\Act;
use App\Support\Field;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What can be booked and when it is open. */
class AppointmentTypesController extends SimpleController
{
    protected string $model = AppointmentType::class;

    protected string $path = '/admin/appointment-types';

    protected function title(): string
    {
        return __('What can be booked');
    }

    protected function about(): ?string
    {
        return __('Each kind of appointment, with the days and hours it is open. Visitors book at the address /book.');
    }

    protected function newLabel(): string
    {
        return __('New kind of appointment');
    }

    protected function query(Request $request): Builder
    {
        return AppointmentType::query()->withCount(['appointments as coming' => fn ($query) => $query->where('starts_at', '>', now()->utc())]);
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'minutes' => __('Minutes'), 'coming' => __('Booked ahead'), 'published' => __('On')];
    }

    protected function cells(Model $type): array
    {
        return ['name' => $type->name, 'minutes' => (string) $type->minutes, 'coming' => (string) $type->coming, 'published' => $type->published];
    }

    /** @return array<int, string> Monday first */
    private function days(): array
    {
        return [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 0 => __('Sunday')];
    }

    private function staff(): \Illuminate\Support\Collection
    {
        return User::where('role', '!=', 'member')->orderBy('name')->get()->filter(fn (User $user) => Gate::forUser($user)->allows('forms'));
    }

    protected function fields(): array
    {
        $fields = [
            Field::make('name', __('Name')),
            Field::make('description', __('What it is'), 'textarea'),
            Field::make('place', __('Where'), help: __('A room, an address, or how you will call.')),
            Field::make('minutes', __('How long, in minutes'), 'number'),
            Field::make('gap', __('Minutes to leave between'), 'number'),
        ];

        foreach ($this->days() as $day => $name) {
            $fields[] = Field::make("hours_$day", $name, help: $day === 1 ? __('Such as 9:00-12:00, 13:00-17:00. Leave a day empty when closed.') : null);
        }

        return [...$fields,
            Field::make('timezone', __('Time zone'), 'select', array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers())),
            Field::make('days_ahead', __('How many days ahead can be booked'), 'number'),
            Field::make('notice_hours', __('Hours of notice needed'), 'number'),
            Field::make('days_off', __('Days closed'), 'textarea', help: __('Dates as 2027-12-25, one after another.')),
            Field::make('notify', __('Who is told'), 'multiselect', $this->staff()->pluck('name', 'id')->all()),
            Field::make('members', __('Only people who are signed in'), 'toggle'),
            Field::make('shared', __('Shares one calendar'), 'toggle', help: __('A time booked in any kind that shares it is closed to the others.')),
            Field::make('published', __('On'), 'toggle'),
        ];
    }

    protected function values(?Model $type): array
    {
        $values = [
            'name' => $type?->name ?? '', 'description' => $type?->description ?? '', 'place' => $type?->place ?? '',
            'minutes' => (string) ($type?->minutes ?? 60), 'gap' => (string) ($type?->gap ?? 0), 'timezone' => $type?->timezone ?? (string) config('app.timezone'),
            'days_ahead' => (string) ($type?->days_ahead ?? 30), 'notice_hours' => (string) ($type?->notice_hours ?? 24), 'days_off' => $type?->days_off ?? '',
            'notify' => array_map(strval(...), $type?->notify ?? [(string) auth()->id()]), 'members' => $type?->members ?? false,
            'shared' => $type?->shared ?? true, 'published' => $type?->published ?? true,
        ];

        foreach (array_keys($this->days()) as $day) {
            $values["hours_$day"] = $type ? (string) ($type->hours[$day] ?? '') : (in_array($day, [1, 2, 3, 4, 5], true) ? '9:00-17:00' : '');
        }

        return $values;
    }

    protected function rules(?Model $type): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:2000'], 'place' => ['nullable', 'string', 'max:200'],
            'minutes' => ['required', 'integer', 'min:5', 'max:1440'], 'gap' => ['nullable', 'integer', 'min:0', 'max:480'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'days_ahead' => ['required', 'integer', 'min:1', 'max:365'], 'notice_hours' => ['nullable', 'integer', 'min:0', 'max:720'],
            'days_off' => ['nullable', 'string', 'max:2000'], 'notify' => ['array'], 'notify.*' => [Rule::in($this->staff()->pluck('id')->all())],
            'members' => ['boolean'], 'shared' => ['boolean'], 'published' => ['boolean'],
        ];

        foreach (array_keys($this->days()) as $day) {
            $rules["hours_$day"] = ['nullable', 'string', 'max:200', function (string $name, mixed $value, \Closure $fail) {
                if (AppointmentType::ranges($value) === null) {
                    $fail(__('Write the hours as 9:00-12:00, 13:00-17:00.'));
                }
            }];
        }

        return $rules;
    }

    protected function prepared(array $data): array
    {
        $hours = [];

        foreach (array_keys($this->days()) as $day) {
            $hours[$day] = (string) ($data["hours_$day"] ?? '');
        }

        return [
            'hours' => $hours, 'gap' => (int) ($data['gap'] ?? 0), 'notice_hours' => (int) ($data['notice_hours'] ?? 0),
            'notify' => array_map(intval(...), $data['notify'] ?? []),
        ] + array_intersect_key($data, array_flip(['name', 'description', 'place', 'minutes', 'timezone', 'days_ahead', 'days_off', 'members', 'shared', 'published']));
    }

    protected function headerActions(): array
    {
        return [...parent::headerActions(), Act::go(__('Back'), '/admin/appointments')];
    }

    protected function actions(Model $type): array
    {
        return [...parent::actions($type), Act::go(__('View'), url('/book/'.$type->slug), true)];
    }

    public function destroy(int $id)
    {
        $type = AppointmentType::findOrFail($id);
        // Those booked ahead are told before it goes.
        $type->appointments()->with('user')->where('starts_at', '>', now()->utc())->get()
            ->each(fn (Appointment $one) => app(Appointments::class)->cancelled($one->setRelation('type', $type), true));

        return parent::destroy($id);
    }
}
