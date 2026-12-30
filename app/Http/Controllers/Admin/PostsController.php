<?php

namespace App\Http\Controllers\Admin;

use App\Models\Post;
use Illuminate\Database\Eloquent\Model;

class PostsController extends ContentController
{
    protected string $model = Post::class;

    protected string $path = '/admin/posts';

    protected string $prefix = '/blog/';

    protected array $sortable = ['id', 'title', 'published_at'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Posts');
    }

    protected function newLabel(): string
    {
        return __('New post');
    }

    protected function columns(): array
    {
        return ['title' => __('Title'), 'section' => __('Section'), 'published' => __('Published'), 'audience' => __('Who can read it'), 'published_at' => __('Date')];
    }

    protected function cells(Model $post): array
    {
        return ['title' => $post->title, 'published' => $post->published, 'audience' => $this->who($post), 'section' => $post->section?->name,
            'published_at' => $post->published && $post->published_at?->isFuture() ? __('Set for :date', ['date' => $post->published_at->translatedFormat('j M Y')]) : $post->published_at?->translatedFormat('j M Y')];
    }

    protected function extraRules(): array
    {
        return [
            'excerpt' => ['nullable', 'string', 'max:500'],
            'section_id' => ['nullable', 'exists:sections,id'],
            'byline_id' => ['nullable', 'exists:bylines,id'],
            'published_at' => ['nullable', 'date'],
        ];
    }

    protected function about(): ?string
    {
        return __('News and articles, newest first.');
    }
}
