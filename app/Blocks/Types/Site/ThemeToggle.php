<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class ThemeToggle extends SiteBlock
{
    public function key(): string
    {
        return 'theme-toggle';
    }

    public function label(): string
    {
        return __('Light or dark');
    }

    public function where(): array
    {
        return ['header', 'footer'];
    }

    public function bare(array $props): bool
    {
        return true;
    }
}
