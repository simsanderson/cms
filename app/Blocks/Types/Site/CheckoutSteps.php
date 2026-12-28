<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

/** Where a buyer is: cart, details and payment, then done. */
class CheckoutSteps extends SiteBlock
{
    public function key(): string
    {
        return 'checkout-steps';
    }

    public function label(): string
    {
        return __('Check out steps');
    }

    public function where(): array
    {
        return ['cart', 'checkout', 'order'];
    }

    public function data(array $props): array
    {
        return ['step' => match (true) {
            request()->is('cart') => 1,
            request()->is('checkout', 'checkout/*') => 2,
            default => 3,
        }];
    }
}
