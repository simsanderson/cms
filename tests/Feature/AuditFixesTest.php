<?php

use App\Enums\Role;
use App\Models\Form;
use App\Models\Translation;
use App\Models\User;
use App\Services\Notifier;
use App\Services\OneSignIn;
use App\Services\SelfUpdate;
use App\Support\SiteHosts;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

test('the site answers only to its own address, and ignores a forwarded one', function () {
    config(['app.url' => 'https://site.test']);
    $pattern = '{'.SiteHosts::patterns()[0].'}i';

    expect(preg_match($pattern, 'site.test'))->toBe(1)->and(preg_match($pattern, 'www.site.test'))->toBe(1)
        ->and(preg_match($pattern, 'evil.test'))->toBe(0)->and(preg_match($pattern, 'site.test.evil.test'))->toBe(0);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->withHeaders(['X-Forwarded-Host' => 'evil.test', 'X-Forwarded-For' => '198.51.100.1'])->get('/admin/login')->assertOk();

    expect(request()->getHost())->not->toBe('evil.test')->and(request()->ip())->toBe('203.0.113.9');
});

test('capital letters in an email make no difference', function () {
    $user = User::create(['name' => 'A', 'email' => 'Me@Example.Test', 'password' => 'long-enough-password', 'role' => 'owner']);

    expect($user->fresh()->email)->toBe('me@example.test');
    $this->post('/admin/login', ['email' => 'ME@example.test', 'password' => 'long-enough-password'])->assertRedirect('/admin');
});

test('the only owner cannot stop being one', function () {
    $this->actingAs($owner = person(Role::Owner));
    $change = fn () => $this->put("/admin/users/{$owner->id}", ['name' => $owner->name, 'email' => $owner->email, 'role' => 'admin']);

    $change()->assertSessionHasErrors('role');
    person(Role::Owner);
    $change()->assertSessionHasNoErrors();
});

test('an owner can turn two-step off for someone locked out, and only an owner', function () {
    $locked = person(Role::Editor, twoStep: true);

    $this->actingAs(person(Role::Admin))->post("/admin/users/{$locked->id}/two-step-off")->assertForbidden();
    $this->actingAs(person(Role::Owner))->post("/admin/users/{$locked->id}/two-step-off")->assertSessionHasNoErrors();
    expect($locked->fresh()->hasTwoStepSignIn())->toBeFalse();
});

test('a rule on a tick box tells the person', function () {
    $editor = person(Role::Editor);
    $form = Form::create([
        'name' => 'Ask', 'slug' => 'ask', 'fields' => [['key' => 'call', 'type' => 'checkbox', 'label' => 'Call me', 'required' => false]],
        'notify' => [], 'automations' => ['routes' => [['field' => 'call', 'match' => 'is', 'value' => 'Yes', 'user' => $editor->id]]],
    ]);
    $this->mock(Notifier::class)->shouldReceive('send')->once()->withArgs(fn ($users) => $users->first()->is($editor));

    app(App\Services\FormActions::class)->tell($form, $form->entries()->create(['answers' => [['key' => 'call', 'label' => 'Call me', 'value' => 'Yes']]]));
});

test('a member on a site with no home page sees the site, not an error', function () {
    $this->actingAs(person(Role::Member))->get('/')->assertOk()->assertSee('Nothing has been posted yet.');
});

test('an update never writes the files a host or owner changes', function () {
    foreach (['.htaccess', 'public/.htaccess', 'public/robots.txt', 'public/favicon.ico', 'site.php'] as $name) {
        expect(preg_match(SelfUpdate::SITE_OWNED, $name))->toBe(1, $name);
    }

    expect(preg_match(SelfUpdate::SITE_OWNED, 'public/index.php'))->toBe(0);
});

test('a connected site may answer from its www address, but nowhere else', function () {
    $site = siteNamed('other');
    $user = person(Role::Owner);
    Http::fake(['*' => Http::sequence()->push(['url' => 'https://www.other.test/admin/enter/abc'])->push(['url' => 'https://other.test.evil.test/admin/enter/abc'])]);

    expect(app(OneSignIn::class)->address($site, $user))->toBe('https://www.other.test/admin/enter/abc')
        ->and(app(OneSignIn::class)->address($site, $user))->toBe('https://other.test/admin');
});

test('a translation can be taken out again', function () {
    $this->actingAs(person(Role::Owner));
    App\Services\Languages::add('es');
    Translation::put('es', 'Pages', 'Mal', 'Pages');

    $this->put('/admin/translations/'.sha1('Pages'), ['en' => 'Pages', 'wording' => ['es' => '']])->assertSessionHasNoErrors();

    expect(Translation::where('locale', 'es')->where('key', 'Pages')->exists())->toBeFalse();
});
