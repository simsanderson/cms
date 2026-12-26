<?php

namespace App\Support;

/** One input on a form drawn by the list screen. */
class Field
{
    /**
     * @param  array<int|string, string>  $options  value => label, for choices
     * @return array<string, mixed>
     */
    public static function make(string $name, string $label, string $type = 'text', array $options = [], ?string $help = null, ?string $hideWhen = null): array
    {
        $options = array_map(fn ($value) => ['value' => (string) $value, 'label' => $options[$value]], array_keys($options));

        return compact('name', 'label', 'type', 'options', 'help', 'hideWhen');
    }
}
