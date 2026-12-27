<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

class PasswordLink extends Command
{
    protected $signature = 'cms:password-link {email}';

    public function getDescription(): string
    {
        return __('Print a one-time link for setting a password, for when email is not set up');
    }

    public function handle(): int
    {
        $user = User::where('email', mb_strtolower(trim($this->argument('email'))))->first();

        if (! $user) {
            $this->error(__('No account has that email address.'));

            return self::FAILURE;
        }

        $token = Password::broker()->createToken($user);
        $this->line(route('password.reset', ['token' => $token, 'email' => $user->email]));
        $this->info(__('The link works once, for :minutes minutes.', ['minutes' => config('auth.passwords.users.expire')]));

        return self::SUCCESS;
    }
}
