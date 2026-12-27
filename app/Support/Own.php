<?php

namespace App\Support;

/** Wording the site wrote itself (a menu link, a question), in the reader's language. */
class Own
{
    public static function t(?string $text): string
    {
        if (blank($text)) {
            return '';
        }

        // A word that happens to name a file of framework messages would give back all of them.
        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }
}
