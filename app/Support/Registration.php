<?php

namespace App\Support;

use App\Services\MailConfig;
use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

/** Whether visitors may make their own accounts on this site. Off until someone turns it on. */
class Registration
{
    public const MODES = ['closed', 'open', 'approval'];

    /** Those who can approve, and so may be chosen to hear about it. */
    public const STAFF = [Role::Owner, Role::Admin];

    public static function settings(): array
    {
        return Setting::group('accounts');
    }

    /** @return array<int, array<string, mixed>> what this site asks at sign-up, besides name, email and password */
    public static function questions(): array
    {
        return self::settings()['questions'] ?? [];
    }

    public static function mode(): string
    {
        return self::settings()['registration'] ?? 'closed';
    }

    /**
     * Who hears that someone is waiting: the people and addresses chosen under Settings,
     * or owners and admins while nothing is chosen.
     *
     * @return array{0: Collection<int, User>, 1: array<int, string>}
     */
    public static function told(): array
    {
        $settings = Setting::group('accounts');
        $users = User::whereIn('id', $settings['notify'] ?? [])->whereIn('role', self::STAFF)->get();
        $addresses = $settings['emails'] ?? [];

        if ($users->isEmpty() && $addresses === []) {
            $users = User::whereIn('role', self::STAFF)->get();
        }

        return [$users, $addresses];
    }

    public static function allowed(): bool
    {
        // Without email nobody can confirm, so no link offers it and the page is not there.
        return self::mode() !== 'closed' && MailConfig::ready();
    }
}
