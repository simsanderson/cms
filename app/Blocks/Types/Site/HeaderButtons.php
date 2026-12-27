<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class HeaderButtons extends SiteBlock
{
    public function key(): string
    {
        return 'header-buttons';
    }

    public function label(): string
    {
        return __('Header buttons');
    }

    public function where(): array
    {
        return ['header'];
    }

    public function bare(array $props): bool
    {
        return true;
    }
}
