<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailChange;
use App\Support\MemberNumber;
use App\Support\Questions;
use App\Support\Registration;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** Making the account one was invited to, with a password of one's own. */
class InviteController extends Controller
{
    public function show(Request $request, User $user)
    {
        $this->check($request, $user);

        return view('invite', ['user' => $user, 'questions' => MemberNumber::asking(Registration::questions())]);
    }

    public function accept(Request $request, User $user)
    {
        $this->check($request, $user);

        $questions = MemberNumber::asking(Registration::questions());
        [$rules, $names] = Questions::answering($questions);

        $data = $request->validate($rules + [
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [], $names + ['name' => __('Name'), 'password' => __('Password')]);

        $user->forceFill([
            'name' => $data['name'], 'password' => $data['password'], 'answers' => \App\Support\Uploads::keep(Questions::answers($questions, $data['f'] ?? [])) ?: null,
            'pending' => null, 'email_verified_at' => now(), 'locale' => app()->getLocale(),
        ])->save();
        MemberNumber::issue($user);

        return redirect('/admin/login')->with('status', __('Your account is ready. Sign in.'));
    }

    /** Good until it is used, or the address or password it was made from changes. */
    private function check(Request $request, User $user): void
    {
        abort_unless($user->pending === 'invite' && hash_equals(EmailChange::stamp($user), (string) $request->query('v')), 410);
    }
}
