<?php

namespace App\Support;

/** The colours offered for buttons and announcements: each reads clearly with white on it. */
class Colors
{
    public const ALL = ['theme' => 'var(--color-accent)', 'amber' => '#b45309', 'blue' => '#1d4ed8', 'green' => '#15803d', 'red' => '#b91c1c', 'purple' => '#6d28d9', 'dark' => '#1f2937'];

    /** @return array<string, string> key => name shown */
    public static function names(): array
    {
        return ['theme' => __('Theme colour'), 'amber' => __('Amber'), 'blue' => __('Blue'), 'green' => __('Green'), 'red' => __('Red'), 'purple' => __('Purple'), 'dark' => __('Dark')];
    }

    public static function hex(?string $key): string
    {
        return self::ALL[$key] ?? self::ALL['amber'];
    }
}
