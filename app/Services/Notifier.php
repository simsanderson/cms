<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Mail\SiteNotice;
use App\Models\User;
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
     * @param  iterable<User>  $users
     * @param  array<string>  $addresses  people without an account, told by email only
     * @return array<string> what did not go out, for the caller to show
     */
    public function send(iterable $users, string $title, string $body, ?string $url = null, array $addresses = []): array
    {
        $users = collect($users);
        $failed = [];

        foreach ($users as $user) {
            try {
                Mail::to($user->email, $user->name)->send(new SiteNotice($title, $body, $url));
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
                Mail::to($address)->send(new SiteNotice($title, $body, $url));
            } catch (Throwable $e) {
                report($e);
                $failed[] = __('Email to :email', ['email' => $address]);
            }
        }

        try {
            $ids = $users->pluck('id');

            if ($this->push->send($ids, $title, $body, $url) === 0 && PushSubscription::whereIn('user_id', $ids)->exists()) {
                $failed[] = __('Push notifications');
            }
        } catch (Throwable $e) {
            report($e);
            $failed[] = __('Push notifications');
        }

        return $failed;
    }
}
