<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Stories extends Block
{
    public function key(): string
    {
        return 'stories';
    }

    public function label(): string
    {
        return __('Stories');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->items(__('Stories'), [
                $this->field('quote', 'textarea', __('What they said')),
                $this->field('name', 'text', __('Name')),
            ]),
        ];
    }
}
