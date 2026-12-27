<?php

namespace App\Services;

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\ConnectedSite;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Seeing and adding the accounts on a connected site, and doing the same for it here. */
class RemoteUsers
{
    public const PER_PAGE = 25;

    public function __construct(private SiteConnector $connector) {}

    /** @return ?array{users: array<int, array<string, mixed>>, last: int} null if the site will not say */
    public function list(ConnectedSite $site, string $search, int $page): ?array
    {
        try {
            $response = $this->connector->to($site)->get('/api/users', ['search' => $search, 'page' => $page]);

            return $response->successful() && is_array($response->json('users'))
                ? ['users' => $response->json('users'), 'last' => (int) $response->json('last')]
                : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return 'added'|'exists'|null */
    public function add(ConnectedSite $site, User $user, Role $role): ?string
    {
        try {
            $status = $this->connector->to($site)->timeout(30)
                ->post('/api/users', ['name' => $user->name, 'email' => $user->email, 'role' => $role->value])->json('status');
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return in_array($status, ['added', 'exists'], true) ? $status : null;
    }

    /** The other side of add(). An account already here is never changed, and no one is made an owner. */
    public function receive(ConnectedSite $from, string $name, string $email, Role $role): string
    {
        if (User::where('email', $email)->exists()) {
            return 'exists';
        }

        $user = User::create(['name' => $name, 'email' => $email, 'role' => $role, 'password' => Str::random(40)]);

        defer(function () use ($user, $from) {
            try {
                Mail::to($user->email, $user->name)->send(new SiteNotice(__('An account was made for you'),
                    __('An account at :site was made for you from :other. Choose "Forgot your password?" on the sign-in page to set your password.', ['site' => config('app.name'), 'other' => $from->name]),
                    route('login')));
            } catch (Throwable $e) {
                report($e);
            }
        });

        return 'added';
    }
}
