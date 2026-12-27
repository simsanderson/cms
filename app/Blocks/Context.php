<?php

namespace App\Blocks;

use Closure;

/** What a template's blocks are drawn for: the page, post or list being looked at. */
class Context
{
    private static array $now = [];

    public static function get(string $key): mixed
    {
        return self::$now[$key] ?? null;
    }

    /** Draws with $context in place, then puts back what was there. */
    public static function with(array $context, Closure $draw): mixed
    {
        $before = self::$now;
        self::$now = $context;

        try {
            return $draw();
        } finally {
            self::$now = $before;
        }
    }
}
