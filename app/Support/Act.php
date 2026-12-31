<?php

namespace App\Support;

/**
 * A button on a list screen: what it says and what it does. With fields it opens a form in a
 * modal first; with a question it asks in a modal first; with a link it only goes somewhere.
 */
class Act
{
    /** @return array<string, mixed> */
    public static function send(string $label, string $url, string $method = 'post', ?string $confirm = null, bool $danger = false): array
    {
        return compact('label', 'url', 'method', 'confirm', 'danger');
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function form(string $label, string $url, array $fields, array $values = [], string $method = 'post', ?string $submit = null, ?string $heading = null): array
    {
        return compact('label', 'url', 'method', 'fields', 'values', 'submit', 'heading') + ['confirm' => null, 'danger' => false];
    }

    /** @return array<string, mixed> */
    public static function go(string $label, string $href, bool $newTab = false): array
    {
        return compact('label', 'href', 'newTab');
    }

    /** A button that puts text on the clipboard. @return array<string, mixed> */
    public static function copy(string $label, string $text): array
    {
        return ['label' => $label, 'copy' => $text];
    }

    /** @return array<string, mixed> */
    public static function delete(string $url, string $question, ?string $label = null): array
    {
        return self::send($label ?? __('Delete'), $url, 'delete', $question, true);
    }
}
