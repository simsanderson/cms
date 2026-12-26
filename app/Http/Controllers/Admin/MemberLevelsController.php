<?php

namespace App\Http\Controllers\Admin;

use App\Models\MemberLevel;
use App\Support\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MemberLevelsController extends SimpleController
{
    protected string $model = MemberLevel::class;

    protected string $path = '/admin/member-levels';

    protected array $sortable = ['name', 'rank'];

    protected string $defaultSort = 'rank';

    protected function title(): string
    {
        return __('Member Levels');
    }

    protected function newLabel(): string
    {
        return __('New member level');
    }

    protected function query(Request $request): Builder
    {
        return MemberLevel::query();
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'rank' => __('Rank')];
    }

    protected function cells(Model $level): array
    {
        return ['name' => $level->name, 'rank' => $level->rank];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name')),
            Field::make('rank', __('Rank'), 'number', help: __('A higher rank can see everything a lower rank can.')),
        ];
    }

    protected function values(?Model $level): array
    {
        return ['name' => $level?->name ?? '', 'rank' => $level?->rank ?? 0];
    }

    protected function rules(?Model $level): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('member_levels')->ignore($level)],
            'rank' => ['required', 'integer', 'min:0'],
        ];
    }
}
