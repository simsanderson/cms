<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;
use App\Mail\SiteNotice;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Throwable;

/** An account moves to a new address only once someone at that address agrees. */
class EmailChange
{
    /** What a link is tied to: change either and it stops working. */
    public static function stamp(User $user): string
    {
        return sha1($user->email.'|'.$user->password);
    }

    /** @return bool whether the link went out */
    public function ask(User $user, string $email): bool
    {
        if (RateLimiter::tooManyAttempts('email-change:'.$user->id, 5) || RateLimiter::tooManyAttempts('email-to:'.sha1($email), 3)) {
            return false;
        }

        RateLimiter::hit('email-change:'.$user->id, 3600);
        RateLimiter::hit('email-to:'.sha1($email), 3600);

        $link = url(URL::temporarySignedRoute('email.confirm', now()->addDay(),
            ['user' => $user->id, 'to' => $email, 'from' => self::stamp($user)], absolute: false));

        try {
            Mail::to($email, $user->name)->send(new SiteNotice(__('Confirm your new email address'),
                __(':name at :site asked to use this address. Open the link to agree. If that was not you, ignore this.', ['name' => $user->name, 'site' => config('app.name')]), $link));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        // The old address hears about it, in case it was not them. It may no longer work.
        try {
            Mail::to($user->email, $user->name)->send(new SiteNotice(__('Your email address is being changed'),
                __('Someone signed in to your account asked to change its email to :email. If that was not you, change your password.', ['email' => $email])));
        } catch (Throwable $e) {
            report($e);
        }

        return true;
    }
}
