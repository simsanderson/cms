<?php

namespace App\Http\Controllers;

use App\Services\EmailChange;
use App\Models\User;
use Illuminate\Http\Request;

class EmailChangeController extends Controller
{
    public function show(Request $request, User $user)
    {
        $this->check($request, $user);

        return view('confirm-action', [
            'heading' => __('Confirm your new email address'),
            'lines' => [__(':name will sign in with :email.', ['name' => $user->name, 'email' => $request->query('to')])],
            'action' => $request->getRequestUri(),
            'button' => __('Confirm'),
        ]);
    }

    public function confirm(Request $request, User $user)
    {
        $email = $this->check($request, $user);
        $user->forceFill(['email' => $email])->save();

        return redirect('/admin/login')->with('status', __('Your email is changed. Sign in with the new address.'));
    }

    /** The link works once: it names the address it moves away from. */
    private function check(Request $request, User $user): string
    {
        $email = (string) $request->query('to');
        abort_unless($request->query('from') === EmailChange::stamp($user) && ! User::where('email', $email)->exists(), 410, __('This link has been used or has run out.'));

        return $email;
    }
}
