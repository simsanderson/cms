<?php

use App\Enums\Role;
use App\Models\MenuItem;
use App\Models\Page;

test('an editor saves a menu with a submenu, and visitors see it without the drafts', function () {
    $about = Page::create(['title' => 'About Us', 'slug' => 'about-us', 'published' => true]);
    $draft = Page::create(['title' => 'Not Ready', 'slug' => 'not-ready', 'published' => false]);
    $this->actingAs(person(Role::Editor));

    $this->put('/admin/menus/header', ['items' => [
        ['depth' => 0, 'page_id' => $about->id],
        ['depth' => 1, 'label' => 'Our blog', 'url' => '/blog', 'new_tab' => true],
        ['depth' => 0, 'page_id' => $draft->id],
        ['depth' => 1, 'label' => 'Under the draft', 'url' => '/x'],
    ]])->assertSessionHasNoErrors();
    $this->put('/admin/menus/footer', ['items' => [['depth' => 0, 'label' => 'Write to us', 'url' => 'mailto:a@example.test']]]);

    $this->get('/admin/menus')->assertInertia(fn ($page) => $page->has('menus.header', 4)->where('menus.header.1.depth', 1));

    auth()->logout();
    $this->get('/about-us')->assertOk()
        ->assertSeeInOrder(['About Us', 'Our blog', 'Write to us'])
        ->assertDontSee('Not Ready')->assertDontSee('Under the draft');

    // The link follows the page: renamed, hidden while in the trash, and gone when the page is.
    $about->update(['title' => 'Who We Are']);
    $this->get('/blog')->assertSee('Who We Are');
    $about->delete();
    $this->get('/blog')->assertDontSee('Who We Are');
    $about->forceDelete();
    expect(MenuItem::where('location', 'header')->count())->toBe(3);
});

test('script addresses and empty links are refused, and the old menu is kept', function () {
    $this->actingAs(person(Role::Editor));
    $this->put('/admin/menus/header', ['items' => [['depth' => 0, 'label' => 'Home', 'url' => '/']]]);

    foreach (['javascript:alert(1)', '//evil.example', 'data:text/html,x'] as $url) {
        $this->put('/admin/menus/header', ['items' => [['depth' => 0, 'label' => 'Bad', 'url' => $url]]])->assertSessionHasErrors('items.0.url');
    }

    $this->put('/admin/menus/header', ['items' => [['depth' => 0, 'url' => '/x']]])->assertSessionHasErrors('items.0.label');
    $this->put('/admin/menus/side', ['items' => []])->assertNotFound();
    expect(MenuItem::pluck('label')->all())->toBe(['Home']);
});

test('only people who edit content change menus', function () {
    $this->actingAs(person(Role::Member))->put('/admin/menus/header', ['items' => []])->assertForbidden();
});

test('links are shown to everyone, to people signed in, or to visitors only', function () {
    $this->actingAs(person(Role::Editor))->put('/admin/menus/header', ['items' => [
        ['depth' => 0, 'label' => 'For all', 'url' => '/blog'],
        ['depth' => 0, 'label' => 'Members area', 'url' => '/blog', 'audience' => 'members'],
        ['depth' => 0, 'label' => 'Why join', 'url' => '/blog', 'audience' => 'visitors'],
        ['depth' => 0, 'url' => '#account'],
    ]])->assertSessionHasNoErrors();

    auth()->logout();
    $this->get('/blog')->assertSee('For all')->assertSee('Why join')->assertSee('Sign in')->assertDontSee('Members area')->assertDontSee('Sign out');

    $this->actingAs(person(Role::Member))->get('/blog')->assertSee('Members area')->assertSee('Sign out')->assertDontSee('Why join');
});

test('a member who signs in lands on the site, and signing out from it returns there', function () {
    $member = person(Role::Member);
    $member->update(['password' => 'long-enough-password']);

    $this->post('/admin/login', ['email' => $member->email, 'password' => 'long-enough-password'])->assertRedirect(url('/'));
    $this->get('/admin/login')->assertRedirect('/');
    $this->post('/admin/logout')->assertRedirect(url('/'));
    $this->assertGuest();
});
