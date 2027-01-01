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
            'form' => Gate::forUser($user)->allows('forms') ? __('Someone sends a form') : null,
            'order' => Gate::forUser($user)->allows('orders') ? __('Someone buys something') : null,
            'signup' => in_array($user->role, Registration::STAFF, true) ? __('Someone makes an account') : null,
            'event-signup' => Gate::forUser($user)->allows('content') ? __('Someone signs up for an event') : null,
            'application' => Gate::forUser($user)->allows('learning') ? __('Someone applies') : null,
            'marking' => Gate::forUser($user)->allows('mark') ? __('Work is handed in to grade') : null,
            'payments' => Gate::forUser($user)->allows('money') ? __('A payment plan or subscription needs a look') : null,
            'question' => Gate::forUser($user)->allows('mark') ? __('A student asks a question') : null,
            'marked' => __('My work is graded'),
            'answered' => __('My question is answered'),
            'certificate' => __('I earn a certificate'),
            'reminder' => __('An event I signed up for is coming'),
            'cart' => \App\Services\CartReminders::on() ? __('I leave something in my cart') : null,
        ]);
    }

    public static function wants(User $user, ?string $kind, string $way): bool
    {
        return $kind === null || ($user->notices[$kind][$way] ?? true);
    }
}
