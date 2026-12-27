<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Post;
use App\Support\Audience;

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
        ];
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        // Only what this reader may open.
        $audience = new Audience($user = auth()->user());
        $posts = Post::where('published', true)
            ->when(! $user?->role->editsContent(), fn ($query) => $query->whereIn('audience', array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)))));

        return ['posts' => $posts->latest('published_at')->latest('id')->limit(min(9, max(1, (int) ($props['count'] ?? 3))))->get()];
    }
}
