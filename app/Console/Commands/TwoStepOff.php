<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class TwoStepOff extends Command
{
    protected $signature = 'cms:two-step-off {email}';

    public function getDescription(): string
    {
        return __('Turn off two-step sign-in for someone who is locked out, the only owner included');
    }

    public function handle(): int
    {
        $user = User::where('email', mb_strtolower(trim($this->argument('email'))))->first();

        if (! $user) {
            $this->error(__('No account has that email address.'));

            return self::FAILURE;
        }

        $user->turnOffTwoStepSignIn();
        $this->info(__('Two-step sign-in is off for :name.', ['name' => $user->name]));

        return self::SUCCESS;
    }
}
