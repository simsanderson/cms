<?php

namespace App\Http\Controllers\Admin;

use App\Models\Byline;
use App\Models\Media;
use App\Support\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BylinesController extends SimpleController
{
    protected string $model = Byline::class;

    protected string $path = '/admin/bylines';

    protected function title(): string
    {
        return __('Bylines');
    }

    protected function newLabel(): string
    {
        return __('New byline');
    }

    protected function query(Request $request): Builder
    {
        return Byline::withCount('posts');
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'posts' => __('Posts')];
    }

    protected function cells(Model $byline): array
    {
        return ['name' => $byline->name, 'posts' => $byline->posts_count];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name')),
            Field::make('about', __('About them'), 'textarea'),
            ['list' => 'pictures'] + Field::make('image_id', __('Picture'), 'select', help: __('Upload it under Media first.')),
        ];
    }

    protected function lists(): array
    {
        return ['pictures' => Media::where('type', 'like', 'image/%')->where('disk', '!=', 'local')->latest('id')->limit(200)->get(['id', 'title'])
            ->map(fn (Media $one) => ['value' => (string) $one->id, 'label' => $one->title])->prepend(['value' => '', 'label' => __('None')])->all()];
    }

    protected function values(?Model $byline): array
    {
        return ['name' => $byline?->name ?? '', 'about' => $byline?->about ?? '', 'image_id' => (string) $byline?->image_id];
    }

    protected function rules(?Model $byline): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'about' => ['nullable', 'string', 'max:2000'],
            'image_id' => ['nullable', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', 'image/%')->where('disk', '!=', 'local'))],
        ];
    }

    protected function prepared(array $data): array
    {
        if (! request()->route('id')) {
            $base = $slug = Str::slug($data['name']) ?: 'writer';

            for ($i = 2; Byline::where('slug', $slug)->exists(); $i++) {
                $slug = "$base-$i";
            }

            $data['slug'] = $slug;
        }

        return $data;
    }

    protected function about(): ?string
    {
        return __('The names posts can be signed with.');
    }
}
