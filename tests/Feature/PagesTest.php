<?php

use App\Enums\Role;
use App\Models\Page;

test('an editor writes a page and visitors read it once published', function () {
    $this->actingAs(person(Role::Editor));

    $this->post('/admin/pages', ['title' => 'About Us', 'slug' => 'about-us', 'body' => '<p>Who we are</p>', 'published' => false])
        ->assertSessionHasNoErrors();

    $this->get('/about-us')->assertOk()->assertSee('Draft')->assertSee('Who we are');

    auth()->logout();
    $this->get('/about-us')->assertNotFound();

    Page::sole()->update(['published' => true]);
    $this->get('/about-us')->assertOk()->assertSee('Who we are')->assertDontSee('Draft:');
});

test('a page cannot take an address the system uses, and scripts are stripped', function () {
    $this->actingAs(person(Role::Editor));

    $this->post('/admin/pages', ['title' => 'Admin', 'slug' => 'admin'])->assertSessionHasErrors('slug');

    Page::create(['title' => 'X', 'slug' => 'x', 'body' => '<p onclick="steal()">Hi</p><script>steal()</script>', 'published' => true]);
    $this->get('/x')->assertOk()->assertSee('Hi')->assertDontSee('steal', false);
});

test('the chosen home page is the front of the site, and there is only one', function () {
    $this->get('/')->assertOk()->assertSee('Nothing has been posted yet.');

    $first = Page::create(['title' => 'First', 'slug' => 'first', 'published' => true, 'is_home' => true]);
    Page::create(['title' => 'Second', 'slug' => 'second', 'published' => true, 'is_home' => true]);

    expect($first->refresh()->is_home)->toBeFalse();
    $this->get('/')->assertOk()->assertSee('Second');
});

test('members and instructors cannot edit pages', function () {
    foreach ([Role::Member, Role::Instructor] as $role) {
        $this->actingAs(person($role))->get('/admin/pages')->assertForbidden();
    }
});
