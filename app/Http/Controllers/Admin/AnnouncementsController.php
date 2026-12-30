<?php

namespace App\Http\Controllers\Admin;

use App\Models\Announcement;
use App\Models\MenuItem;
use App\Support\Colors;
use App\Support\Field;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementsController extends SimpleController
{
    protected string $model = Announcement::class;

    protected string $path = '/admin/announcements';

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Announcements');
    }

    protected function newLabel(): string
    {
        return __('New announcement');
    }

    protected function query(Request $request): Builder
    {
        return Announcement::query();
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'place' => __('Shown as'), 'state' => __('Status'), 'from' => __('From'), 'until' => __('Until')];
    }

    protected function cells(Model $one): array
    {
        return [
            'name' => $one->name,
            'place' => $this->places()[$one->place],
            'state' => ['off' => __('Off'), 'scheduled' => __('Scheduled'), 'ended' => __('Ended'), 'showing' => __('Showing now')][$one->state()],
            // Times are shown by the browser in the reader's own time zone.
            'from' => $one->starts_at ? ['date' => $one->starts_at->toIso8601String()] : __('Now'),
            'until' => $one->ends_at ? ['date' => $one->ends_at->toIso8601String()] : __('No end'),
        ];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name'), help: __('Only you see this.')),
            Field::make('message', __('Message'), 'textarea'),
            Field::make('place', __('Shown as'), 'select', $this->places()),
            Field::make('color', __('Colour'), 'select', Colors::names()),
            Field::make('link_url', __('Link address'), help: __('Leave empty for none.')),
            Field::make('link_label', __('Words on the link')),
            Field::make('audience', __('Who sees it'), 'select', ['all' => __('Everyone'), 'members' => __('Only people signed in'), 'visitors' => __('Only visitors not signed in')]),
            Field::make('starts_at', __('Start'), 'datetime', help: __('Leave empty to start now.')),
            Field::make('ends_at', __('End'), 'datetime', help: __('Leave empty for no end.')),
            Field::make('active', __('On'), 'toggle'),
        ];
    }

    protected function values(?Model $one): array
    {
        return [
            'name' => $one?->name ?? '', 'message' => $one?->message ?? '', 'place' => $one?->place ?? 'strip',
            'color' => $one?->color ?? 'amber', 'link_url' => $one?->link_url ?? '', 'link_label' => $one?->link_label ?? '',
            'audience' => $one?->audience ?? 'all', 'starts_at' => $one?->starts_at?->toIso8601String() ?? '',
            'ends_at' => $one?->ends_at?->toIso8601String() ?? '', 'active' => $one?->active ?? true,
        ];
    }

    protected function rules(?Model $one): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:2000'],
            'place' => ['required', Rule::in(array_keys($this->places()))],
            'color' => ['required', Rule::in(array_keys(Colors::ALL))],
            'link_url' => ['nullable', 'string', 'max:500', 'regex:'.MenuItem::ADDRESS],
            'link_label' => ['nullable', 'string', 'max:100'],
            'audience' => ['required', Rule::in(MenuItem::AUDIENCES)],
            'starts_at' => ['nullable', 'date'],
            // Compared by hand: the built-in "after" rule fails outright on some PHP setups.
            'ends_at' => ['nullable', 'date', function (string $attribute, mixed $value, Closure $fail) {
                $start = strtotime((string) request('starts_at'));

                if ($start !== false && strtotime((string) $value) <= $start) {
                    $fail(__('The end must be after the start.'));
                }
            }],
            'active' => ['boolean'],
        ];
    }

    private function places(): array
    {
        return ['strip' => __('Strip above the header'), 'modal' => __('Pop-up')];
    }

    protected function about(): ?string
    {
        return __('Notices shown across the top of the site or in a pop-up.');
    }
}
