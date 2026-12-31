<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something happening at a time and perhaps a place, once or on a repeating day. */
class Event extends Model
{
    use HasHistory;

    /** What history holds of it, and brings back. */
    public const KEEPS = ['title', 'excerpt', 'body', 'place', 'address', 'translations'];

    use HasMainImage, HasTranslations, Searchable;

    public const REPEATS = ['weekly', 'fortnightly', 'monthly', 'monthly_weekday'];

    protected $fillable = [
        'title', 'slug', 'excerpt', 'body', 'image_id', 'starts_at', 'ends_at', 'timezone', 'all_day', 'repeats', 'repeat_until', 'skipped',
        'place', 'address', 'online_url', 'audience', 'published', 'signup', 'form_id', 'capacity', 'party', 'notify', 'notify_emails',
    ];

    protected $casts = [
        'starts_at' => 'datetime', 'ends_at' => 'datetime', 'repeat_until' => 'date', 'all_day' => 'boolean', 'skipped' => 'array',
        'published' => 'boolean', 'signup' => 'boolean', 'capacity' => 'integer', 'party' => 'integer', 'notify' => 'array', 'image_id' => 'integer',
    ];

    public ?array $blocks = null;

    public function signups(): HasMany
    {
        return $this->hasMany(EventSignup::class);
    }

    /**
     * The dates it falls on that are not over by $from, soonest first.
     *
     * @return list<object{start: CarbonImmutable, end: ?CarbonImmutable, date: string}> in the event's own zone
     */
    public function occurrences(\DateTimeInterface $from, int $most = 8, ?\DateTimeInterface $to = null): array
    {
        $first = CarbonImmutable::instance($this->starts_at)->setTimezone($this->timezone);
        $lasts = $this->ends_at ? CarbonImmutable::instance($this->ends_at)->setTimezone($this->timezone) : null;
        $days = $lasts ? (int) $first->startOfDay()->diffInDays($lasts->startOfDay()) : 0;
        $from = CarbonImmutable::instance($from);
        $last = $this->repeat_until?->toDateString();
        $found = [];
        $n = 0;

        // Begin a little before the date asked for, however long it has been repeating.
        if ($this->repeats && $from->greaterThan($first)) {
            $n = max(0, (int) floor($first->diffInDays($from) / match ($this->repeats) { 'weekly' => 7, 'fortnightly' => 14, default => 31 }) - 2 - intdiv($days, 7));
        }

        for ($tries = 0; count($found) < $most && $tries < 600; $tries++, $n++) {
            $start = $this->nth($first, $n);
            $date = $start->toDateString();

            if (($last && $date > $last) || ($to && $start->greaterThan($to))) {
                break;
            }

            // It ends by the clock, on the same number of days later.
            $end = $lasts ? $start->addDays($days)->setTime($lasts->hour, $lasts->minute) : null;
            $over = $end ?? ($this->all_day ? $start->endOfDay() : $start->addHour());

            if ($over->greaterThanOrEqualTo($from) && ! in_array($date, $this->skipped ?? [], true)) {
                $found[] = (object) ['start' => $start, 'end' => $end, 'date' => $date];
            }

            if (! $this->repeats) {
                break;
            }
        }

        return $found;
    }

    private function nth(CarbonImmutable $first, int $n): CarbonImmutable
    {
        return match ($this->repeats) {
            'weekly' => $first->addWeeks($n),
            'fortnightly' => $first->addWeeks(2 * $n),
            'monthly' => $first->addMonthsNoOverflow($n),
            'monthly_weekday' => $this->weekdayOf($first, $n),
            default => $first,
        };
    }

    /** The same weekday of a later month: the second Tuesday stays the second; a fifth is the last. */
    private function weekdayOf(CarbonImmutable $first, int $n): CarbonImmutable
    {
        $month = $first->startOfMonth()->addMonthsNoOverflow($n);
        $which = intdiv($first->day - 1, 7) + 1;
        $day = $which > 4 ? $month->lastOfMonth($first->dayOfWeek) : $month->nthOfMonth($which, $first->dayOfWeek);

        return $day->setTime($first->hour, $first->minute);
    }

    /** The date as a list shows it, written the way the reader's language writes dates. */
    public function span(object $one): string
    {
        $write = fn (CarbonImmutable $at) => $at->isoFormat('LL').($this->all_day ? '' : ', '.$at->translatedFormat('g:i a'));
        $same = ! $one->end || $one->end->isSameDay($one->start);

        return $write($one->start).($same ? '' : ' – '.$write($one->end));
    }

    /** When one date of it is, in words, in the reader's language. */
    public function when(object $one): string
    {
        $day = fn (CarbonImmutable $at) => $at->translatedFormat('l, j F Y');
        $time = fn (CarbonImmutable $at) => $at->translatedFormat('g:i a');
        $sameDay = ! $one->end || $one->end->isSameDay($one->start);

        if ($this->all_day) {
            return $sameDay ? $day($one->start) : $day($one->start).' – '.$day($one->end);
        }

        $zone = $one->start->format('T');
        // A zone with no short name of its own shows as a number, which says little on its own.
        $zone = preg_match('/^[+-]/', $zone) ? 'UTC'.$zone : $zone;

        return $day($one->start).', '.$time($one->start).($one->end ? ' – '.($sameDay ? '' : $day($one->end).', ').$time($one->end) : '').' '.$zone;
    }
}
