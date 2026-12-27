<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Block;
use App\Blocks\Context;

class SearchBox extends Block
{
    public function key(): string
    {
        return 'search-box';
    }

    public function label(): string
    {
        return __('Search box');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function data(array $props): array
    {
        return ['words' => (string) Context::get('words')];
    }
}
