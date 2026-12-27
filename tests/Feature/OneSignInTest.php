<?php

use App\Enums\Role;
use Illuminate\Support\Facades\Http;

function ask(string $email, string $role = 'owner')
{
    return test()->withToken('caller')->postJson('/api/sign-in', ['email' => $email, 'role' => $role]);
}

test('nobody gets in from a site that has not been allowed', function () {
    siteNamed('caller');
    ask(person(Role::Owner)->email)->assertForbidden();
});

test('an allowed site gets a pass that signs in once', function () {
    siteNamed('caller')->update(['may_sign_in' => true]);
    $editor = person(Role::Editor);

    $url = ask($editor->email, 'editor')->assertOk()->json('url');
    $path = parse_url($url, PHP_URL_PATH);

    $this->get($path)->assertRedirect('/admin');
    $this->assertAuthenticatedAs($editor);
    auth()->logout();
    $this->get($path)->assertRedirect('/admin/login');
    $this->assertGuest();
});

test('a pass runs out, and switching the site off stops one already made', function () {
    $site = siteNamed('caller');
    $site->update(['may_sign_in' => true]);
    $owner = person(Role::Owner);

    $late = parse_url(ask($owner->email)->json('url'), PHP_URL_PATH);
    $this->travel(2)->minutes();
    $this->get($late)->assertRedirect('/admin/login');

    $stopped = parse_url(ask($owner->email)->json('url'), PHP_URL_PATH);
    $site->update(['may_sign_in' => false]);
    $this->get($stopped)->assertRedirect('/admin/login');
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
