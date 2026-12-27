<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Divider extends Block
{
    public function key(): string
    {
        return 'divider';
    }

    public function label(): string
    {
        return __('Dividing line');
    }

    public function group(): string
    {
        return __('Layout');
    }
}
