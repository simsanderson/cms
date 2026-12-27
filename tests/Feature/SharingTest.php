<?php

use App\Enums\Role;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function sent(array $more = []): array
{
    return $more + ['kind' => 'page', 'id' => 7, 'title' => 'About us', 'slug' => 'about', 'body' => '<p>Hello</p>'];
}

test('nothing is taken from a site that has not been allowed', function () {
    siteNamed('caller');

    $this->withToken('caller')->postJson('/api/content', sent())->assertForbidden();
    $this->withToken('caller')->getJson('/api/users')->assertForbidden();
    $this->withToken('caller')->postJson('/api/users', ['name' => 'A', 'email' => 'a@example.test', 'role' => 'member'])->assertForbidden();
    expect(Page::count())->toBe(0);
});

test('a sent page arrives as a draft with its pictures, and sending again updates the same copy', function () {
    Storage::fake('uploads');
    siteNamed('caller')->update(['may_send_content' => true]);
    Page::create(['title' => 'Mine', 'slug' => 'about', 'published' => true]);
    Http::fake(['https://caller.test/uploads/*' => Http::response(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='))]);
    $data = sent(['body' => '<p><img src="/uploads/abc.png"><a href="https://elsewhere.test/uploads/x.png">x</a></p>', 'image' => '/uploads/abc.png']);

    $this->withToken('caller')->postJson('/api/content', $data)->assertOk();
    $copy = Page::where('source_id', 7)->sole();
    expect($copy->only('slug', 'published'))->toBe(['slug' => 'about-2', 'published' => false])
        ->and($copy->body)->toContain('src="'.Media::sole()->url.'"')->toContain('https://elsewhere.test/uploads/x.png')
        ->and($copy->image_id)->toBe(Media::sole()->id);

    $copy->update(['published' => true]);
    $this->withToken('caller')->postJson('/api/content', ['title' => 'About all of us'] + $data)->assertOk();
    expect($copy->fresh()->only('title', 'slug', 'published'))->toBe(['title' => 'About all of us', 'slug' => 'about-2', 'published' => true])
        ->and(Page::count())->toBe(2)->and(Media::count())->toBe(1);
});

test('pictures are only ever fetched from the sender', function () {
    Http::fake();
    siteNamed('caller')->update(['may_send_content' => true]);

    foreach (['https://elsewhere.test/uploads/a.png', 'https://caller.test/admin', '/uploads/../site.php'] as $i => $image) {
        $this->withToken('caller')->postJson('/api/content', sent(['kind' => 'post', 'id' => $i + 1, 'image' => $image]))->assertOk();
    }

    Http::assertNothingSent();
    expect(Post::count())->toBe(3);
});

test('an allowed site can see accounts and add one, never an owner, never changing one', function () {
    Mail::fake();
    siteNamed('caller')->update(['may_manage_users' => true]);
    $here = person(Role::Member);
    $add = fn (string $email, string $role) => $this->withToken('caller')->postJson('/api/users', ['name' => 'New', 'email' => $email, 'role' => $role]);

    $add('new@example.test', 'editor')->assertOk()->assertJson(['status' => 'added']);
    expect(User::where('email', 'new@example.test')->sole()->role)->toBe(Role::Editor);

    $add($here->email, 'admin')->assertJson(['status' => 'exists']);
    expect($here->fresh()->role)->toBe(Role::Member);

    $add('boss@example.test', 'owner')->assertUnprocessable();
    $this->withToken('caller')->getJson('/api/users?search=new@')->assertOk()->assertJsonCount(1, 'users');
});

test('the owner sends a page and a person to a connected site, and sees its accounts', function () {
    $site = siteNamed('other');
    $page = Page::create(['title' => 'About', 'slug' => 'about']);
    $this->actingAs($owner = person(Role::Owner, twoStep: true));
    Http::fake([
        '*/api/content' => Http::response(['id' => 1]),
        '*/api/users*' => Http::sequence()
            ->push(['status' => 'added'])
            ->push(['users' => [['id' => 3, 'name' => 'Far Person', 'email' => 'far@example.test', 'role' => 'editor']], 'last' => 1])
            ->push([], 403),
    ]);

    $this->get('/admin/pages')->assertInertia(fn ($list) => $list->where('rows.0.actions.2.label', 'Send to sites'));
    $this->post("/admin/pages/{$page->id}/send", ['sites' => [$site->id]])->assertSessionHasNoErrors();
    $this->post("/admin/users/{$owner->id}/add-to-sites", ['sites' => [$site->id], 'role' => 'admin'])->assertSessionHasNoErrors();
    $this->get("/admin/connected-sites/{$site->id}/users")->assertInertia(fn ($list) => $list->where('rows.0.cells.name', 'Far Person'));
    $this->get("/admin/connected-sites/{$site->id}/users")->assertRedirect('/admin/connected-sites');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/content') && $request['title'] === 'About');
});

test('someone who cannot reach a site cannot send to it', function () {
    Http::fake();
    $site = siteNamed('other');
    $page = Page::create(['title' => 'About', 'slug' => 'about']);

    $this->actingAs(person(Role::Admin, twoStep: true))->post("/admin/pages/{$page->id}/send", ['sites' => [$site->id]]);

    Http::assertNothingSent();
});
