<?php

namespace App\Services;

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
     * @return array<string> what did not go out, for the caller to show
     */
    public function send(iterable $users, string $title, string $body, ?string $url = null): array
    {
        $users = collect($users);
        $failed = [];

        foreach ($users as $user) {
            try {
                Mail::raw($url ? "$body\n\n$url" : $body, fn ($mail) => $mail->to($user->email, $user->name)->subject($title));
            } catch (Throwable $e) {
                report($e);
                $failed[] = __('Email to :email', ['email' => $user->email]);
            }
        }

        try {
            $this->push->send($users->pluck('id'), $title, $body, $url);
        } catch (Throwable $e) {
            report($e);
            $failed[] = __('Push notifications');
        }

        return $failed;
    }
}
