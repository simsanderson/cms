<?php

namespace App\Support;

/** How long something takes, as it is said. */
class Minutes
{
    public static function show(int $minutes): string
    {
        [$hours, $rest] = [intdiv($minutes, 60), $minutes % 60];

        return match (true) {
            $hours === 0 => __(':minutes min', ['minutes' => $rest]),
            $rest === 0 => __(':hours h', ['hours' => $hours]),
            default => __(':hours h :minutes min', ['hours' => $hours, 'minutes' => $rest]),
        };
    }
}
