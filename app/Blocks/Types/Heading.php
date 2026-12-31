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
            $this->field('eyebrow', 'text', __('Small line above')),
            $this->field('text', 'text', __('Text (put *stars* around words to pick them out)')),
            $this->field('intro', 'textarea', __('Line underneath')),
            $this->choice('level', __('Size'), ['2' => __('Large'), '3' => __('Small'), '1' => __('Page heading')]),
        ];
    }
}
