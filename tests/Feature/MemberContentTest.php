<?php

use App\Enums\Role;
use App\Models\Media;
use App\Models\MemberLevel;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('a members page asks a visitor to sign in, and is left out of menus and the blog', function () {
    $gold = MemberLevel::create(['name' => 'Gold', 'rank' => 2]);
    $page = Page::create(['title' => 'Room', 'slug' => 'room', 'body' => '<p>Secret</p>', 'published' => true, 'audience' => 'members']);
    Post::create(['title' => 'Gold letter', 'slug' => 'gold', 'body' => '<p>G</p>', 'published' => true, 'audience' => "level:{$gold->id}"]);
    MenuItem::create(['location' => 'header', 'page_id' => $page->id, 'position' => 0]);

    $this->get('/room')->assertRedirect('/admin/login');
    $this->get('/blog')->assertDontSee('Gold letter');
    expect(MenuItem::tree('header'))->toHaveCount(0);

    $this->actingAs(person(Role::Member));
    $this->get('/room')->assertOk()->assertSee('Secret');
    $this->get('/blog/gold')->assertForbidden();
    $this->get('/blog')->assertDontSee('Gold letter');

    $this->actingAs(person(Role::Editor));
    $this->get('/blog')->assertSee('Gold letter');
});

test('a members file leaves the public folder, links follow it, and only they can open it', function () {
    Storage::fake('uploads');
    Storage::fake('local');
    $admin = person(Role::Admin);
    $this->actingAs($admin)->post('/admin/media', ['files' => [UploadedFile::fake()->image('photo.png', 600, 600)]]);
    $media = Media::sole();
    $old = $media->url;
    $page = Page::create(['title' => 'P', 'slug' => 'p', 'body' => "<p><img src=\"{$old}\"></p>", 'published' => true]);

    $this->put("/admin/media/{$media->id}", ['audience' => 'members'])->assertSessionHasNoErrors();
    $media->refresh();
    Storage::disk('uploads')->assertMissing($media->path);
    Storage::disk('local')->assertExists($media->path);
    expect($media->url)->toBe("/private/{$media->id}/file")->and($page->fresh()->body)->toContain("/private/{$media->id}/file");

    auth()->logout();
    $this->get($media->url)->assertRedirect('/admin/login');
    $this->actingAs(person(Role::Member))->get($media->url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $this->actingAs($admin)->put("/admin/media/{$media->id}", ['audience' => 'all']);
    Storage::disk('uploads')->assertExists($media->path);
    expect($page->fresh()->body)->toContain($old);
});

test('a level since removed does not stop the rest being saved', function () {
    $page = Page::create(['title' => 'P', 'slug' => 'p', 'published' => true, 'audience' => 'level:99']);

    $this->actingAs(person(Role::Admin))->put("/admin/pages/{$page->id}", ['title' => 'New', 'slug' => 'p', 'published' => true, 'audience' => 'level:99'])
        ->assertSessionHasNoErrors();
    expect($page->fresh()->title)->toBe('New');
});
