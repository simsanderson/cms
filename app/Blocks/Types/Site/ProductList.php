<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;

class ProductList extends SiteBlock
{
    public function key(): string
    {
        return 'product-list';
    }

    public function label(): string
    {
        return __('List of products');
    }

    public function where(): array
    {
        return ['shop'];
    }

    public function data(array $props): array
    {
        return [
            'products' => Context::get('products'), 'categories' => Context::get('categories') ?? [], 'category' => Context::get('category'),
            'total' => Context::get('total') ?? 0, 'search' => (string) Context::get('search'), 'sort' => Context::get('sort') ?? 'new',
            'byCategory' => (bool) Context::get('byCategory'), 'tiles' => Context::get('tiles') ?? [],
        ];
    }
}
