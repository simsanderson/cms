<?php

namespace App\Http\Controllers\Admin;

use App\Models\Enrollment;
use App\Models\MemberLevel;
use App\Services\PayPal;
use App\Support\Act;
use App\Support\Money;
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
        return __('Member levels');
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
        return ['name' => __('Name'), 'rank' => __('Rank'), 'price' => __('Price to join')];
    }

    protected function cells(Model $level): array
    {
        return ['name' => $level->name, 'rank' => $level->rank, 'price' => $level->price === null ? __('Given by staff') : $level->terms()];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name')),
            Field::make('rank', __('Rank'), 'number', help: __('A higher number is a higher level.')),
            Field::make('price', __('Price to join (:currency)', ['currency' => Money::currency()]), help: __('Leave empty if only staff give this level. 0 lets anyone signed in join free. People join at /membership.')),
            Field::make('months', __('How many months it lasts'), 'number', help: __('Leave empty for good.')),
            Field::make('about', __('What members get'), 'textarea'),
            Field::make('library', __('Includes the video library'), 'toggle'),
            Field::make('library_months', __('Months the library stays open after the membership ends'), 'number', help: __('Leave empty to keep it open for good.')),
        ];
    }

    protected function values(?Model $level): array
    {
        return [
            'name' => $level?->name ?? '', 'rank' => $level?->rank ?? 0, 'price' => Money::typed($level?->price),
            'months' => $level?->months ?? '', 'about' => $level?->about ?? '',
            'library' => (bool) $level?->library, 'library_months' => $level ? $level->library_months ?? '' : 0,
        ];
    }

    protected function rules(?Model $level): array
    {
        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('member_levels')->ignore($level)],
            'rank' => ['required', 'integer', 'min:0'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:1000000000', 'decimal:0,'.PayPal::decimals(Money::currency())],
            'months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'about' => ['nullable', 'string', 'max:1000'],
            'library' => ['boolean'],
            'library_months' => ['nullable', 'integer', 'min:0', 'max:600'],
        ];
    }

    /** The price is typed as money and kept in its smallest part. */
    protected function prepared(array $data): array
    {
        return ['price' => filled($data['price'] ?? null) ? Money::keep($data['price']) : null] + $data;
    }

    protected function actions(Model $level): array
    {
        $actions = parent::actions($level);

        if (Enrollment::running()->where('member_level_id', $level->id)->exists()) {
            $actions[1] = Act::delete("{$this->path}/{$level->id}", __('Delete :name? People who joined it lose it, and nothing is paid back.', ['name' => $level->name]));
        }

        return $actions;
    }

    protected function about(): ?string
    {
        return __('Kinds of membership and what each may see.');
    }
}
