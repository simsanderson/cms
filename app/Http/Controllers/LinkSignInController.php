<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CopyMode;
use App\Services\MailConfig;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Signing in without the password, by a link emailed to the account's address. It works once and
 * for a quarter of an hour, stops working if the password changes, and an account with two-step
 * sign-in is still asked for its code.
 */
class LinkSignInController extends Controller
{
    private const MINUTES = 15;

    public function send(Request $request, Notifier $notifier)
    {
        $email = mb_strtolower(trim((string) $request->validate(['email' => ['required', 'email', 'max:200']])['email']));

        // The answer is the same whether or not anyone has that address.
        $answer = back()->with('status', __('If there is an account for that address, a link to sign in is on its way. It works for :minutes minutes.', ['minutes' => self::MINUTES]));

        if (! MailConfig::ready() || RateLimiter::tooManyAttempts($key = 'signin-link:'.sha1($email), 3)) {
            return $answer;
        }

        RateLimiter::hit($key, self::MINUTES * 60);
        $user = User::where('email', $email)->whereNull('pending')->first();

        if (! $user || (CopyMode::on() && ! $user->role->isStaff())) {
            return $answer;
        }

        $token = Str::random(48);
        Cache::put(self::kept($token), ['user' => $user->id, 'password' => sha1($user->password)], now()->addMinutes(self::MINUTES));

        $notifier->send([], __('Your link to sign in'),
            __('Open this to sign in to :site. It works once, for :minutes minutes. If you did not ask for it, do nothing.', ['site' => config('app.name'), 'minutes' => self::MINUTES]),
            url('/login/link/'.$token), [$user->email]);

        return $answer;
    }

    /** A button, so that a mail program looking ahead at the link does not use it up. */
    public function show(string $token)
    {
        return view('login-link', ['token' => $token, 'works' => Cache::has(self::kept($token))]);
    }

    public function enter(Request $request, string $token)
    {
        $kept = Cache::pull(self::kept($token));
        $user = $kept ? User::whereKey($kept['user'])->whereNull('pending')->first() : null;

        if (! $user || sha1($user->password) !== $kept['password']) {
            return redirect('/login')->withErrors(['email' => __('That link has expired or does not match. Ask for a new one.')]);
        }

        if ($user->hasTwoStepSignIn()) {
            $request->session()->put(['login.id' => $user->id, 'login.remember' => false]);

            return redirect('/admin/two-factor-challenge');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended($user->role->isStaff() ? '/admin' : '/account');
    }

    private static function kept(string $token): string
    {
        return 'signin-link:'.hash('sha256', $token);
    }
}
