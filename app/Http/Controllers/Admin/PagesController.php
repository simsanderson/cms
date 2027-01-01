<?php

namespace App\Http\Controllers\Admin;

use App\Models\Page;
use Illuminate\Database\Eloquent\Model;

class PagesController extends ContentController
{
    protected string $model = Page::class;

    protected string $path = '/admin/pages';

    protected array $sortable = ['title', 'updated_at'];

    protected string $defaultSort = 'title';

    protected function title(): string
    {
        return __('Pages');
    }

    protected function newLabel(): string
    {
        return __('New page');
    }

    protected function columns(): array
    {
        return ['title' => __('Title'), 'slug' => __('Web address'), 'published' => __('Published'), 'audience' => __('Who can read it'), 'home' => __('Home'), 'updated_at' => __('Changed')];
    }

    protected function cells(Model $page): array
    {
        return [
            'title' => $page->title, 'slug' => '/'.$page->slug, 'published' => $page->publish_at ? __('On :when', ['when' => $page->publish_at->copy()->setTimezone(\App\Support\Today::zone())->translatedFormat('j M Y, H:i')]) : $page->published, 'audience' => $this->who($page),
            'home' => $page->is_home, 'updated_at' => $page->updated_at->diffForHumans(),
        ];
    }

    protected function extraRules(): array
    {
        return ['is_home' => ['boolean'], 'publish_at' => ['sometimes', 'nullable', 'date']];
    }

    protected function about(): ?string
    {
        return __('The fixed pages of your site, such as Home, About and Contact.');
    }
}
