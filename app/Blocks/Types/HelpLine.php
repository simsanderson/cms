<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class HelpLine extends Block
{
    public function key(): string
    {
        return 'help';
    }

    public function label(): string
    {
        return __('Help line');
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
            $this->field('phone', 'text', __('Phone number')),
            $this->field('button', 'text', __('Button text')),
            $this->field('url', 'url', __('Button link')),
        ];
    }
}
