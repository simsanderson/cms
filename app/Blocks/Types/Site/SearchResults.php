<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;

class SearchResults extends SiteBlock
{
    public function key(): string
    {
        return 'search-results';
    }

    public function label(): string
    {
        return __('What the search found');
    }

    public function where(): array
    {
        return ['search'];
    }

    public function data(array $props): array
    {
        return ['words' => (string) Context::get('words'), 'results' => Context::get('results')];
    }
}
