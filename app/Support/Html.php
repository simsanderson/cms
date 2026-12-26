<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** What people type into pages is shown with scripts and anything like them taken out. */
class Html
{
    public static function clean(?string $html): string
    {
        static $sanitizer;

        $sanitizer ??= new HtmlSanitizer((new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            ->allowAttribute('class', '*')
            ->allowAttribute('style', '*')
            ->withMaxInputLength(-1));

        return $sanitizer->sanitize($html ?? '');
    }
}
