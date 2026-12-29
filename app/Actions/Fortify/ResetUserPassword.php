<?php

namespace App\Actions\Fortify;

use App\Models\ApiKey;
use App\Models\User;
use App\Support\MemberNumber;
use App\Support\Registration;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    /** @param array<string, string> $input */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, ['password' => ['required', 'string', Password::defaults(), 'confirmed']])->validate();

        $invited = $user->pending === 'invite';

        // Where the site asks questions of newcomers, only the invitation's own page can ask them.
        if ($invited && Registration::questions() !== []) {
            throw ValidationException::withMessages(['password' => __('Open the link in your invitation to make your account.')]);
        }

        $user->forceFill(['password' => $input['password']] + ($invited ? ['pending' => null, 'email_verified_at' => now()] : []))->save();
        // Keys given to outside apps end with the old password.
        ApiKey::where('user_id', $user->id)->delete();

        if ($invited) {
            MemberNumber::issue($user);
        }
    }
}
