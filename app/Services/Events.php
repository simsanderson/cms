<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Carbon\CarbonImmutable;
use App\Mail\SiteNotice;
use App\Models\Event;
use App\Models\EventSignup;
use App\Models\User;
use App\Support\Audience;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** The calendar, and keeping those who signed up told. */
class Events
{
    public function __construct(private Notifier $notifier) {}

    /**
     * What is coming that this person may see. One that repeats shows its next few dates only.
     *
     * @return Collection<int, object{event: Event, one: object}>
     */
    public function upcoming(?User $user, int $most = 60, int $each = 4, ?\DateTimeInterface $from = null): Collection
    {
        $from = CarbonImmutable::instance($from ?? now());

        return $this->listed($user)
            // Those over and done are not loaded at all.
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->whereNotNull('repeats')->where(fn ($query) => $query->whereNull('repeat_until')->orWhere('repeat_until', '>=', $from->subDay()->toDateString())))
                ->orWhere('starts_at', '>=', $from->subDays(1))->orWhere('ends_at', '>=', $from->subDays(1)))
            ->get()
            ->flatMap(fn (Event $event) => array_map(fn (object $one) => (object) ['event' => $event, 'one' => $one], $event->occurrences($from, $event->repeats ? $each : 1)))
            ->sortBy(fn (object $row) => $row->one->start->getTimestamp())->take($most)->values();
    }

    /** What is on each day of one month, past or to come. @return Collection<string, Collection<int, object{event: Event, one: object}>> */
    public function month(?User $user, CarbonImmutable $first): Collection
    {
        return $this->listed($user)
            ->where(fn ($query) => $query->whereNotNull('repeats')->orWhereBetween('starts_at', [$first->subDays(2), $first->endOfMonth()->addDays(2)]))
            ->get()
            // Sixty-two dates is more than a month of daily ones.
            ->flatMap(fn (Event $event) => array_map(fn (object $one) => (object) ['event' => $event, 'one' => $one], $event->occurrences($first, $event->repeats ? 62 : 1)))
            ->filter(fn (object $row) => $row->one->start->format('Y-m') === $first->format('Y-m'))
            ->sortBy(fn (object $row) => $row->one->start->getTimestamp())
            ->groupBy(fn (object $row) => $row->one->start->toDateString());
    }

/** Those that are over, the latest first. A repeating one shows the dates it has had this past year. */
    public function past(?User $user, int $most = 40): Collection
    {
        return $this->listed($user)->where('starts_at', '<', now())->get()
            ->flatMap(fn (Event $event) => array_map(fn (object $one) => (object) ['event' => $event, 'one' => $one],
                array_filter($event->occurrences($event->repeats ? now()->subYear() : $event->starts_at, $event->repeats ? 60 : 1), fn (object $one) => ($one->end ?? $one->start)->isPast())))
            ->sortByDesc(fn (object $row) => $row->one->start->getTimestamp())->take($most)->values();
    }

    private function listed(?User $user): Builder
    {
        $audience = new Audience($user);
        $allowed = array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)));

        return Event::with('image')->where('published', true)
            ->when(! $user?->role->editsContent(), fn ($query) => $query->whereIn('audience', $allowed));
    }

    /** Those signed up for a date still to come follow it, or hear that it is off. */
    public function follow(Event $event, string $zone, bool $repeated): void
    {
        foreach ($event->signups()->where('starts_at', '>', now()->utc())->get() as $signup) {
            $was = $signup->starts_at->copy()->setTimezone($zone)->toDateString();
            // A single event moved to another day takes them with it; a date of a repeating one does not.
            $now = collect($event->occurrences(now()->subDay(), 200))
                ->first(fn (object $one) => ! $event->repeats && ! $repeated ? true : $one->start->toDateString() === $was);

            if (! $now) {
                $this->cancelled($event, $signup);
                $signup->delete();

                continue;
            }

            if ($now->start->getTimestamp() !== $signup->starts_at->getTimestamp()) {
                // Two dates of theirs may now fall together.
                if ($event->signups()->where('email', $signup->email)->where('starts_at', $now->start->utc())->whereKeyNot($signup->id)->exists()) {
                    $signup->delete();

                    continue;
                }

                $signup->update(['starts_at' => $now->start->utc(), 'reminded_at' => null]);
                $this->tell($signup, fn () => __('The time of “:what” has changed', ['what' => $event->shown('title')]),
                    fn () => __('It is now: :when', ['when' => $event->when($now)]), url('/events/'.$event->slug));
            }
        }
    }

    public function cancelled(Event $event, EventSignup $signup): void
    {
        $this->tell($signup, fn () => __('“:what” is off', ['what' => $event->shown('title')]),
            fn () => __('The date you signed up for, :when, is no longer happening.', ['when' => $signup->starts_at->copy()->setTimezone($event->timezone)->translatedFormat('l, j F Y')]), url('/events'));
    }

    /** To their account and devices if they have one; otherwise an email, in the language they signed up in. */
    public function tell(EventSignup $signup, Closure $title, Closure $body, string $url, ?string $kind = null): void
    {
        if ($signup->user && mb_strtolower($signup->user->email) === $signup->email) {
            $this->notifier->send([$signup->user], $title, $body, $url, [], $kind);

            return;
        }

        try {
            Languages::in($signup->language, fn () => Mail::to($signup->email, $signup->name)->send(new SiteNotice($title(), $body(), $url)));
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function confirm(EventSignup $signup, bool $moved = false): void
    {
        $event = $signup->event;
        $at = $this->date($signup);

        if ($signup->waiting) {
            $this->tell($signup, fn () => __('You are on the waiting list for “:what”', ['what' => $event->shown('title')]),
                fn () => implode("\n", array_filter([
                    $event->when($at), $event->place,
                    __('People: :count', ['count' => $signup->people]),
                    __('We will tell you if a place opens. To leave the list, open the link.'),
                ])), url('/events/signup/'.$signup->token));

            return;
        }

        $this->tell($signup, fn () => $moved ? __('A place has opened at “:what”', ['what' => $event->shown('title')]) : __('You are signed up for “:what”', ['what' => $event->shown('title')]),
            fn () => implode("\n", array_filter([
                $event->when($at), $event->place, $event->address,
                __('People: :count', ['count' => $signup->people]),
                __('If you cannot come, open the link to cancel.'),
            ])), url('/events/signup/'.$signup->token));
    }

    /** People taken, and so not open, on one date. Those waiting take none. */
    public function taken(Event $event, \DateTimeInterface $start): int
    {
        return (int) $event->signups()->where('starts_at', $start)->where('waiting', false)->sum('people');
    }

    /** Moves those waiting into any places now free, the longest waiting first. */
    public function moveUp(Event $event): void
    {
        Cache::lock('event-list:'.$event->id, 30)->block(10, function () use ($event) {
            $waiting = $event->signups()->where('waiting', true)->where('starts_at', '>', now()->utc())->orderBy('id')->get();

            foreach ($waiting as $signup) {
                if ($event->capacity && $this->taken($event, $signup->starts_at) + $signup->people > $event->capacity) {
                    continue;
                }

                $signup->update(['waiting' => false, 'reminded_at' => $signup->starts_at->lessThan(now()->addDay()) ? now() : null]);
                $signup->setRelation('event', $event);
                $this->confirm($signup, true);
            }
        });
    }

    public function tellStaff(EventSignup $signup): void
    {
        $event = $signup->event;
        $chosen = User::whereIn('id', $event->notify ?? [])->get()->filter(fn (User $user) => Gate::forUser($user)->allows('content'));
        $addresses = preg_split('/[\s,;]+/', (string) $event->notify_emails, -1, PREG_SPLIT_NO_EMPTY);

        if ($chosen->isEmpty() && ! $addresses) {
            return;
        }

        $this->notifier->send($chosen, fn () => $signup->waiting ? __('Someone joined the waiting list for an event') : __('Someone signed up for an event'),
            fn () => $event->title."\n".$event->when($this->date($signup))."\n".$signup->name.' <'.$signup->email.'> ('.$signup->people.')'.($signup->note ? "\n".$signup->note : ''),
            url("/admin/events/{$event->id}/signups"), $addresses, 'event-signup');
    }

    /** The date a sign-up is for, as the event's dates are written. */
    public function date(EventSignup $signup): object
    {
        $event = $signup->event;
        $start = $signup->starts_at->toImmutable()->setTimezone($event->timezone);
        $found = collect($event->occurrences($start, 1))->first();

        return $found && $found->start->equalTo($start) ? $found : (object) ['start' => $start, 'end' => null, 'date' => $start->toDateString()];
    }

    /** The day before, a few at a time as visits come in: no scheduled task is needed on the host. */
    public function remind(): void
    {
        $due = EventSignup::with(['event', 'user'])->whereNull('reminded_at')->where('waiting', false)
            ->whereBetween('starts_at', [now()->utc(), now()->utc()->addDay()])
            ->whereHas('event', fn ($query) => $query->where('published', true))->limit(20)->get();

        foreach ($due as $signup) {
            // Claimed first, so two visits at once do not write twice.
            if (! EventSignup::whereKey($signup->id)->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                continue;
            }

            $event = $signup->event;
            $this->tell($signup, fn () => __('Reminder: “:what”', ['what' => $event->shown('title')]),
                fn () => implode("\n", array_filter([$event->when($this->date($signup)), $event->place, $event->address])), url('/events/'.$event->slug), 'reminder');
        }
    }
}
