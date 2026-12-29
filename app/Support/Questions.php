<?php

namespace App\Support;

use App\Models\Form;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The questions a site writes itself, asked on forms and at sign-up alike. */
class Questions
{
    /** Rules for the list of questions as it is edited. */
    public static function editing(string $name = 'fields'): array
    {
        return [
            "$name.*.key" => ['required', 'string', 'regex:/^[a-z0-9_]{1,40}$/', 'distinct'],
            "$name.*.label" => ['required', 'string', 'max:200'],
            "$name.*.type" => ['required', Rule::in(Form::TYPES)],
            "$name.*.required" => ['boolean'],
            "$name.*.options" => ['nullable', 'array', 'max:300'],
            "$name.*.options.*" => ['nullable', 'string', 'max:200'],
            "$name.*.price" => ['nullable', 'numeric', 'min:0', 'max:100000'],
            "$name.*.width" => ['nullable', Rule::in(['full', 'half', 'third'])],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function clean(array $questions, string $name = 'fields'): array
    {
        return array_map(function (array $field) use ($name) {
            $options = $field['type'] === 'select' ? array_values(array_unique(array_filter(array_map(fn ($option) => trim((string) $option), $field['options'] ?? []), 'strlen'))) : [];

            if ($field['type'] === 'select' && $options === []) {
                throw ValidationException::withMessages([$name => __('A list to choose from needs at least one choice: :name', ['name' => $field['label']])]);
            }

            $price = $field['type'] === 'number' ? round((float) ($field['price'] ?? 0), 2) : 0;

            // A heading asks nothing, so nothing is required of it.
            return ['key' => $field['key'], 'label' => $field['label'], 'type' => $field['type'], 'required' => $field['type'] !== 'heading' && ($field['required'] ?? false), 'options' => $options]
                + ($price > 0 ? ['price' => $price] : [])
                + (in_array($field['width'] ?? '', ['half', 'third'], true) ? ['width' => $field['width']] : []);
        }, array_values($questions));
    }

    /**
     * Rules and names for what a visitor sends, under f[key].
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    public static function answering(array $questions): array
    {
        $rules = $names = [];

        foreach (self::asked($questions) as $field) {
            $key = 'f.'.$field['key'];
            $names[$key] = Own::t($field['label']);
            $rules[$key] = array_merge(
                [$field['required'] ? ($field['type'] === 'checkbox' ? 'accepted' : 'required') : 'nullable'],
                match ($field['type']) {
                    'email' => ['string', 'email', 'max:254'],
                    'tel' => ['string', 'max:40', 'regex:/^[0-9+().\-\s]+$/'],
                    'textarea' => ['string', 'max:5000'],
                    'number' => ['integer', 'min:0', 'max:1000'],
                    'select' => [Rule::in($field['options'])],
                    'checkbox' => [],
                    // Both what it is called and what is in it have to agree.
                    'file' => ['file', 'max:'.Uploads::MAX_KILOBYTES, 'mimes:'.implode(',', Uploads::KINDS), 'extensions:'.implode(',', Uploads::KINDS)],
                    default => ['string', 'max:500'],
                },
            );
        }

        return [$rules, $names];
    }

    /** @return array<int, array{key: string, label: string, value: string}> */
    public static function answers(array $questions, array $sent): array
    {
        return array_map(function (array $field) use ($sent) {
            $given = $sent[$field['key']] ?? null;
            $answer = ['key' => $field['key'], 'label' => $field['label']];

            // Held, not yet put away: Uploads::keep does that once the answers are to be kept.
            if ($field['type'] === 'file') {
                return $given instanceof UploadedFile ? $answer + ['value' => Uploads::name($given), 'upload' => $given] : $answer + ['value' => ''];
            }

            return $answer + ['value' => $field['type'] === 'checkbox' ? (empty($given) ? __('No') : __('Yes')) : (string) ($given ?? '')];
        }, self::asked($questions));
    }

    /** @return array<int, array<string, mixed>> those that want an answer */
    public static function asked(array $questions): array
    {
        return array_values(array_filter($questions, fn (array $field) => $field['type'] !== 'heading'));
    }
}
