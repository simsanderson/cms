<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Text extends Block
{
    public function key(): string
    {
        return 'text';
    }

    public function label(): string
    {
        return __('Text');
    }

    public function group(): string
    {
        return __('Basics');
    }

    public function fields(): array
    {
        return [
            $this->field('html', 'rich', __('Text')),
        ];
    }
}
