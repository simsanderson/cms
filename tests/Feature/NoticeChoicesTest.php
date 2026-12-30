<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Services\Notifier;
use Illuminate\Support\Facades\Mail;

test('each person is written to in their own language, by the ways they left on', function () {
    Mail::fake();
    $english = person(Role::Editor);
    $spanish = person(Role::Editor);
    $quiet = person(Role::Editor);
    $spanish->forceFill(['locale' => 'es'])->save();
    $quiet->forceFill(['notices' => ['form' => ['mail' => false, 'push' => false]]])->save();

    $failed = app(Notifier::class)->send([$english, $spanish, $quiet], fn () => __('Save'), 'x', null, [], 'form');

    expect($failed)->toBe([])->and(app()->getLocale())->toBe('en');
    Mail::assertSent(SiteNotice::class, 2);
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->heading === 'Save' && $mail->hasTo($english->email));
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->heading === __('Save', locale: 'es') && $mail->hasTo($spanish->email));

    // What guards an account is sent whatever was chosen.
    app(Notifier::class)->send([$quiet], 'Account', 'x');
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo($quiet->email));
});

test('a person chooses their language and notices on their profile', function () {
    $user = person(Role::Editor);
    $this->actingAs($user)->get('/admin/profile')->assertInertia(fn ($screen) => $screen->where('notices.0.kind', 'form')->has('notices', 10));

    $this->put('/admin/profile/notices', ['language' => 'es', 'notices' => [['kind' => 'form', 'mail' => false, 'push' => true]]])->assertSessionHasNoErrors();
    expect($user->fresh()->only('locale', 'notices'))->toBe(['locale' => 'es', 'notices' => ['form' => ['mail' => false, 'push' => true]]])
        ->and($user->fresh()->preferredLocale())->toBe('es');

    // Nobody turns a notice on or off that is not theirs to get.
    $this->put('/admin/profile/notices', ['notices' => [['kind' => 'signup', 'mail' => false, 'push' => false]]])
        ->assertSessionHasErrors('notices.0.kind');
});

test('picking a language while signed in keeps it with the account', function () {
    $user = person(Role::Member);
    $this->actingAs($user)->get('/language/es');

    expect($user->fresh()->locale)->toBe('es');
});

test('the account\'s language shows on screen once signed in, over an old choice on the device', function () {
    $user = person(Role::Editor);
    $user->forceFill(['locale' => 'es'])->save();

    $this->withUnencryptedCookie('locale', 'en')->post('/admin/login', ['email' => $user->email, 'password' => 'password'])
        ->assertPlainCookie('locale', 'es');

    // With no choice on the device, the account's counts, read from the session.
    $this->defaultCookies = $this->unencryptedCookies = [];
    app('auth')->forgetGuards();
    $this->get('/admin/profile')->assertSee('<html lang="es"', false);
});
