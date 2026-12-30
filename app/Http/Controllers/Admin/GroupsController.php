<?php

namespace App\Http\Controllers\Admin;

use App\Models\Group;
use App\Models\MemberLevel;
use App\Models\User;
use App\Support\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class GroupsController extends SimpleController
{
    protected string $model = Group::class;

    protected string $path = '/admin/groups';

    protected function title(): string
    {
        return __('Groups');
    }

    protected function newLabel(): string
    {
        return __('New group');
    }

    protected function query(Request $request): Builder
    {
        return Group::with('memberLevel')->withCount('users');
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'people' => __('People'), 'level' => __('Member level')];
    }

    protected function cells(Model $group): array
    {
        return ['name' => $group->name, 'people' => $group->users_count, 'level' => $group->memberLevel?->name];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name')),
            Field::make('member_level_id', __('Member level'), 'select', ['' => __('None')] + MemberLevel::orderBy('rank')->pluck('name', 'id')->all()),
            ['list' => 'people'] + Field::make('users', __('People'), 'multiselect'),
        ];
    }

    protected function lists(): array
    {
        return ['people' => User::orderBy('name')->toBase()->get(['id', 'name', 'email'])
            ->map(fn (object $user) => ['value' => (string) $user->id, 'label' => "{$user->name} ({$user->email})"])->all()];
    }

    protected function values(?Model $group): array
    {
        return [
            'name' => $group?->name ?? '',
            'member_level_id' => (string) $group?->member_level_id,
            'users' => $group ? $group->users()->pluck('users.id')->map(strval(...))->all() : [],
        ];
    }

    protected function rules(?Model $group): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'member_level_id' => ['nullable', 'exists:member_levels,id'],
            'users' => ['array'], 'users.*' => ['integer', 'exists:users,id'],
        ];
    }

    protected function saveRelations(Model $group, array $data): void
    {
        $group->users()->sync($data['users'] ?? []);
    }

    protected function about(): ?string
    {
        return __('People you handle together.');
    }
}
