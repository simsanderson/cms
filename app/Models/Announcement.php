<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** A message to everyone who comes to the site: a strip above the header, or a pop-up. */
class Announcement extends Model
{
    protected $fillable = ['name', 'message', 'link_url', 'link_label', 'place', 'color', 'audience', 'starts_at', 'ends_at', 'active'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'active' => 'boolean'];

    public function state(): string
    {
        return match (true) {
            ! $this->active => 'off',
            $this->starts_at?->isFuture() => 'scheduled',
            $this->ends_at !== null && ! $this->ends_at->isFuture() => 'ended',
            default => 'showing',
        };
    }

    /** @return Collection<int, self> what the person looking should see now */
    public static function current(): Collection
    {
        $who = auth()->check() ? 'members' : 'visitors';

        return static::where('active', true)->whereIn('audience', ['all', $who])->latest('id')->get()
            ->filter(fn (self $one) => $one->state() === 'showing')->values();
    }

    /** Changes with each edit, so a message someone closed comes back when it is reworded. */
    public function seenKey(): string
    {
        return 'seen-'.$this->id.'-'.$this->updated_at?->timestamp;
    }
}
