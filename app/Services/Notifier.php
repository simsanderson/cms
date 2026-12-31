<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Mail\SiteNotice;
use App\Models\User;
use App\Support\Notices;
use Closure;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The one way to tell people something: by email and to their devices. Approvals and the rest
 * call this. A failure in one way never stops the other, or the work that caused the notice.
 */
class Notifier
{
    public function __construct(private Push $push) {}

    /**
     * Each person is written to in their own language, by the ways they have left on. Words that
     * need translating are given as a function, which is run again for each language.
     *
     * @param  iterable<User>  $users
     * @param  array<string>  $addresses  people without an account, told by email only
     * @param  ?string  $kind  one of the notices a person may turn off; null is always sent
     * @return array<string> what did not go out, for the caller to show
     */
    public function send(iterable $users, string|Closure $title, string|Closure $body, ?string $url = null, array $addresses = [], ?string $kind = null, ?string $stop = null): array
    {
        $users = collect($users);
        $failed = [];
        $words = fn (string|Closure $text): string => $text instanceof Closure ? $text() : $text;
        $mail = fn () => new SiteNotice($words($title), $words($body), $url, $stop);

        foreach ($users->filter(fn (User $user) => Notices::wants($user, $kind, 'mail')) as $user) {
            try {
                Languages::in($user->preferredLocale(), fn () => Mail::to($user->email, $user->name)->send($mail()));
            } catch (Throwable $e) {
                report($e);
                $failed[] = __('Email to :email', ['email' => $user->email]);
            }
        }

        $already = $users->pluck('email')->map(fn (string $email) => mb_strtolower($email));

        foreach ($addresses as $address) {
            if ($already->contains(mb_strtolower($address))) {
                continue;
            }

            try {
                Languages::inSiteLanguage(fn () => Mail::to($address)->send($mail()));
            } catch (Throwable $e) {
                report($e);
                $failed[] = __('Email to :email', ['email' => $address]);
            }
        }

        try {
            $refused = false;

            foreach ($users->filter(fn (User $user) => Notices::wants($user, $kind, 'push'))->groupBy(fn (User $user) => $user->preferredLocale()) as $code => $group) {
                $ids = $group->pluck('id');
                $taken = Languages::in($code, fn () => $this->push->send($ids, $words($title), $words($body), $url));
                $refused = $refused || ($taken === 0 && PushSubscription::whereIn('user_id', $ids)->exists());
            }

            if ($refused) {
                $failed[] = __('Push notifications');
            }
        } catch (Throwable $e) {
            report($e);
            $failed[] = __('Push notifications');
        }

        return $failed;
    }
}
