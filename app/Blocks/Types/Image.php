<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Image extends Block
{
    public function key(): string
    {
        return 'image';
    }

    public function label(): string
    {
        return __('Picture');
    }

    public function group(): string
    {
        return __('Basics');
    }

    public function fields(): array
    {
        return [
            $this->field('src', 'image', __('Picture')),
            $this->field('alt', 'text', __('Describe the picture')),
            $this->field('caption', 'text', __('Caption')),
            $this->field('url', 'url', __('Link')),
            $this->choice('size', __('Size'), ['full' => __('Large'), 'small' => __('Small')]),
        ];
    }
}
