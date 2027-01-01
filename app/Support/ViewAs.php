<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\MemberLevel;
use App\Models\User;

/**
 * Staff looking at the public site as someone else would: a visitor, a signed-in member or a
 * member of a level. Nobody's account is used or changed.
 */
class ViewAs
{
    /** What is being looked at now, set for one request. */
    public static ?string $showing = null;

    /** @return array<string, string> value => what it is called */
    public static function options(): array
    {
        return ['visitor' => __('A visitor'), 'member' => __('A member')]
            + MemberLevel::orderBy('rank')->get()->mapWithKeys(fn (MemberLevel $level) => ["level:{$level->id}" => $level->name])->all();
    }

    /** Someone who is nobody in particular. Never saved. */
    public static function standIn(string $as): User
    {
        $user = new class extends User
        {
            protected $table = 'users';

            public function save(array $options = []): bool
            {
                return false;
            }

            public function getForeignKey(): string
            {
                return 'user_id';
            }

            public function joiningTableSegment(): string
            {
                return 'user';
            }
        };

        $user->forceFill([
            // No row has this, so nothing of anyone's is shown.
            'id' => 0, 'name' => self::options()[$as] ?? __('A member'), 'email' => '', 'role' => Role::Member,
            'member_level_id' => str_starts_with($as, 'level:') ? (int) substr($as, strlen('level:')) : null,
        ]);

        return $user;
    }
}
