<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;

class PostList extends SiteBlock
{
    public function key(): string
    {
        return 'post-list';
    }

    public function label(): string
    {
        return __('List of posts');
    }

    public function where(): array
    {
        return ['blog', 'section', 'byline'];
    }

    public function data(array $props): array
    {
        return ['posts' => Context::get('posts')];
    }
}
