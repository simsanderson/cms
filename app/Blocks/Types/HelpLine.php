<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Form;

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
            $this->field('form', 'form', __('Call-back form')),
            $this->choice('pin', __('Call button that stays on screen'), ['no' => __('No'), 'yes' => __('Yes')]),
        ];
    }

    public function data(array $props): array
    {
        $form = Form::where('slug', (string) ($props['form'] ?? ''))->where('open', true)->value('slug');

        return ['callback' => $form ? url('/form/'.$form) : null];
    }
}
