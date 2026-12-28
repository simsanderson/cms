<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;

class PageImage extends SiteBlock
{
    public function key(): string
    {
        return 'page-image';
    }

    public function label(): string
    {
        return __('Main image');
    }

    public function where(): array
    {
        return ['home', 'page', 'post', 'event', 'sermon', 'writer'];
    }

    public function data(array $props): array
    {
        return ['image' => Context::get('record')?->image];
    }
}
