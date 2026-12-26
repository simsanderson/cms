<?php

namespace App\Console\Commands;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;

class PasswordLink extends Command
{
    protected $signature = 'cms:password-link {email}';

    protected $description = 'Print a one-time link for setting a password, for when email is not set up';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }

        $token = Password::broker()->createToken($user);
        $this->line(Filament::getPanel('admin')->getResetPasswordUrl($token, $user));
        $this->info('The link works once, for '.config('auth.passwords.users.expire').' minutes.');

        return self::SUCCESS;
    }
}
