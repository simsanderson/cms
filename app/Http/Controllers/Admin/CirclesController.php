<?php

namespace App\Http\Controllers\Admin;

use App\Models\Circle;
use App\Models\ConnectedSite;
use App\Support\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CirclesController extends SimpleController
{
    protected string $model = Circle::class;

    protected string $path = '/admin/circles';

    protected function title(): string
    {
        return __('Circles');
    }

    protected function newLabel(): string
    {
        return __('New circle');
    }

    protected function query(Request $request): Builder
    {
        return Circle::with('sites');
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'sites' => __('Sites')];
    }

    protected function cells(Model $circle): array
    {
        return ['name' => $circle->name, 'sites' => $circle->sites->pluck('name')->all()];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name')),
            Field::make('sites', __('Sites'), 'multiselect', ConnectedSite::orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    protected function values(?Model $circle): array
    {
        return ['name' => $circle?->name ?? '', 'sites' => $circle ? $circle->sites->pluck('id')->map(strval(...))->all() : []];
    }

    protected function rules(?Model $circle): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('circles')->ignore($circle)],
            'sites' => ['array'], 'sites.*' => ['integer', 'exists:connected_sites,id'],
        ];
    }

    protected function saveRelations(Model $circle, array $data): void
    {
        $circle->sites()->sync($data['sites'] ?? []);
    }

    protected function about(): ?string
    {
        return __('Which connected sites share with each other.');
    }
}
