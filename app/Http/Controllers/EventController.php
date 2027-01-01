<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Event;
use App\Models\EventSignup;
use App\Models\Setting;
use App\Support\Own;
use Carbon\CarbonImmutable;
use App\Services\Events;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** The calendar on the site: what is coming, one event, and signing up or out. */
class EventController extends Controller
{
    use ReadsContent;

    public function index(Request $request, Events $events)
    {
        if ($request->query('view') === 'month') {
            $asked = (string) $request->string('month');
            $month = (preg_match('/^(19|20)\d\d-(0[1-9]|1[0-2])$/', $asked) ? CarbonImmutable::parse($asked.'-01') : CarbonImmutable::now())->startOfMonth();
            $heading = Setting::group('events')['title'] ?? null;

            return view('events.index', ['month' => $month, 'days' => $events->month($request->user(), $month), 'past' => false, 'find' => '', 'from' => null, 'rows' => collect(), 'heading' => filled($heading) ? Own::t($heading) : __('Events')]);
        }

        $past = $request->boolean('past');
        $find = trim((string) $request->string('q')->limit(100, ''));
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->string('from')) ? rescue(fn () => CarbonImmutable::parse((string) $request->string('from')), null, false) : null;
        $rows = $past ? $events->past($request->user()) : $events->upcoming($request->user(), from: $from);

        if ($find !== '') {
            $rows = $rows->filter(fn (object $row) => Str::contains(implode(' ', [$row->event->shown('title'), $row->event->shown('excerpt'), $row->event->place, $row->event->address]), $find, true))->values();
        }

        $heading = Setting::group('events')['title'] ?? null;

        return view('events.index', ['rows' => $rows, 'past' => $past, 'find' => $find, 'from' => $from, 'heading' => filled($heading) ? Own::t($heading) : __('Events')]);
    }

    public function show(Request $request, string $slug)
    {
        $event = Event::with('image')->where('slug', $slug)->firstOrFail();

        if (! $this->mayRead($event)) {
            return $this->refuse($event);
        }

        $dates = $event->occurrences(now(), 8);
        $chosen = collect($dates)->firstWhere('date', (string) $request->query('date')) ?? ($dates[0] ?? null);
        // Once it has begun it is too late to sign up.
        $open = array_values(array_filter($dates, fn (object $one) => $one->start->isFuture()));
        $taken = $event->signup && $event->capacity
            ? $event->signups()->where('waiting', false)->whereIn('starts_at', array_map(fn (object $one) => $one->start->utc(), $open))->get()->groupBy(fn (EventSignup $one) => $one->starts_at->getTimestamp())->map->sum('people')
            : collect();
        $left = fn (object $one) => $event->capacity ? max(0, $event->capacity - ($taken[$one->start->getTimestamp()] ?? 0)) : null;
        $mine = $request->user() ? $event->signups()->where('user_id', $request->user()->id)->where('starts_at', '>', now()->utc())->orderBy('starts_at')->get() : collect();

        return response()->view('events.show', compact('event', 'dates', 'chosen', 'open', 'left', 'mine'))->header('Cache-Control', 'private, no-store');
    }

    public function signup(Request $request, string $slug, Events $events)
    {
        $event = Event::where('slug', $slug)->where('published', true)->where('signup', true)->firstOrFail();

        if (! $this->mayRead($event)) {
            return $this->refuse($event);
        }

        $back = redirect('/events/'.$event->slug)->withFragment('signup');

        // A box people do not see; only a program fills it in. It is told all went well.
        if ($request->filled('hp_web')) {
            return $back->with('signed', true);
        }

        $user = $request->user();
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'name' => [$user ? 'nullable' : 'required', 'string', 'max:150'],
            'email' => [$user ? 'nullable' : 'required', 'email', 'max:255'],
            'people' => ['required', 'integer', 'min:1', 'max:'.$event->party],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $one = collect($event->occurrences(now(), 8))->first(fn (object $one) => $one->date === $data['date'] && $one->start->isFuture());

        if (! $one) {
            return $back->withErrors(['date' => __('That date is no longer open.')])->withInput();
        }

        $email = mb_strtolower($user?->email ?? $data['email']);

        return Cache::lock('event:'.$event->id, 30)->block(10, function () use ($event, $one, $email, $user, $data, $back, $events) {
            // Anyone already waiting who now fits goes first.
            $events->moveUp($event);

            $signup = $event->signups()->where('email', $email)->where('starts_at', $one->start->utc())->first();

            // Asked again, they are only sent their confirmation again: no one else can change it.
            if (! $signup) {
                // More than the whole event holds can never be let in.
                if ($event->capacity && $data['people'] > $event->capacity) {
                    return $back->withErrors(['people' => __('There is not room for that many on this date.')])->withInput();
                }

                $signup = $event->signups()->create([
                    'user_id' => $user?->id, 'name' => $user?->name ?? $data['name'], 'email' => $email, 'people' => $data['people'],
                    'note' => $data['note'] ?? null, 'starts_at' => $one->start->utc(), 'language' => app()->getLocale(), 'token' => Str::random(40),
                    'waiting' => $event->capacity && $events->taken($event, $one->start->utc()) + $data['people'] > $event->capacity,
                    // Too close for a reminder to add anything.
                    'reminded_at' => $one->start->lessThan(now()->addDay()) ? now() : null,
                ]);
                $events->tellStaff($signup);
            }

            // Sending the form again and again must not fill someone's inbox.
            RateLimiter::attempt('event-mail:'.sha1($event->id.$email), 3, fn () => $events->confirm($signup), 3600);

            return $back->with('signed', $signup->waiting ? 'waiting' : true);
        });
    }

    /** Asked first, on a page of its own: a mail reader opening links must not cancel anything. */
    public function leaving(string $token, Events $events)
    {
        $signup = EventSignup::with('event')->where('token', $token)->firstOrFail();

        return response()->view('confirm-action', [
            'heading' => __('Cancel your sign-up'),
            'lines' => [$signup->event->shown('title'), $signup->event->when($events->date($signup))],
            'action' => url('/events/signup/'.$token), 'button' => __('I will not be coming'),
        ])->header('Referrer-Policy', 'no-referrer');
    }

    public function leave(string $token, Events $events)
    {
        $signup = EventSignup::with('event')->where('token', $token)->firstOrFail();
        $slug = $signup->event->slug;
        $signup->delete();
        $events->moveUp($signup->event);

        return redirect('/events/'.$slug)->with('left', true);
    }

    /** One date as a file a calendar program takes in. */
    public function calendar(Request $request, string $slug)
    {
        $event = Event::where('slug', $slug)->firstOrFail();

        if (! $this->mayRead($event)) {
            return $this->refuse($event);
        }

        $dates = $event->occurrences(now(), 8);
        $one = collect($dates)->firstWhere('date', (string) $request->query('date')) ?? ($dates[0] ?? null);
        abort_unless($one, 404);

        $text = fn (?string $words) => str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', ''], (string) $words);
        $at = fn (\Carbon\CarbonImmutable $when) => $when->utc()->format('Ymd\THis\Z');
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//CMS//Events//EN', 'BEGIN:VEVENT',
            'UID:event-'.$event->id.'-'.$one->date.'@'.parse_url(url('/'), PHP_URL_HOST),
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            ...($event->all_day
                ? ['DTSTART;VALUE=DATE:'.$one->start->format('Ymd'), 'DTEND;VALUE=DATE:'.($one->end ?? $one->start)->addDay()->format('Ymd')]
                : ['DTSTART:'.$at($one->start), 'DTEND:'.$at($one->end ?? $one->start->addHour())]),
            'SUMMARY:'.$text($event->shown('title')),
            'LOCATION:'.$text(implode(', ', array_filter([$event->place, $event->address]))),
            'URL:'.url('/events/'.$event->slug),
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return response(implode("\r\n", $lines)."\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$event->slug.'.ics"']);
    }
}
