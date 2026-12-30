<?php

namespace App\Support;

use Illuminate\Support\Str;

/** A message shown on the next screen: a passing toast, or a modal that stays until closed. */
class Notice
{
    public static function success(string $title, ?string $body = null): void
    {
        self::put('success', $title, $body);
    }

    public static function error(string $title, ?string $body = null): void
    {
        self::put('error', $title, $body, true);
    }

    public static function stay(string $title, ?string $body = null): void
    {
        self::put('success', $title, $body, true);
    }

    /** Something to be taken away, such as a link: it stays, with a button that copies it. */
    public static function copy(string $title, string $body, string $text): void
    {
        self::put('success', $title, $body, true, $text);
    }

    private static function put(string $type, string $title, ?string $body, bool $sticky = false, ?string $copy = null): void
    {
        session()->flash('notice', ['id' => (string) Str::uuid(), 'type' => $type, 'title' => $title, 'body' => $body, 'sticky' => $sticky, 'copy' => $copy]);
    }
}
