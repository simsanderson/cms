<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Questions extends Block
{
    public function key(): string
    {
        return 'questions';
    }

    public function label(): string
    {
        return __('Questions and answers');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->items(__('Questions'), [
                $this->field('question', 'text', __('Question')),
                $this->field('answer', 'textarea', __('Answer')),
            ]),
        ];
    }
}
