<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Form;

/** Set amounts to give, each leading to a payment form with that amount filled in. */
class Give extends Block
{
    public function key(): string
    {
        return 'give';
    }

    public function label(): string
    {
        return __('Donations');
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
            $this->field('form', 'form', __('Payment form')),
            $this->field('amounts', 'text', __('Amounts, with commas between')),
            $this->field('button', 'text', __('Button text for another amount')),
        ];
    }

    public function data(array $props): array
    {
        $form = Form::where('slug', (string) ($props['form'] ?? ''))->where('open', true)->first();
        // Amounts are only asked for where the form lets the giver choose.
        $choose = ($form?->payment['type'] ?? null) === 'choose';

        return [
            'url' => $form ? url('/form/'.$form->slug) : null,
            'amounts' => $choose ? array_slice(array_values(array_filter(array_map('trim', explode(',', (string) ($props['amounts'] ?? ''))), 'is_numeric')), 0, 8) : [],
            'currency' => $form?->payment['currency'] ?? '',
        ];
    }
}
