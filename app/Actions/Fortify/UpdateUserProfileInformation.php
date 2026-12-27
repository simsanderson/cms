<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\EmailChange;
use App\Services\MailConfig;
use App\Support\Notice;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    public function __construct(private EmailChange $change) {}

    /** @param array<string, string> $input */
    public function update(User $user, array $input): void
    {
        $input['email'] = mb_strtolower(trim((string) ($input['email'] ?? '')));
        $moving = $input['email'] !== $user->email;

        Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            // A session left open is not enough to move an account to another address.
            'current_password' => $moving ? ['required', 'string', 'current_password:web'] : ['nullable'],
        ])->validateWithBag('updateProfileInformation');

        $user->forceFill(['name' => $input['name']])->save();

        if ($moving && MailConfig::ready()) {
            if ($this->change->ask($user, $input['email'])) {
                Notice::stay(__('Check your new address'), __('Your email changes when you open the link we sent to :email.', ['email' => $input['email']]));
            } else {
                Notice::error(__('Not sent'), __('The link could not be sent, so your email is unchanged. Try again later.'));
            }

            return;
        }

        $user->forceFill(['email' => $input['email']])->save();
        Notice::success(__('Saved'));
    }
}
