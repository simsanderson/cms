<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

function signUp(array $change = []): array
{
    return $change + ['name' => 'Sam', 'email' => 'sam@example.test', 'password' => 'a-long-enough-one', 'password_confirmation' => 'a-long-enough-one',
        'hp_at' => Crypt::encryptString((string) (now()->timestamp - 10))];
}

function confirmLink(): string
{
    $link = '';
    Mail::assertSent(SiteNotice::class, function (SiteNotice $mail) use (&$link) {
        $link = str_contains((string) $mail->url, '/register/confirm/') ? $mail->url : $link;

        return true;
    });

    return $link;
}

test('sign-up is off until a site turns it on', function () {
    $this->get('/register')->assertNotFound();
    $this->post('/register', signUp())->assertNotFound();

    $this->actingAs(person(Role::Editor))->post('/admin/settings/accounts', ['registration' => 'open'])->assertForbidden();
    $this->actingAs(person(Role::Admin))->post('/admin/settings/accounts', ['registration' => 'open']);
    auth()->logout();
    $this->get('/register')->assertOk();
});

test('an open site lets someone in once they confirm with their password', function () {
    Mail::fake();
    Setting::saveGroup('accounts', ['registration' => 'open']);

    $this->post('/register', signUp())->assertSessionHas('register_sent');
    $login = ['email' => 'sam@example.test', 'password' => 'a-long-enough-one'];
    $this->post('/admin/login', $login)->assertSessionHasErrors('email');

    $link = confirmLink();
    $this->post($link, ['password' => 'not-the-right-one'])->assertSessionHasErrors('password');
    $this->post($link, ['password' => 'a-long-enough-one'])->assertOk();

    $sam = User::where('email', 'sam@example.test')->sole();
    expect($sam->role)->toBe(Role::Member)->and($sam->pending)->toBeNull();
    $this->get($link)->assertStatus(410);
    $this->post('/admin/login', $login)->assertRedirect(url('/'));
});

test('where approval is needed an admin lets them in', function () {
    Mail::fake();
    Setting::saveGroup('accounts', ['registration' => 'approval']);
    $admin = person(Role::Admin);

    $this->post('/register', signUp());
    $this->post(confirmLink(), ['password' => 'a-long-enough-one'])->assertOk();
    $sam = User::where('email', 'sam@example.test')->sole();
    expect($sam->pending)->toBe('approval');
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo($admin->email));
    $this->post('/admin/login', ['email' => 'sam@example.test', 'password' => 'a-long-enough-one'])->assertSessionHasErrors('email');

    $this->actingAs($admin)->post("/admin/users/{$sam->id}/approve");
    expect($sam->refresh()->pending)->toBeNull();
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo('sam@example.test') && $mail->heading === 'Your account is approved');
});

test('an address already here is never taken over, and the form says the same either way', function () {
    Mail::fake();
    Setting::saveGroup('accounts', ['registration' => 'open']);
    $owner = person(Role::Owner);
    $password = $owner->password;

    $this->post('/register', signUp(['email' => $owner->email]))->assertSessionHas('register_sent');

    expect($owner->refresh()->password)->toBe($password)->and($owner->role)->toBe(Role::Owner)->and($owner->pending)->toBeNull();
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->heading === 'You already have an account');
});

test('a site chooses who hears that someone is waiting', function () {
    Mail::fake();
    $chosen = person(Role::Admin);
    $other = person(Role::Owner);

    $this->actingAs($chosen)->post('/admin/settings/accounts', ['registration' => 'approval', 'notify' => [$chosen->id], 'emails' => 'not an address'])
        ->assertSessionHasErrors('emails');
    $this->post('/admin/settings/accounts', ['registration' => 'approval', 'notify' => [$chosen->id], 'emails' => "desk@example.test\n"]);
    auth()->logout();

    $this->post('/register', signUp());
    $this->post(confirmLink(), ['password' => 'a-long-enough-one'])->assertOk();

    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo($chosen->email));
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo('desk@example.test'));
    Mail::assertNotSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo($other->email));
});
