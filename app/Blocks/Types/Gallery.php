<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Gallery extends Block
{
    public function key(): string
    {
        return 'gallery';
    }

    public function label(): string
    {
        return __('Photo gallery');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->choice('across', __('Pictures across'), ['3' => __('Three'), '2' => __('Two'), '4' => __('Four')]),
            $this->items(__('Pictures'), [
                $this->field('image', 'image', __('Picture')),
                $this->field('alt', 'text', __('Describe the picture')),
                $this->field('caption', 'text', __('Caption')),
            ]),
        ];
    }
}
