<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Numbers extends Block
{
    public function key(): string
    {
        return 'numbers';
    }

    public function label(): string
    {
        return __('Numbers');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->items(__('Numbers'), [
                $this->field('number', 'text', __('Number')),
                $this->field('label', 'text', __('What it counts')),
            ]),
        ];
    }
}
