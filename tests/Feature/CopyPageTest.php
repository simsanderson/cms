<?php

use App\Enums\Role;
use App\Models\Page;
use App\Services\OldAddress;

test('a page can be copied as a draft', function () {
    $this->actingAs(person(Role::Editor));
    $page = Page::create(['title' => 'March', 'slug' => 'march', 'body' => '<p>Hi</p>', 'published' => true, 'is_home' => true]);
    $this->post("/admin/pages/{$page->id}/copy")->assertRedirect();
    $copy = Page::where('slug', 'march-copy')->firstOrFail();
    expect($copy->published)->toBeFalse()->and((bool) $copy->is_home)->toBeFalse()->and($copy->body)->toBe('<p>Hi</p>');
});

test('a published page whose address changes is still found at the old one', function () {
    $this->actingAs(person(Role::Editor));
    $page = Page::create(['title' => 'Help', 'slug' => 'help', 'body' => '<p>Hi</p>', 'published' => true]);
    $send = fn (string $slug) => $this->put("/admin/pages/{$page->id}", ['title' => 'Help', 'slug' => $slug, 'body' => '<p>Hi</p>', 'published' => true])->assertSessionHasNoErrors();
    $send('get-help');
    expect(OldAddress::for('help'))->toBe(url('/get-help'));
    $send('help');
    expect(OldAddress::for('get-help'))->toBe(url('/help'))->and(OldAddress::for('help'))->toBeNull();
});
