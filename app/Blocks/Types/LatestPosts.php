<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Post;
use App\Models\Section;

class LatestPosts extends Block
{
    public function key(): string
    {
        return 'posts';
    }

    public function label(): string
    {
        return __('Latest posts');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->choice('count', __('How many'), ['3' => '3', '6' => '6', '9' => '9']),
            $this->choice('section', __('Section'), ['' => __('Every section')] + Section::orderBy('position')->orderBy('name')->pluck('name', 'slug')->all()),
        ];
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        $posts = Post::for(auth()->user())->with('image')
            ->when(filled($props['section'] ?? ''), fn ($query) => $query->whereHas('section', fn ($query) => $query->where('slug', $props['section'])));

        return ['posts' => $posts->latest('published_at')->latest('id')->limit(min(9, max(1, (int) ($props['count'] ?? 3))))->get()];
    }
}
