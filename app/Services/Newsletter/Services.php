<?php

namespace App\Services\Newsletter;

use App\Models\Setting;

class Services
{
    /** @return array<string, class-string<EmailService>> */
    public static function all(): array
    {
        return ['constant-contact' => ConstantContact::class];
    }

    public static function current(): EmailService
    {
        return app(self::all()[Setting::group('newsletter')['service'] ?? ''] ?? ConstantContact::class);
    }

    /** Connected, with a list and a sender chosen: signing up and sending can work. */
    public static function ready(): bool
    {
        $saved = Setting::group('newsletter');

        return filled($saved['list'] ?? null) && filled($saved['from'] ?? null) && self::current()->connected();
    }
}
