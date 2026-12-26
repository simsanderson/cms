<?php

use App\Enums\Role;
use App\Models\Circle;
use App\Models\RemoteCall;
use App\Services\SiteConnector;
use Illuminate\Support\Facades\Http;

test('a call to another site says who is acting', function () {
    Http::fake();
    $this->actingAs($owner = person(Role::Owner));

    app(SiteConnector::class)->check(siteNamed('other'));

    Http::assertSent(fn ($request) => rawurldecode($request->header('X-Cms-Actor')[0]) === "{$owner->name} <{$owner->email}>");
});

test('a call from a connected site is logged with who it was for', function () {
    siteNamed('caller');

    $this->withToken('caller')->withHeader('X-Cms-Actor', rawurlencode('Pat <pat@example.test>'))->getJson('/api/site')->assertOk();

    expect(RemoteCall::sole()->only('site_name', 'actor', 'path', 'status'))
        ->toBe(['site_name' => 'caller', 'actor' => 'Pat <pat@example.test>', 'path' => 'api/site', 'status' => 200]);

    $this->actingAs(person(Role::Owner, twoStep: true))->get('/admin/activity')->assertOk()->assertSee('Pat');
});

test('the owner grants an admin a circle, and can take it back', function () {
    $circle = Circle::create(['name' => 'Ministry']);
    siteNamed('inside')->circles()->attach($circle);
    siteNamed('outside');
    $admin = person(Role::Admin);
    $this->actingAs(person(Role::Owner, twoStep: true));

    $this->post("/admin/users/{$admin->id}/site-access", ['circles' => [$circle->id]])->assertSessionHasNoErrors();
    expect($admin->reachableSites()->pluck('name')->all())->toBe(['inside']);

    $this->post("/admin/users/{$admin->id}/site-access", ['all_sites' => true]);
    expect($admin->reachableSites()->count())->toBe(2);

    $this->post("/admin/users/{$admin->id}/site-access", []);
    expect($admin->reachableSites()->count())->toBe(0);
});

test('the switcher lists only sites the person reaches', function () {
    siteNamed('reachable');

    $this->actingAs(person(Role::Owner, twoStep: true))->get('/admin')->assertInertia(fn ($page) => $page->has('sites', 1));
    $this->actingAs(person(Role::Admin, twoStep: true))->get('/admin')->assertInertia(fn ($page) => $page->has('sites', 0));
});
