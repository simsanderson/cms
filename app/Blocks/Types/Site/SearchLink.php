<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class SearchLink extends SiteBlock
{
    public function key(): string
    {
        return 'search-link';
    }

    public function label(): string
    {
        return __('Search link');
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
