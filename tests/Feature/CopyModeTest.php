<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Setting;
use Illuminate\Support\Facades\Mail;

function emailed(): array
{
    return collect(app('mailer')->getSymfonyTransport()->messages())
        ->flatMap(fn ($sent) => collect($sent->getEnvelope()->getRecipients())->map->getAddress())->all();
}

test('a copy being worked on emails staff and nobody else', function () {
    $owner = person(Role::Owner);
    $member = person(Role::Member);
    $write = function () use ($owner, $member) {
        Mail::to($member->email)->send(new SiteNotice('Hello', 'There'));
        Mail::to($owner->email)->cc($member->email)->send(new SiteNotice('Hello', 'There'));
        Mail::to('stranger@example.org')->send(new SiteNotice('Hello', 'There'));
    };

    $this->actingAs($owner)->post('/admin/settings/copy', ['on' => true])->assertSessionHasNoErrors();
    $write();
    expect(emailed())->toBe([$owner->email]);

    // Opened again, it writes to members as usual.
    Setting::saveGroup('copy', ['on' => false]);
    app('mailer')->getSymfonyTransport()->flush();
    $write();
    expect(emailed())->toContain($member->email, 'stranger@example.org');
});

test('a copy is hidden from search engines, and only the owner switches it', function () {
    expect($this->get('/blog')->headers->get('X-Robots-Tag'))->toBeNull();
    $this->actingAs(person(Role::Admin))->post('/admin/settings/copy', ['on' => true])->assertForbidden();
    $this->actingAs(person(Role::Owner))->post('/admin/settings/copy', ['on' => true]);
    auth()->logout();

    expect($this->get('/blog')->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
});
