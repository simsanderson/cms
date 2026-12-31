<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Cards extends Block
{
    public function key(): string
    {
        return 'cards';
    }

    public function label(): string
    {
        return __('Cards');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->choice('look', __('Look'), ['boxes' => __('Boxes'), 'rows' => __('Rows with a mark at the side'), 'numbered' => __('Numbered boxes')]),
            $this->choice('per', __('Cards in a row'), ['auto' => __('As many as fit'), '2' => '2', '3' => '3', '4' => '4']),
            $this->items(__('Cards'), [
                $this->field('mark', 'text', __('Mark (a letter, number or word)')),
                $this->field('title', 'text', __('Title')),
                $this->field('text', 'textarea', __('Text')),
                $this->field('image', 'image', __('Picture')),
                $this->field('button', 'text', __('Button text')),
                $this->field('url', 'url', __('Button link')),
            ]),
        ];
    }
}
