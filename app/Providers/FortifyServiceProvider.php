<?php

namespace App\Providers;

use Illuminate\Support\Facades\Cookie;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Illuminate\Support\Facades\Password;
use App\Services\MailConfig;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\FullLoad;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach ([LoginResponse::class, LogoutResponse::class, TwoFactorLoginResponse::class] as $response) {
            $this->app->singleton($response, FullLoad::class);
        }
    }

    public function boot(): void
    {
        // Asking for a link answers the same whether or not anyone has that address.
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, fn ($app) => $app->make(SuccessfulPasswordResetLinkRequestResponse::class, ['status' => Password::RESET_LINK_SENT]));

        $this->app->bind(FailedPasswordResetResponse::class, fn () => new class implements FailedPasswordResetResponse
        {
            public function toResponse($request)
            {
                throw ValidationException::withMessages(['email' => __('That link has expired or does not match. Ask for a new one.')]);
            }
        });

        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);

        // An account still waiting is told why, but only once the password is right.
        Fortify::authenticateUsing(function (Request $request) {
            // An email address, or a member number.
            $given = (string) $request->input('email');
            $user = User::where('email', $given)->first()
                ?? ($given === '' ? null : User::whereRaw('lower(number) = ?', [mb_strtolower(trim($given))])->first());

            // Counted for the account, or for the name typed, so the answer is the same either way.
            $guesses = $user ? 'signin-account:'.$user->id : 'signin-name:'.sha1(mb_strtolower(trim($given)));
            // A device that has signed in to this account before is never shut out by others' guessing.
            $known = $user && $request->cookie('known_device_'.$user->id) === sha1($user->password);

            if (! $known && RateLimiter::tooManyAttempts($guesses, 50)) {
                throw ValidationException::withMessages(['email' => __('Too many wrong passwords. Try again in an hour, or reset the password.')]);
            }

            if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
                RateLimiter::hit($guesses, 3600);

                return null;
            }

            RateLimiter::clear($guesses);
            Cookie::queue(Cookie::forever('known_device_'.$user->id, sha1($user->password)));

            self::unlockTwoStep($user);

            if ($user->pending) {
                throw ValidationException::withMessages(['email' => $user->pending === 'approval'
                    ? __('Your account is waiting for approval.')
                    : __('Confirm your email first: open the link we sent you.')]);
            }

            return $user;
        });

        // Sent here from the public site, they sign in on the site's own page.
        Fortify::loginView(function (Request $request) {
            $from = (string) parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH);

            return $from !== '' && ! preg_match('#(^|/)admin(/|$)#', $from) ? redirect('/login') : Inertia::render('auth/login');
        });
        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('auth/forgot-password', ['mailReady' => MailConfig::ready()]));
        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/reset-password', [
            'email' => (string) $request->query('email'),
            'token' => $request->route('token'),
        ]));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor'));
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));

        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip())),
            // One address trying many accounts.
            Limit::perHour(200)->by('login-ip:'.$request->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by($request->session()->get('login.id')));
    }

    /**
     * For an only owner who has lost their phone and backup codes, on a host with no command line:
     * a file storage/app/two-step-off.txt holding their email turns two-step off at their next
     * sign-in with the right password. It takes both the files and the password.
     */
    private static function unlockTwoStep(User $user): void
    {
        $file = storage_path('app/two-step-off.txt');

        if (is_file($file) && mb_strtolower(trim((string) file_get_contents($file))) === mb_strtolower($user->email)) {
            $user->turnOffTwoStepSignIn();
            @unlink($file);
        }
    }
}
