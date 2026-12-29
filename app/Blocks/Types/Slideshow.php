<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Slideshow extends Block
{
    public function key(): string
    {
        return 'slideshow';
    }

    public function label(): string
    {
        return __('Slideshow');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->items(__('Slides'), [
                $this->field('image', 'image', __('Picture')),
                $this->field('alt', 'text', __('Describe the picture')),
                $this->field('url', 'url', __('Link')),
            ]),
        ];
    }
}
