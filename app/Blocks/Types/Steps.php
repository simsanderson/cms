<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Steps extends Block
{
    public function key(): string
    {
        return 'steps';
    }

    public function label(): string
    {
        return __('Numbered steps');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->choice('look', __('Look'), ['list' => __('As a list'), 'grid' => __('Side by side in a grid')]),
            $this->items(__('Steps'), [
                $this->field('title', 'text', __('Title')),
                $this->field('text', 'textarea', __('Text')),
            ]),
        ];
    }
}
