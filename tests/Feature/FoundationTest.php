<?php

use App\Enums\Role;
use App\Models\Circle;
use App\Models\ConnectedSite;
use App\Models\Setting;
use App\Models\SiteGrant;
use App\Models\User;
use App\Services\SiteConnector;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Inertia;

function person(Role $role, bool $twoStep = false): User
{
    $user = User::factory()->create(['role' => $role]);
    if ($twoStep) {
        $user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();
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

    $this->actingAs(person(Role::Editor))->get('/admin/users')->assertForbidden();
    $this->actingAs(person(Role::Admin))->get('/admin/users')->assertOk();
    $this->put("/admin/users/{$owner->id}", ['name' => 'Taken', 'email' => 'x@example.test', 'role' => 'admin'])->assertForbidden();
    $this->delete("/admin/users/{$owner->id}")->assertForbidden();
    $this->post('/admin/users', ['name' => 'N', 'email' => 'n@example.test', 'password' => 'long-enough-password', 'role' => 'owner'])
        ->assertSessionHasErrors('role');
});

test('people, groups and levels can be added, changed and removed', function () {
    $this->actingAs(person(Role::Owner));

    $this->post('/admin/member-levels', ['name' => 'Student', 'rank' => 2])->assertSessionHasNoErrors();
    $this->post('/admin/users', ['name' => 'Pat', 'email' => 'pat@example.test', 'password' => 'long-enough-password', 'role' => 'member'])->assertSessionHasNoErrors();
    $pat = User::where('email', 'pat@example.test')->sole();
    $old = $pat->password;
    $this->put("/admin/users/{$pat->id}", ['name' => 'Pat B', 'email' => 'pat@example.test', 'password' => '', 'role' => 'editor'])->assertSessionHasNoErrors();
    expect($pat->refresh()->password)->toBe($old)->and($pat->role)->toBe(Role::Editor)->and(Hash::check('long-enough-password', $old))->toBeTrue();

    $this->post('/admin/groups', ['name' => 'Choir', 'users' => [$pat->id]])->assertSessionHasNoErrors();
    expect($pat->groups()->pluck('name')->all())->toBe(['Choir']);

    $this->delete("/admin/users/{$pat->id}")->assertRedirect();
    expect(User::find($pat->id))->toBeNull();
});

test('cross-site screens need two-step sign-in', function () {
    $this->actingAs(person(Role::Owner))->get('/admin/connected-sites')->assertForbidden();
    $this->actingAs(person(Role::Owner, twoStep: true))->get('/admin/connected-sites')->assertOk();
});

test('every admin screen renders for the owner', function () {
    siteNamed('alpha')->circles()->attach(Circle::create(['name' => 'Ministry']));
    $this->actingAs(person(Role::Owner, twoStep: true));

    foreach (['', 'users', 'groups', 'member-levels', 'circles', 'connected-sites', 'activity', 'profile', 'pages', 'pages/create', 'posts', 'posts/create', 'media', 'menus', 'forms', 'forms/create', 'announcements', 'translations', 'settings'] as $path) {
        $this->get('/admin/'.$path)->assertOk();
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
    $this->get($link[0])->assertOk()->assertInertia(fn (Inertia $page) => $page->component('auth/reset-password')->where('email', 'owner@example.test'));
    $this->get('/admin/forgot-password')->assertOk();
});

test('signing in works, and two-step asks for its code', function () {
    $user = person(Role::Admin);
    $user->update(['password' => 'long-enough-password']);

    $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong-password-here'])->assertSessionHasErrors('email');
    $this->post('/admin/login', ['email' => $user->email, 'password' => 'long-enough-password'])->assertRedirect('/admin');
    $this->assertAuthenticatedAs($user);

    $this->post('/admin/logout');
    $second = person(Role::Admin, twoStep: true);
    $second->update(['password' => 'long-enough-password']);

    $this->post('/admin/login', ['email' => $second->email, 'password' => 'long-enough-password'])->assertRedirect('/admin/two-factor-challenge');
    $this->assertGuest();
});

test('only the owner can set up mail, and the saved password stays encrypted', function () {
    $mail = ['host' => 'smtp.example.test', 'port' => 465, 'password' => 'not-a-real-secret', 'from_address' => 'a@example.test', 'from_name' => 'CMS'];

    $this->actingAs(person(Role::Admin))->get('/admin/settings')->assertInertia(fn (Inertia $page) => $page->where('mail', null));
    $this->post('/admin/settings/mail', $mail)->assertForbidden();
    $this->actingAs(person(Role::Owner))->post('/admin/settings/mail', $mail)->assertSessionHasNoErrors();

    expect(Setting::find('mail')->value)->not->toContain('not-a-real-secret')
        ->and(Setting::group('mail')['password'])->toBe('not-a-real-secret')
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtps');
});

function menuLabels($test): array
{
    $menu = $test->get('/admin')->viewData('page')['props']['menu'];

    return collect($menu)->flatMap(fn ($group) => [$group['label'], ...array_column($group['items'], 'label')])->filter()->values()->all();
}

test('the menu says why connected sites are hidden until two-step sign-in is on', function () {
    $this->actingAs(person(Role::Owner));
    expect(menuLabels($this))->toContain('Turn on two-step sign-in');

    $this->actingAs(person(Role::Owner, twoStep: true));
    expect(menuLabels($this))->not->toContain('Turn on two-step sign-in');
});

test('the menu runs from daily work down to settings', function () {
    $this->actingAs(person(Role::Owner, twoStep: true));

    expect(menuLabels($this))->toBe(['Dashboard', 'Money', 'Companion', 'Content', 'Pages', 'Posts', 'Comments', 'Events', 'Sermons', 'Blogs', 'Media', 'Sections', 'Bylines', 'Trash', 'Reaching people', 'Forms', 'Appointments', 'Announcements', 'Newsletters', 'Ads', 'Store', 'Orders', 'Products', 'Discount codes', 'Gift cards', 'Reviews', 'Learning', 'Applications', 'Grading', 'Questions', 'Enrollments', 'Courses', 'Programs', 'Video library', 'Certificates', 'Payment plans', 'Library subscriptions', 'People', 'Users', 'Groups', 'Member levels', 'Site', 'Menus', 'Broken links', 'Translations', 'Connected sites', 'Connected sites', 'Circles', 'Activity', 'AI changes', 'Settings']);
});
