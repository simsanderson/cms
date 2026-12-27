<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * The notices a person may turn off, by email, on their devices or both. What guards their own
 * account (a changed address, an approval) is not here: that is always sent.
 */
class Notices
{
    public const WAYS = ['mail', 'push'];

    /** @return array<string, string> kind => what it is, for those this person can be sent */
    public static function for(User $user): array
    {
        return array_filter([
            'form' => Gate::forUser($user)->allows('content') ? __('Someone sends a form') : null,
            'order' => Gate::forUser($user)->allows('users') ? __('Someone buys something') : null,
            'signup' => in_array($user->role, Registration::STAFF, true) ? __('Someone makes an account') : null,
        ]);
    }

    public static function wants(User $user, ?string $kind, string $way): bool
    {
        return $kind === null || ($user->notices[$kind][$way] ?? true);
    }
}
