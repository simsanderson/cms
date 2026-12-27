<?php

use App\Enums\Role;
use App\Services\OneSignIn;
use Illuminate\Support\Facades\Http;

function ask(string $email, string $role = 'owner')
{
    return test()->withToken('caller')->postJson('/api/sign-in', ['email' => $email, 'role' => $role, 'id' => 7]);
}

test('nobody gets in from a site that has not been allowed', function () {
    siteNamed('caller');
    ask(person(Role::Owner)->email)->assertForbidden();
});

test('an allowed site gets a pass, and the first time the password proves the account', function () {
    siteNamed('caller')->update(['may_sign_in' => true]);
    $editor = person(Role::Editor);
    $editor->update(['password' => 'test-only-password']);

    $path = parse_url(ask($editor->email, 'editor')->assertOk()->json('url'), PHP_URL_PATH);

    // Following the link signs nobody in.
    $this->get($path)->assertOk()->assertSee('Continue');
    $this->assertGuest();
    $this->post($path)->assertRedirect('/admin/login');
    $this->assertGuest();
    $this->post('/admin/login', ['email' => $editor->email, 'password' => 'test-only-password']);
    $this->assertAuthenticatedAs($editor);
    auth()->logout();

    // Linked now, so the next pass goes straight in, once.
    $next = parse_url(ask($editor->email, 'editor')->json('url'), PHP_URL_PATH);
    $this->post($next)->assertRedirect('/admin');
    $this->assertAuthenticatedAs($editor);
    auth()->logout();
    $this->post($next)->assertRedirect('/admin/login');
    $this->assertGuest();
});

test('another account on the other site does not inherit the link', function () {
    siteNamed('caller')->update(['may_sign_in' => true]);
    $editor = person(Role::Editor);
    app(OneSignIn::class)->link(App\Models\ConnectedSite::sole()->id, 99, $editor->id);

    $this->post(parse_url(ask($editor->email, 'editor')->json('url'), PHP_URL_PATH))->assertRedirect('/admin/login');
    $this->assertGuest();
});

test('a pass runs out, and switching the site off stops one already made', function () {
    $site = siteNamed('caller');
    $site->update(['may_sign_in' => true]);
    $owner = person(Role::Owner);

    $late = parse_url(ask($owner->email)->json('url'), PHP_URL_PATH);
    $this->travel(2)->minutes();
    $this->post($late)->assertRedirect('/admin/login');

    $stopped = parse_url(ask($owner->email)->json('url'), PHP_URL_PATH);
    $site->update(['may_sign_in' => false]);
    $this->post($stopped)->assertRedirect('/admin/login');
    $this->assertGuest();
});

test('a pass never reaches a higher role, a member, or an unknown person', function () {
    siteNamed('caller')->update(['may_sign_in' => true]);

    ask(person(Role::Owner)->email, 'admin')->assertForbidden();
    ask(person(Role::Member)->email)->assertForbidden();
    ask('nobody@example.test')->assertForbidden();
});

test('opening a site sends you to its pass, or to its own sign-in', function () {
    $site = siteNamed('other');
    $this->actingAs(person(Role::Owner, twoStep: true));

    Http::fake(['*' => Http::sequence()
        ->push(['url' => $site->url.'/admin/enter/abc'])
        ->push(['url' => 'https://elsewhere.example/x'])
        ->push([], 403)]);

    $this->get("/admin/connected-sites/{$site->id}/open")->assertRedirect($site->url.'/admin/enter/abc');
    $this->get("/admin/connected-sites/{$site->id}/open")->assertRedirect($site->url.'/admin');
    $this->get("/admin/connected-sites/{$site->id}/open")->assertRedirect($site->url.'/admin');
});

test('only the owner can allow a site, from its edit box', function () {
    $site = siteNamed('other');

    $this->actingAs(person(Role::Admin, twoStep: true))->put("/admin/connected-sites/{$site->id}", ['name' => 'other', 'may_sign_in' => true])->assertForbidden();
    expect($site->fresh()->may_sign_in)->toBeFalse();

    $this->actingAs(person(Role::Owner, twoStep: true))->put("/admin/connected-sites/{$site->id}", ['name' => 'other', 'may_sign_in' => true])->assertSessionHasNoErrors();
    expect($site->fresh()->may_sign_in)->toBeTrue();
});
