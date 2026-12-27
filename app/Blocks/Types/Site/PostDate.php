<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;

class PostDate extends SiteBlock
{
    public function key(): string
    {
        return 'post-date';
    }

    public function label(): string
    {
        return __('Date');
    }

    public function where(): array
    {
        return ['post'];
    }

    public function data(array $props): array
    {
        return ['date' => Context::get('record')?->published_at];
    }
}
