<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Times extends Block
{
    public function key(): string
    {
        return 'times';
    }

    public function label(): string
    {
        return __('Times and place');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->items(__('Times'), [
                $this->field('name', 'text', __('What')),
                $this->field('when', 'text', __('When')),
            ]),
            $this->field('address', 'textarea', __('Address')),
            $this->field('map', 'url', __('Link to a map')),
        ];
    }
}
