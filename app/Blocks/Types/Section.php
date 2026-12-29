<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Section extends Block
{
    public function key(): string
    {
        return 'section';
    }

    public function label(): string
    {
        return __('Section');
    }

    public function group(): string
    {
        return __('Layout');
    }

    public function fields(): array
    {
        return [
            $this->field('image', 'image', __('Background picture')),
        ];
    }

    public function slots(): array
    {
        return ['content'];
    }
}
