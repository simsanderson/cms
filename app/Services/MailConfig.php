<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Mail;

/** Points Laravel's mailer at the SMTP server entered on the Mail settings screen. */
class MailConfig
{
    /** Whether email really leaves. */
    public static function ready(): bool
    {
        return ! empty(Setting::group('mail')['host']) || ! in_array(config('mail.default'), ['log', 'none'], true);
    }

    public static function apply(): void
    {
        $mail = Setting::group('mail');

        if (empty($mail['host'])) {
            // On a live site, mail with nowhere to go is dropped: written to the log it would
            // leave password links lying in a file.
            // Sending then fails, so no screen ever says it went.
            if (app()->isProduction() && config('mail.default') === 'log') {
                config(['mail.default' => 'none', 'mail.mailers.none' => ['transport' => 'none']]);
                Mail::extend('none', fn () => new NoMail);
            }

            return;
        }

        config([
            'mail.default' => 'smtp',
            // Port 465 is encrypted from the start; other ports upgrade with STARTTLS.
            'mail.mailers.smtp.scheme' => (int) $mail['port'] === 465 ? 'smtps' : 'smtp',
            'mail.mailers.smtp.host' => $mail['host'],
            'mail.mailers.smtp.port' => (int) $mail['port'],
            'mail.mailers.smtp.username' => $mail['username'] ?? null,
            'mail.mailers.smtp.password' => $mail['password'] ?? null,
            'mail.from.address' => $mail['from_address'],
            'mail.from.name' => $mail['from_name'],
        ]);

        Mail::purge('smtp');
    }
}
