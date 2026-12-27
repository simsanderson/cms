<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Hero extends Block
{
    public function key(): string
    {
        return 'hero';
    }

    public function label(): string
    {
        return __('Banner');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->field('text', 'textarea', __('Text')),
            $this->field('image', 'image', __('Background picture')),
            $this->field('button', 'text', __('Button text')),
            $this->field('url', 'url', __('Button link')),
        ];
    }
}
