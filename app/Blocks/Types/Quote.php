<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Quote extends Block
{
    public function key(): string
    {
        return 'quote';
    }

    public function label(): string
    {
        return __('Quote');
    }

    public function group(): string
    {
        return __('Basics');
    }

    public function fields(): array
    {
        return [
            $this->field('text', 'textarea', __('Quote')),
            $this->field('name', 'text', __('Who said it')),
            $this->field('detail', 'text', __('Where from')),
        ];
    }
}
