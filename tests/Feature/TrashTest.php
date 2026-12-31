<?php

use App\Enums\Role;
use App\Models\MenuItem;
use App\Models\Page;
use App\Services\AiLog;

test('a deleted page goes to the trash, gives up its address, and comes back whole', function () {
    $this->actingAs(person(Role::Editor));
    $page = Page::create(['title' => 'Help', 'slug' => 'help', 'body' => '<p>Hi</p>', 'published' => true]);
    MenuItem::create(['location' => 'header', 'page_id' => $page->id, 'position' => 0, 'audience' => 'all']);

    $this->delete("/admin/pages/{$page->id}")->assertRedirect();
    expect(Page::count())->toBe(0)->and(MenuItem::count())->toBe(1)->and(MenuItem::tree('header'))->toHaveCount(0);
    $this->get('/admin/trash')->assertOk()->assertSee('Help');
    $this->get('/help')->assertNotFound();
    Page::create(['title' => 'New help', 'slug' => 'help', 'published' => true]);

    $this->post("/admin/trash/pages/{$page->id}")->assertRedirect();
    expect($page->fresh()->slug)->toBe('help-2')->and($page->revisions()->count())->toBeGreaterThan(0);
    $page->delete();
    $this->delete("/admin/trash/pages/{$page->id}")->assertRedirect();
    expect(Page::withTrashed()->find($page->id))->toBeNull();
});

test('a page an AI put in the trash is brought back by undoing', function () {
    $this->actingAs(person(Role::Owner, twoStep: true));
    $page = Page::create(['title' => 'Help', 'slug' => 'help', 'published' => true]);
    AiLog::record('Removed', 'companion', fn () => $page->delete());
    AiLog::undo(\App\Models\AiChange::latest('id')->first());
    expect($page->fresh()->deleted_at)->toBeNull()->and($page->fresh()->slug)->toBe('help');
});

test('a file says where it is used', function () {
    $this->actingAs(person(Role::Editor));
    $file = \App\Models\Media::create(['disk' => 'uploads', 'directory' => '', 'visibility' => 'public', 'name' => 'x', 'path' => 'abc123.png', 'type' => 'image/png', 'ext' => 'png', 'size' => 1]);
    Page::create(['title' => 'With picture', 'slug' => 'with', 'body' => '<img src="/uploads/abc123.png">', 'published' => true]);
    Page::create(['title' => 'With blocks', 'slug' => 'blocks', 'blocks' => [['id' => 'a', 'type' => 'image', 'props' => ['src' => '/uploads/abc123.png'], 'style' => [], 'slots' => []]]]);
    $this->get("/admin/media/{$file->id}/used")->assertOk()->assertJsonCount(2, 'used');
});

test('each is told when someone else has the same page open', function () {
    $ann = person(Role::Editor);
    $bob = person(Role::Editor);
    $this->actingAs($ann)->postJson('/admin/editing', ['at' => '/admin/pages/1/edit'])->assertJsonPath('others', []);
    $this->actingAs($bob)->postJson('/admin/editing', ['at' => '/admin/pages/1/builder'])->assertJsonPath('others', [$ann->name]);
    $this->postJson('/admin/editing', ['at' => '/admin/pages/1/builder', 'gone' => true]);
    $this->actingAs($ann)->postJson('/admin/editing', ['at' => '/admin/pages/1/edit'])->assertJsonPath('others', []);
});
