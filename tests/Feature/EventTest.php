<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Event;
use App\Models\EventSignup;
use App\Services\Events;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => $this->travelTo('2027-03-01 12:00:00'));

function gathering(array $more = []): Event
{
    return Event::create($more + [
        'title' => 'Prayer night', 'slug' => 'prayer', 'starts_at' => '2027-03-03 00:00:00', 'ends_at' => '2027-03-03 01:00:00',
        'timezone' => 'America/New_York', 'published' => true, 'signup' => true,
    ]);
}

function dates(Event $event, int $most = 4): array
{
    return array_map(fn ($one) => $one->start->format('Y-m-d H:i'), $event->occurrences(now(), $most));
}

test('dates repeat by the clock where the event is, through a change of clocks', function () {
    // Tuesday the 2nd at seven in New York; clocks go forward on the 14th.
    expect(dates(gathering(['repeats' => 'weekly', 'skipped' => ['2027-03-09']]), 3))->toBe(['2027-03-02 19:00', '2027-03-16 19:00', '2027-03-23 19:00'])
        ->and(dates(gathering(['slug' => 'b', 'repeats' => 'monthly_weekday', 'repeat_until' => '2027-05-31'])))->toBe(['2027-03-02 19:00', '2027-04-06 19:00', '2027-05-04 19:00'])
        ->and(dates(gathering(['slug' => 'c'])))->toBe(['2027-03-02 19:00']);

    $this->travelTo('2041-01-01');
    expect(dates(Event::where('slug', 'prayer')->sole(), 1))->toBe(['2041-01-01 19:00']);
});

test('the calendar lists what is coming, keeps members’ events to members and drafts to staff', function () {
    gathering(['repeats' => 'weekly']);
    gathering(['slug' => 'past', 'title' => 'Last year', 'starts_at' => '2026-03-01 10:00:00', 'ends_at' => null]);
    gathering(['slug' => 'members', 'title' => 'Members supper', 'audience' => 'members']);
    gathering(['slug' => 'draft', 'title' => 'Not yet', 'published' => false]);

    $this->get('/events')->assertOk()->assertSee('Prayer night')->assertSee('7:00 pm')->assertDontSee('Last year')->assertDontSee('Members supper')->assertDontSee('Not yet');
    $this->get('/events/members')->assertRedirect();
    $this->get('/events/draft')->assertNotFound();
    $this->get('/events/prayer?date=2027-03-09')->assertOk()->assertSee('Tuesday, 9 March 2027');
    $this->get('/events/prayer/calendar?date=2027-03-09')->assertOk()->assertSee('DTSTART:20270310T000000Z', false);
    $this->actingAs(person(Role::Member))->get('/events')->assertSee('Members supper');
});

test('a visitor signs up, is told, is reminded the day before, and can cancel', function () {
    Mail::fake();
    $event = gathering(['capacity' => 3, 'notify_emails' => 'host@example.test']);
    $send = fn (array $more = []) => $this->post('/events/prayer/signup', $more + ['date' => '2027-03-02', 'name' => 'Pat', 'email' => 'pat@example.test', 'people' => 2]);

    $send()->assertRedirect()->assertSessionHas('signed');
    $send(['people' => 1])->assertSessionHas('signed');
    // Full now: they wait, and take no place.
    $send(['email' => 'other@example.test'])->assertSessionHas('signed', 'waiting');
    EventSignup::where('waiting', true)->sole()->delete();
    $send(['email' => 'big@example.test', 'people' => 4])->assertSessionHasErrors('people');
    $send(['email' => 'bot@example.test', 'hp_web' => 'x']);
    $send(['date' => '2027-03-05'])->assertSessionHasErrors('date');
    expect(EventSignup::sole()->people)->toBe(2);
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo('host@example.test'));
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo('pat@example.test'));

    Mail::fake();
    app(Events::class)->remind();
    Mail::assertNothingSent();
    $this->travelTo('2027-03-02 12:00:00');
    app(Events::class)->remind();
    app(Events::class)->remind();
    Mail::assertSentCount(1);

    $token = EventSignup::sole()->token;
    $this->get("/events/signup/$token")->assertOk();
    expect(EventSignup::count())->toBe(1);
    $this->post("/events/signup/$token")->assertRedirect('/events/prayer');
    expect(EventSignup::count())->toBe(0);
});

test('staff write an event in its own zone, and those signed up hear of a change or a cancelling', function () {
    Mail::fake();
    $this->actingAs(person(Role::Owner, twoStep: true));
    $form = ['title' => 'Picnic', 'timezone' => 'America/Chicago', 'start_date' => '2027-03-20', 'start_time' => '12:00', 'audience' => 'all', 'published' => true, 'signup' => true, 'party' => 5];

    $this->post('/admin/events', ['end_time' => '11:00'] + $form)->assertSessionHasErrors('end_time');
    $this->post('/admin/events', $form)->assertSessionHasNoErrors();
    $event = Event::sole();
    expect($event->slug)->toBe('picnic')->and($event->starts_at->toDateTimeString())->toBe('2027-03-20 17:00:00');
    $signup = $event->signups()->create(['name' => 'Pat', 'email' => 'pat@example.test', 'people' => 1, 'starts_at' => $event->starts_at, 'language' => 'en', 'token' => 'abc']);

    $this->put("/admin/events/{$event->id}", ['start_date' => '2027-03-27'] + $form)->assertSessionHasNoErrors();
    expect($signup->fresh()->starts_at->toDateString())->toBe('2027-03-27');
    Mail::assertSent(SiteNotice::class, 1);

    $this->get('/admin/events')->assertInertia(fn ($list) => $list->where('rows.0.cells.coming', '1'));
    $this->get("/admin/events/{$event->id}/signups")->assertInertia(fn ($list) => $list->where('rows.0.cells.name', 'Pat'));
    $this->delete("/admin/events/{$event->id}");
    Mail::assertSent(SiteNotice::class, 2);
    expect(Event::count())->toBe(0)->and(EventSignup::count())->toBe(0);
});
