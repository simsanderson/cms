<?php

use App\Enums\Role;
use App\Models\Event;
use App\Models\Media;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

test('the search finds screens and pages, and only what the person may open', function () {
    $page = Page::create(['title' => 'Summer camp', 'slug' => 'camp', 'published' => false]);

    $this->actingAs(person(Role::Editor))->getJson('/admin/search?q=summer')->assertJsonPath('found.0.url', "/admin/pages/{$page->id}/edit");
    $this->getJson('/admin/links?q=summer')->assertJsonPath('found.0.url', '/camp');
    $this->getJson('/admin/search?q=media')->assertJsonPath('found.0.url', '/admin/media');
    $this->actingAs(person(Role::Member))->getJson('/admin/search?q=summer')->assertForbidden();
});

test('a draft can be read by its preview link and not without it', function () {
    $page = Page::create(['title' => 'Not yet out', 'slug' => 'later', 'body' => '<p>Soon</p>', 'published' => false]);
    $link = URL::temporarySignedRoute('preview.pages', now()->addDays(14), ['id' => $page->id]);

    $this->get($link)->assertOk()->assertSee('Not yet out');
    $this->get("/admin/shared/pages/{$page->id}")->assertForbidden();
    $this->travel(15)->days();
    $this->get($link)->assertForbidden();
});

test('an event and a product are copied as drafts', function () {
    $this->actingAs(person(Role::Owner, twoStep: true));
    $event = Event::create(['title' => 'Retreat', 'slug' => 'retreat', 'starts_at' => now()->addWeek(), 'timezone' => 'UTC', 'published' => true]);
    $product = Product::create(['title' => 'Book', 'slug' => 'book', 'kind' => 'physical', 'price' => 500, 'sku' => 'B1', 'published' => true]);
    $product->variants()->create(['name' => 'Large', 'price' => 600, 'position' => 0]);

    $this->post("/admin/events/{$event->id}/copy")->assertRedirect();
    $this->post("/admin/products/{$product->id}/copy")->assertRedirect();

    expect(Event::where('slug', 'retreat-copy')->sole()->published)->toBeFalse();
    $copy = Product::where('slug', 'book-copy')->sole();
    expect($copy->published)->toBeFalse()->and($copy->sku)->toBeNull()->and($copy->variants()->count())->toBe(1);
});

test('sign-ups and people download as a spreadsheet', function () {
    $this->actingAs(person(Role::Owner, twoStep: true));
    $event = Event::create(['title' => 'Retreat', 'slug' => 'retreat', 'starts_at' => now()->addWeek(), 'timezone' => 'UTC', 'signup' => true]);
    $event->signups()->create(['name' => '=Sam', 'email' => 'sam@example.test', 'people' => 2, 'language' => 'en', 'token' => 'abc', 'starts_at' => now()->addWeek()]);

    expect($this->get("/admin/events/{$event->id}/signups/download")->assertOk()->streamedContent())->toContain("'=Sam", 'sam@example.test');
    expect($this->get('/admin/users/download')->assertOk()->streamedContent())->toContain(auth()->user()->email);
});

test('a file is replaced at the same address, by the same kind only', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Editor));
    $this->post('/admin/media', ['files' => [UploadedFile::fake()->image('old.jpg', 300, 200)]]);
    $media = Media::sole();
    $send = fn (UploadedFile $file) => $this->postJson('/admin/media/piece', ['id' => (string) Illuminate\Support\Str::uuid(), 'name' => $file->getClientOriginalName(),
        'offset' => 0, 'total' => $file->getSize(), 'piece' => $file, 'replace' => $media->id]);

    $send(UploadedFile::fake()->image('new.png', 100, 100))->assertUnprocessable();
    $send(UploadedFile::fake()->image('new.jpg', 640, 480))->assertOk();

    expect(Media::sole()->only('id', 'path', 'width'))->toBe(['id' => $media->id, 'path' => $media->path, 'width' => 640]);
});
