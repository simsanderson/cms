<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class FooterMenu extends SiteBlock
{
    public function key(): string
    {
        return 'footer-menu';
    }

    public function label(): string
    {
        return __('Footer menu');
    }

    public function where(): array
    {
        return ['footer'];
    }

    public function bare(array $props): bool
    {
        return true;
    }
}
