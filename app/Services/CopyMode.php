<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * A copy of a site being worked on, such as one being moved here before it opens. It is hidden
 * from search engines, and nobody but staff hears from it, though it holds real people's accounts.
 */
class CopyMode
{
    public static function on(): bool
    {
        try {
            return (bool) (Setting::group('copy')['on'] ?? false);
        } catch (Throwable) {
            return false; // not set up yet
        }
    }

    /**
     * Takes everyone but staff off an email about to go. False stops it: there is nobody left.
     * Null lets it carry on.
     */
    public static function mail(Email $message): ?bool
    {
        if (! self::on()) {
            return null;
        }

        $staff = User::where('role', '!=', Role::Member->value)->pluck('email')->map(fn (string $email) => mb_strtolower($email))->flip();
        $left = 0;

        foreach (['To', 'Cc', 'Bcc'] as $field) {
            $kept = array_values(array_filter($message->{"get$field"}(), fn (Address $one) => $staff->has(mb_strtolower($one->getAddress()))));
            $message->getHeaders()->remove($field);

            if ($kept !== []) {
                $message->{strtolower($field)}(...$kept);
                $left += count($kept);
            }
        }

        return $left > 0 ? null : false;
    }
}
