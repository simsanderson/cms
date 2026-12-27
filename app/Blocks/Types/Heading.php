<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Heading extends Block
{
    public function key(): string
    {
        return 'heading';
    }

    public function label(): string
    {
        return __('Heading');
    }

    public function group(): string
    {
        return __('Basics');
    }

    public function fields(): array
    {
        return [
            $this->field('text', 'text', __('Text')),
            $this->choice('level', __('Size'), ['2' => __('Large'), '3' => __('Small')]),
        ];
    }
}
