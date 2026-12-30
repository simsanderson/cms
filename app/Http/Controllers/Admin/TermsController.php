<?php

namespace App\Http\Controllers\Admin;

use App\Models\Term;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class TermsController extends SimpleController
{
    protected string $model = Term::class;

    protected string $path = '/admin/academy/terms';

    protected array $sortable = ['name', 'starts_on'];

    protected string $defaultSort = 'starts_on';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Terms');
    }

    protected function newLabel(): string
    {
        return __('New term');
    }

    protected function query(Request $request): Builder
    {
        return Term::query()->withCount('classes');
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'starts_on' => __('Runs'), 'registration' => __('Registration'), 'classes' => __('Classes')];
    }

    protected function cells(Model $term): array
    {
        $day = fn ($date) => $date?->translatedFormat('j M Y');

        return [
            'name' => $term->name, 'starts_on' => $day($term->starts_on).' – '.$day($term->ends_on),
            'registration' => $term->registering() ? __('Open') : __('Closed'), 'classes' => $term->classes_count,
        ];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name'), help: __('Such as Fall 2027.')),
            Field::make('starts_on', __('First day'), 'date'),
            Field::make('ends_on', __('Last day'), 'date'),
            Field::make('registration_opens', __('Registration opens'), 'date', help: __('Leave empty to open at once.')),
            Field::make('registration_closes', __('Registration closes'), 'date', help: __('Leave empty to stay open until the term ends.')),
        ];
    }

    protected function values(?Model $term): array
    {
        return collect(['name' => $term?->name ?? ''])->merge(collect(['starts_on', 'ends_on', 'registration_opens', 'registration_closes'])
            ->mapWithKeys(fn (string $key) => [$key => $term?->{$key}?->toDateString() ?? '']))->all();
    }

    protected function rules(?Model $term): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'registration_opens' => ['nullable', 'date_format:Y-m-d'],
            'registration_closes' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:registration_opens'],
        ];
    }

    public function destroy(int $id)
    {
        $term = Term::withCount('classes')->findOrFail($id);

        if ($term->classes_count) {
            Notice::error(__('Not deleted'), __('Delete its classes first.'));

            return back();
        }

        return parent::destroy($id);
    }

    protected function about(): ?string
    {
        return __('The stretches of the school year, and when registration is open.');
    }
}
