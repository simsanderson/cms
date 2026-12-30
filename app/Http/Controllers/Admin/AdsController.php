<?php

namespace App\Http\Controllers\Admin;

use App\Models\Ad;
use App\Models\Media;
use App\Support\Field;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdsController extends SimpleController
{
    protected string $model = Ad::class;

    protected string $path = '/admin/ads';

    protected array $searchable = ['name', 'advertiser'];

    protected array $sortable = ['name', 'ends_on', 'views', 'clicks'];

    protected function title(): string
    {
        return __('Ads');
    }

    protected function newLabel(): string
    {
        return __('New ad');
    }

    protected function query(Request $request): Builder
    {
        return Ad::query();
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'advertiser' => __('Advertiser'), 'spot' => __('Where it shows'), 'state' => __('Status'), 'ends_on' => __('Ends'), 'views' => __('Views'), 'clicks' => __('Clicks')];
    }

    protected function cells(Model $ad): array
    {
        return [
            'name' => $ad->name, 'advertiser' => $ad->advertiser, 'spot' => Ad::spots()[$ad->spot] ?? $ad->spot, 'state' => $ad->state(),
            'ends_on' => $ad->ends_on?->translatedFormat('j M Y'), 'views' => $ad->views, 'clicks' => $ad->clicks,
        ];
    }

    protected function fields(): array
    {
        return [
            Field::make('name', __('Name'), help: __('Read out to people who cannot see the picture.')),
            Field::make('advertiser', __('Advertiser')),
            Field::make('spot', __('Where it shows'), 'select', Ad::spots()),
            ['list' => 'pictures'] + Field::make('image_id', __('Picture'), 'select', help: __('Upload it under Media first.')),
            Field::make('url', __('Link'), help: __('A full web address.')),
            Field::make('starts_on', __('First day'), 'date', help: __('Leave empty to start now.')),
            Field::make('ends_on', __('Last day'), 'date', help: __('Leave empty to run until you pause it.')),
            Field::make('paused', __('Paused'), 'select', ['0' => __('No'), '1' => __('Yes')]),
        ];
    }

    protected function lists(): array
    {
        return ['pictures' => Media::where('type', 'like', 'image/%')->where('disk', '!=', 'local')->latest('id')->limit(200)->get(['id', 'title'])
            ->map(fn (Media $one) => ['value' => (string) $one->id, 'label' => $one->title])->prepend(['value' => '', 'label' => __('None')])->all()];
    }

    protected function values(?Model $ad): array
    {
        return [
            'name' => $ad?->name ?? '', 'advertiser' => $ad?->advertiser ?? '', 'spot' => $ad?->spot ?? 'top', 'image_id' => (string) $ad?->image_id,
            'url' => $ad?->url ?? '', 'starts_on' => $ad?->starts_on?->toDateString() ?? '', 'ends_on' => $ad?->ends_on?->toDateString() ?? '',
            'paused' => $ad?->paused ? '1' : '0',
        ];
    }

    protected function rules(?Model $ad): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'advertiser' => ['nullable', 'string', 'max:150'],
            'spot' => ['required', Rule::in(array_keys(Ad::spots()))],
            'image_id' => ['required', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', 'image/%')->where('disk', '!=', 'local'))],
            'url' => ['required', 'url:http,https', 'max:500'],
            'starts_on' => ['nullable', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'paused' => ['boolean'],
        ];
    }

    protected function about(): ?string
    {
        return __('Paid or house adverts and where they show.');
    }
}
