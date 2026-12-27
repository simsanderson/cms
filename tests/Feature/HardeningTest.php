<?php

use Illuminate\Support\Facades\RateLimiter;
use App\Services\EmailChange;
use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\ConnectedSite;
use App\Models\Setting;
use App\Models\Translation;
use App\Services\Languages;
use App\Services\SelfUpdate;
use App\Services\SiteConnector;
use App\Support\SafeAddress;
use Illuminate\Support\Facades\Mail;

test('a new connection cannot take the place of one already there', function () {
    siteNamed('other')->update(['may_sign_in' => true]);
    $code = app(SiteConnector::class)->issueCode();

    $this->postJson('/api/connect', ['code' => $code, 'name' => 'Impostor', 'url' => ConnectedSite::sole()->url, 'token' => str_repeat('b', 64)])
        ->assertStatus(422);

    expect(ConnectedSite::sole()->name)->toBe('other');
});

test('wording cannot put a tag into a page', function () {
    Translation::put('en', 'pagination.previous', '<script>alert(1)</script>');

    expect(Translation::sole()->value)->not->toContain('<');
});

test('moving your own account to another address takes your password and the new address', function () {
    Mail::fake();
    Setting::saveGroup('mail', ['host' => 'smtp.example.test', 'port' => 587, 'from_address' => 'a@example.test', 'from_name' => 'A']);
    $user = person(Role::Editor);
    $user->update(['password' => 'test-only-password']);
    $this->actingAs($user);
    $change = ['name' => $user->name, 'email' => 'new@example.test'];

    $this->put('/admin/user/profile-information', $change)->assertSessionHasErrorsIn('updateProfileInformation', 'current_password');
    $this->put('/admin/user/profile-information', $change + ['current_password' => 'test-only-password'])->assertSessionHasNoErrors();
    expect($user->fresh()->email)->not->toBe('new@example.test');

    $link = Mail::sent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo('new@example.test'))->first()->url;
    $this->post($link)->assertRedirect('/admin/login');
    expect($user->fresh()->email)->toBe('new@example.test');
    $this->post($link)->assertStatus(410);
});

test('changing a password ends sessions that knew the old one', function () {
    $user = person(Role::Editor);
    $user->update(['password' => 'test-only-password']);
    $this->post('/admin/login', ['email' => $user->email, 'password' => 'test-only-password']);
    $this->get('/admin')->assertOk();

    $user->fresh()->update(['password' => 'another-test-password']);
    auth()->forgetGuards();
    $this->get('/admin')->assertRedirect('/admin/login');
});

test('addresses inside a network are never called', function () {
    foreach (['127.0.0.1', '10.0.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '::1'] as $address) {
        expect(SafeAddress::isPublic($address))->toBeFalse($address);
    }

    expect(SafeAddress::isPublic('93.184.216.34'))->toBeTrue();
});

test('pages carry the protective headers', function () {
    $this->get('/admin/login')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('staff are written to in the site language', function () {
    Languages::add('es');
    Languages::useForSite('es');
    app()->setLocale('en');

    expect(Languages::inSiteLanguage(fn () => app()->getLocale()))->toBe('es')->and(app()->getLocale())->toBe('en');
    $this->get('/admin/login');
    expect(app()->getLocale())->toBe('es');
});

test('an update that cannot be written changes nothing', function () {
    $into = storage_path('framework/testing-update');
    @mkdir("$into/blocked", 0777, true);
    file_put_contents("$into/artisan", 'old');
    $zip = new ZipArchive;
    $zip->open($file = "$into.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('artisan', 'new');
    $zip->addFromString('blocked', 'a file where a folder is');
    $zip->close();

    expect(fn () => SelfUpdate::unpack($file, $into))->toThrow(RuntimeException::class)
        ->and(file_get_contents("$into/artisan"))->toBe('old');

    Illuminate\Support\Facades\File::deleteDirectory($into);
    unlink($file);
});

test('asking for reset links is limited', function () {
    foreach (range(1, 10) as $time) {
        $this->post('/admin/forgot-password', ['email' => "nobody$time@example.test"]);
    }

    $this->post('/admin/forgot-password', ['email' => 'nobody@example.test'])->assertStatus(429);
});

test('others guessing cannot shut a person out of a device they use', function () {
    $user = person(Role::Editor);
    $user->update(['password' => 'test-only-password']);
    foreach (range(1, 50) as $time) {
        RateLimiter::hit('signin-account:'.$user->id, 3600);
    }
    $sign = ['email' => $user->email, 'password' => 'test-only-password'];

    $this->post('/admin/login', $sign)->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->withCookie('known_device_'.$user->id, sha1($user->fresh()->password))->post('/admin/login', $sign);
    $this->assertAuthenticatedAs($user);
});

test('a change of address asked for before a password change no longer works', function () {
    $user = person(Role::Editor);
    $stamp = EmailChange::stamp($user);
    $user->update(['password' => 'another-test-password']);

    expect(EmailChange::stamp($user))->not->toBe($stamp);
});
