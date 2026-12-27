<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class MakeOwner extends Command
{
    protected $signature = 'cms:owner {--name=} {--email=}';

    public function getDescription(): string
    {
        return __('Create the owner account for a new site. With --name and --email, a link to set the password is printed');
    }

    public function handle(): int
    {
        $name = $this->option('name');
        $email = $this->option('email');

        if ($name && $email) {
            Validator::make(['email' => $email], ['email' => 'required|email|unique:users,email'])->validate();
            // Nobody is told this one; the owner sets their own through the link.
            User::create(['name' => $name, 'email' => $email, 'password' => Str::random(64), 'role' => Role::Owner]);

            return $this->call('cms:password-link', ['email' => $email]);
        }

        $name = text(__('Name'), required: true);
        $email = text(__('Email'), required: true, validate: ['email' => 'required|email|unique:users,email']);
        $password = password(__('Password (12 characters or more)'), required: true, validate: ['password' => 'required|min:12']);

        User::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => Role::Owner]);
        $this->info(__('Owner created. Sign in at :address', ['address' => url('/admin')]));

        return self::SUCCESS;
    }
}
