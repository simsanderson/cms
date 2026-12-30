<?php

namespace App\Http\Controllers\Admin;

use App\Models\Section;
use App\Support\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SectionsController extends SimpleController
{
    protected string $model = Section::class;

    protected string $path = '/admin/sections';

    protected array $sortable = ['position', 'name'];

    protected string $defaultSort = 'position';

    protected function title(): string
    {
        return __('Sections');
    }

    protected function newLabel(): string
    {
        return __('New section');
    }

    protected function query(Request $request): Builder
    {
        return Section::withCount('posts');
    }

    protected function columns(): array
    {
        return ['position' => __('Order'), 'name' => __('Name'), 'posts' => __('Posts')];
    }

    protected function cells(Model $section): array
    {
        return ['position' => $section->position, 'name' => $section->name, 'posts' => $section->posts_count];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name')),
            Field::make('position', __('Order'), help: __('Lower numbers come first.')),
        ];
    }

    protected function values(?Model $section): array
    {
        return ['name' => $section?->name ?? '', 'position' => (string) ($section?->position ?? 0)];
    }

    protected function rules(?Model $section): array
    {
        return ['name' => ['required', 'string', 'max:100', Rule::unique('sections')->ignore($section)], 'position' => ['nullable', 'integer', 'min:0', 'max:10000']];
    }

    protected function prepared(array $data): array
    {
        $data['position'] = (int) ($data['position'] ?? 0);

        // Its address is made once, so that links to it keep working when it is renamed.
        if (! request()->route('id')) {
            $base = $slug = Str::slug($data['name']) ?: 'section';

            for ($i = 2; Section::where('slug', $slug)->exists(); $i++) {
                $slug = "$base-$i";
            }

            $data['slug'] = $slug;
        }

        return $data;
    }

    protected function about(): ?string
    {
        return __('The groups your posts are filed in.');
    }
}
