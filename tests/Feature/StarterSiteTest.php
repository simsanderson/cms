<?php

use App\Models\Course;
use App\Models\Event;
use App\Models\Form;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Product;
use App\Models\Sermon;
use App\Models\User;
use App\Services\StarterSite;
use App\Services\Theme;

it('fills an empty site so every link it makes leads somewhere', function (string $key) {
    $owner = User::factory()->create(['role' => 'owner']);
    $this->actingAs($owner)->post('/admin/settings/starter', ['starter' => $key])->assertSessionHasNoErrors();

    expect(Theme::name())->toBe($key)->and(Page::where('is_home', true)->value('slug'))->toBe('home')
        ->and(MenuItem::where('location', 'header')->count())->toBeGreaterThan(2)->and(Form::count())->toBeGreaterThan(0);

    $links = [];

    foreach (['/', ...Page::pluck('slug')->map(fn ($slug) => "/$slug")] as $address) {
        $html = $this->get($address)->assertOk()->getContent();
        preg_match_all('~href="(?:'.preg_quote(url('/'), '~').')?(/[a-z][^"?#]*)"~', $html, $found);
        $links = [...$links, ...$found[1]];
    }

    foreach (array_unique($links) as $link) {
        if (! preg_match('~^/(build|admin|icons|app-|language|uploads)~', $link)) {
            expect($this->get($link)->status())->toBeLessThan(400, "$key: $link");
        }
    }
})->with(fn () => ['church', 'recovery', 'nonprofit', 'store', 'school']);

it('adds only drafts to a site that already has something', function () {
    $owner = User::factory()->create(['role' => 'owner']);
    $mine = Page::create(['title' => 'About us', 'slug' => 'about-us', 'body' => 'Mine', 'published' => true, 'is_home' => true, 'audience' => 'all']);

    StarterSite::apply('church', $owner);
    StarterSite::apply('church', $owner);

    expect(Page::where('published', true)->count())->toBe(1)->and(Page::where('is_home', true)->value('id'))->toBe($mine->id)
        ->and($mine->refresh()->body)->toBe('Mine')->and(Page::where('slug', 'home')->count())->toBe(1)
        ->and(MenuItem::count() + Sermon::count() + Event::count() + Product::count() + Course::count())->toBe(0);
});

it('is for the owner', function (string $role) {
    $this->actingAs(User::factory()->create(['role' => $role]))->post('/admin/settings/starter', ['starter' => 'church'])->assertForbidden();
})->with(['editor', 'admin']);
