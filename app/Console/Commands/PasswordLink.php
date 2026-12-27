<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

class PasswordLink extends Command
{
    protected $signature = 'cms:password-link {email}';

    protected $description = 'Print a one-time link for setting a password, for when email is not set up';

    public function handle(): int
    {
        $user = User::where('email', mb_strtolower(trim($this->argument('email'))))->first();

        if (! $user) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }

        $token = Password::broker()->createToken($user);
        $this->line(route('password.reset', ['token' => $token, 'email' => $user->email]));
        $this->info('The link works once, for '.config('auth.passwords.users.expire').' minutes.');

        return self::SUCCESS;
    }
}
