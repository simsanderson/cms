<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class TwoStepOff extends Command
{
    protected $signature = 'cms:two-step-off {email}';

    protected $description = 'Turn off two-step sign-in for someone who is locked out, the only owner included';

    public function handle(): int
    {
        $user = User::where('email', mb_strtolower(trim($this->argument('email'))))->first();

        if (! $user) {
            $this->error('No account has that email address.');

            return self::FAILURE;
        }

        $user->turnOffTwoStepSignIn();
        $this->info('Two-step sign-in is off for '.$user->name.'.');

        return self::SUCCESS;
    }
}
