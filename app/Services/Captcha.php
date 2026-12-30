<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A check that needs no outside service or keys and asks nothing of the visitor: their browser
 * does a short sum before the form is taken. A program filling in forms by the thousand has to
 * do it every time, and each answer is good once.
 */
class Captcha
{
    /** How many leading bits of the answer's fingerprint must be nought. */
    private const BITS = 15;

    private const HOURS = 4;

    public static function challenge(): string
    {
        $ends = now()->addHours(self::HOURS)->timestamp;
        $salt = Str::random(20);

        return $ends.'.'.$salt.'.'.self::sign($ends, $salt);
    }

    public static function solved(string $challenge, string $answer): bool
    {
        $parts = explode('.', $challenge);

        if (count($parts) !== 3 || ! hash_equals(self::sign((int) $parts[0], $parts[1]), $parts[2]) || now()->timestamp > (int) $parts[0]) {
            return false;
        }

        if (! ctype_digit($answer) || ! self::fits($challenge, $answer)) {
            return false;
        }

        // Once only: the same answer sent again is refused.
        return Cache::add('captcha:'.$parts[1], true, now()->addHours(self::HOURS));
    }

    public static function fits(string $challenge, string $answer): bool
    {
        $print = hash('sha256', $challenge.'.'.$answer, true);

        return (unpack('n', $print)[1] >> (16 - self::BITS)) === 0;
    }

    private static function sign(int $ends, string $salt): string
    {
        return hash_hmac('sha256', 'captcha.'.$ends.'.'.$salt, (string) config('app.key'));
    }
}
