<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Something people book a time for: when it is open and how long it takes. */
class AppointmentType extends Model
{
    protected $fillable = ['name', 'slug', 'description', 'place', 'minutes', 'gap', 'hours', 'timezone', 'days_ahead', 'notice_hours', 'days_off', 'members', 'shared', 'published', 'notify'];

    protected $casts = ['hours' => 'array', 'notify' => 'array', 'members' => 'boolean', 'shared' => 'boolean', 'published' => 'boolean', 'minutes' => 'integer', 'gap' => 'integer', 'days_ahead' => 'integer', 'notice_hours' => 'integer'];

    protected static function booted(): void
    {
        // The web address, made from the name when it is first saved.
        static::creating(function (AppointmentType $type) {
            if ($type->slug) {
                return;
            }

            $base = $slug = Str::slug(Str::limit($type->name, 80, '')) ?: 'appointment';

            // "cancel" is where cancelling lives.
            for ($i = 2; $slug === 'cancel' || self::where('slug', $slug)->exists(); $i++) {
                $slug = "$base-$i";
            }

            $type->slug = $slug;
        });
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * Times written as "9:00-12:00, 13:00-17:00". Null when something in it cannot be read.
     *
     * @return ?list<array{int, int}> minutes from midnight
     */
    public static function ranges(?string $written): ?array
    {
        $ranges = [];

        foreach (preg_split('/[,;]+/', (string) $written, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (blank($part)) {
                continue;
            }

            if (! preg_match('/^\s*([01]?\d|2[0-3]):([0-5]\d)\s*-\s*([01]?\d|2[0-4]):([0-5]\d)\s*$/', $part, $found)) {
                return null;
            }

            [$from, $to] = [$found[1] * 60 + $found[2], $found[3] * 60 + $found[4]];

            if ($to <= $from || $to > 1440) {
                return null;
            }

            $ranges[] = [$from, $to];
        }

        return $ranges;
    }

    /**
     * The times still open, by day.
     *
     * @return Collection<string, Collection<int, CarbonImmutable>> 'Y-m-d' => starts
     */
    public function open(): Collection
    {
        $first = CarbonImmutable::now($this->timezone)->addHours($this->notice_hours);
        $last = CarbonImmutable::now($this->timezone)->addDays($this->days_ahead)->endOfDay();
        // One calendar may be several kinds: a person cannot be in two places.
        $taken = Appointment::where('ends_at', '>', now()->utc())
            ->where(fn ($query) => $query->where('appointment_type_id', $this->id)
                ->when($this->shared, fn ($query) => $query->orWhereHas('type', fn ($type) => $type->where('shared', true))))
            ->get(['starts_at', 'ends_at'])->map(fn (Appointment $one) => [$one->starts_at->getTimestamp(), $one->ends_at->getTimestamp()]);
        $off = preg_split('/[\s,;]+/', (string) $this->days_off, -1, PREG_SPLIT_NO_EMPTY);
        $found = collect();

        for ($day = CarbonImmutable::now($this->timezone)->startOfDay(); $day <= $last; $day = $day->addDay()) {
            if (in_array($day->toDateString(), $off, true)) {
                continue;
            }

            foreach (self::ranges($this->hours[$day->dayOfWeek] ?? '') ?? [] as [$from, $to]) {
                for ($at = $from; $at + $this->minutes <= $to; $at += $this->minutes + $this->gap) {
                    // By the clock, so a change of the clocks does not shift the day's times.
                    $start = $day->setTime(intdiv($at, 60), $at % 60);
                    $begins = $start->getTimestamp();
                    $ends = $begins + ($this->minutes + $this->gap) * 60;

                    if ($start < $first || $taken->contains(fn (array $one) => $begins < $one[1] + $this->gap * 60 && $ends > $one[0])) {
                        continue;
                    }

                    $found[$day->toDateString()] ??= collect();
                    $found[$day->toDateString()]->push($start);
                }
            }
        }

        return $found;
    }
}
