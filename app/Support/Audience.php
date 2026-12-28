<?php

namespace App\Support;

use App\Models\Enrollment;
use App\Models\MemberLevel;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who something is for: everyone, visitors, anyone signed in, or a member level and higher,
 * written "level:5". Staff who edit the site see whatever is kept for members.
 */
class Audience
{
    /** @var array<int, int>|null level id => rank */
    private ?array $ranks = null;

    private ?int $mine = null;

    public function __construct(private ?User $user) {}

    public function allows(?string $audience): bool
    {
        $audience = $audience ?: 'all';

        return match (true) {
            $audience === 'all' => true,
            $audience === 'visitors' => $this->user === null,
            $this->user === null => false,
            $audience === 'members' || $this->user->role->editsContent() => true,
            $audience === 'staff' => false,
            default => $this->reaches((int) substr($audience, strlen('level:'))),
        };
    }

    /** @return Collection<int, MemberLevel> the memberships to be joined that would open this */
    public static function opening(?string $audience): Collection
    {
        if (! str_starts_with((string) $audience, 'level:')) {
            return new Collection;
        }

        $rank = MemberLevel::whereKey((int) substr($audience, strlen('level:')))->value('rank');

        return $rank === null ? new Collection : MemberLevel::sold()->where('rank', '>=', $rank)->get();
    }

    /** A level that no longer exists lets nobody in but staff. */
    private function reaches(int $level): bool
    {
        $this->ranks ??= MemberLevel::pluck('rank', 'id')->map(intval(...))->all();

        // The highest of the person's own level, their groups' and any they have joined that has not run out.
        $this->mine ??= collect([$this->user->member_level_id, ...$this->user->groups()->pluck('member_level_id'),
            ...Enrollment::running()->where('user_id', $this->user->id)->whereNotNull('member_level_id')->pluck('member_level_id')])
            ->map(fn ($id) => $this->ranks[$id] ?? -1)->max();

        return isset($this->ranks[$level]) && $this->mine >= $this->ranks[$level];
    }

    /** @return array<string, string> value => what it is called, for a choice */
    public static function options(bool $visitors = false): array
    {
        return ['all' => __('Everyone'), 'members' => __('Only people signed in')]
            + ($visitors ? ['visitors' => __('Only visitors not signed in')] : [])
            + ['staff' => __('Only staff')]
            + MemberLevel::orderBy('rank')->get()->mapWithKeys(fn (MemberLevel $level) => ["level:{$level->id}" => __(':level and higher', ['level' => $level->name])])->all();
    }
}
