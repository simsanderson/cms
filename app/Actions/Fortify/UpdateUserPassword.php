<?php

namespace App\Actions\Fortify;

use App\Models\ApiKey;
use App\Models\User;
use App\Support\Notice;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    /** @param array<string, string> $input */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ])->validateWithBag('updatePassword');

        $user->forceFill(['password' => $input['password']])->save();
        // Keys given to outside apps end with the old password.
        ApiKey::where('user_id', $user->id)->delete();
        Notice::success(__('Saved'));
    }
}
