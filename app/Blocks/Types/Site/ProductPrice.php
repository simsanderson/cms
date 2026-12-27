<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;

class ProductPrice extends SiteBlock
{
    public function key(): string
    {
        return 'product-price';
    }

    public function label(): string
    {
        return __('Price and choices');
    }

    public function where(): array
    {
        return ['product'];
    }

    public function data(array $props): array
    {
        return ['product' => Context::get('record')];
    }
}
