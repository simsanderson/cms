<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;
use App\Support\Cart;

class CartLink extends SiteBlock
{
    public function key(): string
    {
        return 'cart-link';
    }

    public function label(): string
    {
        return __('Cart link');
    }

    public function where(): array
    {
        return ['header', 'footer'];
    }

    public function bare(array $props): bool
    {
        return true;
    }

    public function data(array $props): array
    {
        return ['count' => array_sum(Cart::raw())];
    }
}
