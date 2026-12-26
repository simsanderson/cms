<?php

use App\Enums\Role;
use App\Filament\Resources\ConnectedSiteResource;
use App\Filament\Resources\UserResource;
use App\Models\Circle;
use App\Filament\Pages\Settings;
use App\Models\ConnectedSite;
use App\Models\Setting;
use App\Models\SiteGrant;
use App\Models\User;
use App\Services\SiteConnector;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

function person(Role $role, bool $twoStep = false): User
{
    $user = User::factory()->create(['role' => $role]);
    if ($twoStep) {
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    }

    return $user;
}

function siteNamed(string $name): ConnectedSite
{
    return ConnectedSite::create([
        'name' => $name, 'url' => "https://$name.test",
        'outbound_token' => Str::random(64), 'inbound_token_hash' => SiteConnector::hash($name),
    ]);
}

test('members cannot open the admin, staff can', function () {
    $this->actingAs(person(Role::Member))->get('/admin')->assertForbidden();
    $this->actingAs(person(Role::Editor))->get('/admin')->assertOk();
});

test('editors cannot manage users and admins cannot touch an owner', function () {
    $owner = person(Role::Owner);

    $this->actingAs(person(Role::Editor))->get(UserResource::getUrl())->assertForbidden();
    $this->actingAs(person(Role::Admin))->get(UserResource::getUrl())->assertOk();
    expect(UserResource::canEdit($owner))->toBeFalse()->and(UserResource::canDelete($owner))->toBeFalse();
});

test('cross-site screens need two-step sign-in', function () {
    $this->actingAs(person(Role::Owner))->get(ConnectedSiteResource::getUrl())->assertForbidden();
    $this->actingAs(person(Role::Owner, twoStep: true))->get(ConnectedSiteResource::getUrl())->assertOk();
});

test('every admin screen renders for the owner', function () {
    siteNamed('alpha')->circles()->attach(Circle::create(['name' => 'Ministry']));
    $this->actingAs(person(Role::Owner, twoStep: true));

    foreach (['/admin', '/admin/users', '/admin/groups', '/admin/member-levels', '/admin/circles', '/admin/connected-sites', '/admin/profile'] as $path) {
        $this->get($path)->assertOk();
    }
});

test('a connection code works once and only before it expires', function () {
    $connector = app(SiteConnector::class);
    $body = fn (string $code) => ['code' => $code, 'name' => 'Other', 'url' => 'https://other.test', 'token' => Str::random(64)];

    $code = $connector->issueCode();
    $token = $this->postJson('/api/connect', $body($code))->assertOk()->json('token');
    $this->postJson('/api/connect', $body($code))->assertForbidden();

    $this->getJson('/api/site')->assertUnauthorized();
    $this->withToken($token)->getJson('/api/site')->assertOk();

    $late = $connector->issueCode();
    $this->travel(SiteConnector::CODE_MINUTES + 1)->minutes();
    $this->postJson('/api/connect', $body($late))->assertForbidden();
});

test('connecting stores the other site with its token encrypted', function () {
    Http::fake(['https://other.test/api/connect' => Http::response(['name' => 'Other', 'token' => str_repeat('a', 64)])]);

    $site = app(SiteConnector::class)->connect('https://other.test/', 'ABC');

    expect($site->url)->toBe('https://other.test')
        ->and($site->outbound_token)->toBe(str_repeat('a', 64))
        ->and($site->getRawOriginal('outbound_token'))->not->toContain('aaaa');
});

test('a person reaches only the sites in their circle', function () {
    $ministry = Circle::create(['name' => 'Ministry']);
    $inside = siteNamed('inside');
    $inside->circles()->attach($ministry);
    siteNamed('outside');

    $admin = person(Role::Admin);
    expect($admin->reachableSites()->count())->toBe(0);

    SiteGrant::create(['user_id' => $admin->id, 'circle_id' => $ministry->id]);
    expect($admin->reachableSites()->pluck('name')->all())->toBe(['inside']);
    expect(person(Role::Owner)->reachableSites()->count())->toBe(2);
});

test('a new owner gets a link to set their own password', function () {
    Artisan::call('cms:owner', ['--name' => 'New Owner', '--email' => 'owner@example.test']);
    preg_match('~https?://\S+~', Artisan::output(), $link);

    expect(User::sole()->role)->toBe(Role::Owner);
    $this->get($link[0])->assertOk();
    $this->get('/admin/password-reset/request')->assertOk();
});

test('only the owner can set up mail, and the saved password stays encrypted', function () {
    $this->actingAs(person(Role::Admin))->get(Settings::getUrl())->assertOk()->assertDontSee('SMTP server');
    Livewire::test(Settings::class)->call('saveMail')->assertForbidden();
    $this->actingAs(person(Role::Owner))->get(Settings::getUrl())->assertOk()->assertSee('SMTP server');

    Livewire::test(Settings::class)
        ->fillForm(['host' => 'smtp.example.test', 'port' => 465, 'password' => 'not-a-real-secret', 'from_address' => 'a@example.test', 'from_name' => 'CMS'], 'mailForm')
        ->call('saveMail')->assertHasNoFormErrors();

    expect(Setting::find('mail')->value)->not->toContain('not-a-real-secret')
        ->and(Setting::group('mail')['password'])->toBe('not-a-real-secret')
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtps');
});

test('the menu says why connected sites are hidden until two-step sign-in is on', function () {
    $this->actingAs(person(Role::Owner))->get('/admin')->assertSee('Turn on two-step sign-in');
    $this->actingAs(person(Role::Owner, twoStep: true))->get('/admin')->assertDontSee('Turn on two-step sign-in');
});

test('the menu runs from daily work down to settings', function () {
    $this->actingAs(person(Role::Owner, twoStep: true))->get('/admin')
        ->assertSeeInOrder(['Dashboard', 'Content', 'Pages', 'Posts', 'Media', 'People', 'Users', 'Groups', 'Member Levels', 'Connected sites', 'Connected Sites', 'Circles', 'Settings']);
});
