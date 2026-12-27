<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\EmailChange;
use App\Support\MemberNumber;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** Making the account one was invited to, with a password of one's own. */
class InviteController extends Controller
{
    public function show(Request $request, User $user)
    {
        $this->check($request, $user);

        return view('invite', ['user' => $user]);
    }

    public function accept(Request $request, User $user)
    {
        $this->check($request, $user);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [], ['name' => __('Name'), 'password' => __('Password')]);

        $user->forceFill($data + ['pending' => null, 'email_verified_at' => now(), 'locale' => app()->getLocale()])->save();
        MemberNumber::issue($user);

        return redirect('/admin/login')->with('status', __('Your account is ready. Sign in.'));
    }

    /** Good until it is used, or the address or password it was made from changes. */
    private function check(Request $request, User $user): void
    {
        abort_unless($user->pending === 'invite' && hash_equals(EmailChange::stamp($user), (string) $request->query('v')), 410);
    }
}
