<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Team extends Block
{
    public function key(): string
    {
        return 'team';
    }

    public function label(): string
    {
        return __('Team');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->items(__('People'), [
                $this->field('name', 'text', __('Name')),
                $this->field('role', 'text', __('Role')),
                $this->field('image', 'image', __('Picture')),
                $this->field('text', 'textarea', __('Text')),
            ]),
        ];
    }
}
