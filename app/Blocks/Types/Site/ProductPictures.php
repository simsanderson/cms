<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;

class ProductPictures extends SiteBlock
{
    public function key(): string
    {
        return 'product-pictures';
    }

    public function label(): string
    {
        return __('Product pictures');
    }

    public function where(): array
    {
        return ['product'];
    }

    public function data(array $props): array
    {
        $record = Context::get('record');

        return ['image' => $record?->image, 'more' => $record?->gallery() ?? collect()];
    }
}
