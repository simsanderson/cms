<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Form;

class FormBlock extends Block
{
    public function key(): string
    {
        return 'form';
    }

    public function label(): string
    {
        return __('Form');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [
            $this->field('form', 'form', __('Form')),
        ];
    }

    public function data(array $props): array
    {
        return ['record' => Form::where('slug', (string) ($props['form'] ?? ''))->where('open', true)->first()];
    }
}
