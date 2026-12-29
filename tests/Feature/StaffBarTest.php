<?php

use App\Enums\Role;
use App\Models\Page;

test('only those who edit the site see the bar, pointing at what is on screen', function () {
    $page = Page::create(['title' => 'About', 'slug' => 'about', 'published' => true]);

    $this->get('/about')->assertDontSee('staff-bar', false);
    $this->actingAs(person(Role::Member))->get('/about')->assertDontSee('staff-bar', false);
    $this->actingAs(person(Role::Editor))->get('/about')
        ->assertSee('class="staff-bar"', false)
        ->assertSee("/admin/pages/{$page->id}/builder", false);
});
