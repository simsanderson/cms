<?php

namespace App\Http\Controllers;

use App\Services\MailConfig;
use App\Services\Languages;
use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\User;
use App\Services\Notifier;
use App\Support\MemberNumber;
use App\Support\Questions;
use App\Support\Registration;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Visitors making their own account. The address has to be confirmed, with the password
 * chosen, before the account can be used; so nobody can set one up in another person's name.
 */
class RegisterController extends Controller
{
    public function show()
    {
        // No email, no confirming, and failing to send would tell who has an account.
        abort_unless(Registration::allowed() && MailConfig::ready(), 404);

        return view('register.show', ['questions' => Registration::questions()]);
    }

    public function store(Request $request)
    {
        // No email, no confirming, and failing to send would tell who has an account.
        abort_unless(Registration::allowed() && MailConfig::ready(), 404);

        $sent = fn () => redirect('/register')->with('register_sent', true);

        // A box no person can see.
        if (filled($request->input('hp_web'))) {
            return $sent();
        }

        $questions = Registration::questions();
        [$rules, $names] = Questions::answering($questions);

        $data = $request->validate($rules + [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [], $names + ['name' => __('Name'), 'email' => __('Email'), 'password' => __('Password')]);

        $answers = Questions::answers($questions, $data['f'] ?? []);

        try {
            $shown = (int) Crypt::decryptString((string) $request->input('hp_at'));
        } catch (DecryptException) {
            $shown = 0;
        }

        if ($shown === 0 || now()->timestamp - $shown < 3) {
            throw ValidationException::withMessages(['form' => __('That was very quick. Please send it again.')]);
        }

        User::where('pending', 'email')->where('created_at', '<', now()->subDays(7))->delete();

        $user = User::where('email', $data['email'])->first();

        // The same answer whether or not the address has an account, so the form tells nobody
        // who is here. A few emails an hour to one address, whoever is asking.
        RateLimiter::attempt('register-mail:'.sha1(mb_strtolower($data['email'])), 3, function () use ($user, $data, $answers) {
            if ($user && $user->pending !== 'email') {
                try {
                    Mail::to($user->email)->send(new SiteNotice(__('You already have an account'),
                        __('Someone, perhaps you, tried to make an account with this address. You already have one: sign in, or reset your password.'), route('login')));
                } catch (Throwable $e) {
                    report($e);
                }

                return;
            }

            // Signing up again replaces an unconfirmed try, and ends its link.
            $account = $user ?? new User;
            $account->forceFill(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'role' => Role::Member, 'pending' => 'email', 'answers' => $answers ?: null])->save();

            $link = url(URL::temporarySignedRoute('register.confirm', now()->addDay(), ['user' => $account->id, 'v' => sha1($account->password)], absolute: false));

            try {
                Mail::to($account->email)->send(new SiteNotice(__('Confirm your email'),
                    __('Open this to finish making your account at :site. The link works for one day. If you did not ask for it, ignore this email.', ['site' => config('app.name')]), $link));
            } catch (Throwable $e) {
                report($e);
                $account->delete();

                throw ValidationException::withMessages(['form' => __('The confirmation email could not be sent. Please try again later.')]);
            }
        }, 3600);

        return $sent();
    }

    public function confirm(Request $request, User $user)
    {
        $this->check($request, $user);

        return view('register.confirm', ['user' => $user]);
    }

    public function confirmed(Request $request, User $user, Notifier $notifier)
    {
        $this->check($request, $user);

        if (! Hash::check((string) $request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => __('That is not the password chosen for this account.')]);
        }

        $open = Registration::mode() === 'open';
        $user->forceFill(['pending' => $open ? null : 'approval', 'email_verified_at' => now()])->save();

        // Where approval is wanted, the number may wait for it.
        if ($open || MemberNumber::settings()['when'] === 'signup') {
            MemberNumber::issue($user);
        }

        [$users, $addresses] = Registration::told();

        // Staff are written to in the site's language, not whichever the newcomer was reading.
        defer(fn () => Languages::inSiteLanguage(fn () => $notifier->send(
            $users,
            $open ? __('Someone made an account') : __('Someone is waiting for approval'),
            collect([['label' => __('Name'), 'value' => $user->name], ['label' => __('Email'), 'value' => $user->email], ...($user->answers ?? [])])
                ->map(fn ($answer) => $answer['label'].': '.$answer['value'])->implode("\n"),
            url('/admin/users'),
            $addresses,
        )));

        return view('register.done', ['open' => $open, 'number' => $user->number]);
    }

    private function check(Request $request, User $user): void
    {
        abort_unless($user->pending === 'email' && hash_equals(sha1($user->password), (string) $request->query('v')), 410);
    }
}
