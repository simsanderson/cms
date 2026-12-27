<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\MemberNumber;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    /** @param array<string, string> $input */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, ['password' => ['required', 'string', Password::defaults(), 'confirmed']])->validate();

        $invited = $user->pending === 'invite';
        $user->forceFill(['password' => $input['password']] + ($invited ? ['pending' => null, 'email_verified_at' => now()] : []))->save();

        if ($invited) {
            MemberNumber::issue($user);
        }
    }
}
