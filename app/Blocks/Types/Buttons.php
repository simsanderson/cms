<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Buttons extends Block
{
    public function key(): string
    {
        return 'buttons';
    }

    public function label(): string
    {
        return __('Buttons');
    }

    public function group(): string
    {
        return __('Basics');
    }

    public function fields(): array
    {
        return [
            $this->items(__('Buttons'), [
                $this->field('label', 'text', __('Text')),
                $this->field('url', 'url', __('Link')),
                $this->choice('look', __('Look'), ['solid' => __('Filled'), 'outline' => __('Outline')]),
            ]),
        ];
    }
}
