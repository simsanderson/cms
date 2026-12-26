<?php

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\MenuItem;

function announce(array $change = []): array
{
    return $change + ['name' => 'Camp', 'message' => 'Camp signup is open', 'place' => 'strip', 'color' => 'blue', 'audience' => 'all', 'active' => true, 'starts_at' => '', 'ends_at' => '', 'link_url' => '', 'link_label' => ''];
}

test('an announcement shows between its dates, to those it is for', function () {
    $this->actingAs(person(Role::Editor));
    $this->post('/admin/announcements', announce(['starts_at' => now()->addDay()->toIso8601String(), 'ends_at' => now()->addDays(3)->toIso8601String()]))->assertSessionHasNoErrors();
    $this->post('/admin/announcements', announce(['name' => 'Members', 'message' => 'Members meet tonight', 'place' => 'modal', 'audience' => 'members']));
    auth()->logout();

    $this->get('/blog')->assertDontSee('Camp signup')->assertDontSee('Members meet');
    $this->actingAs(person(Role::Member))->get('/blog')->assertSee('Members meet tonight');
    auth()->logout();

    $this->travel(2)->days();
    $this->get('/blog')->assertSee('Camp signup is open');
    $this->travel(2)->days();
    $this->get('/blog')->assertDontSee('Camp signup');
    expect(Announcement::where('name', 'Camp')->sole()->state())->toBe('ended');
});

test('an end before its start and script links are refused', function () {
    $this->actingAs(person(Role::Editor));
    $this->post('/admin/announcements', announce(['starts_at' => now()->addDays(2)->toIso8601String(), 'ends_at' => now()->toIso8601String()]))->assertSessionHasErrors('ends_at');
    $this->post('/admin/announcements', announce(['link_url' => 'javascript:alert(1)']))->assertSessionHasErrors('link_url');
    $this->post('/admin/announcements', announce(['ends_at' => now()->addDay()->toIso8601String()]))->assertSessionHasNoErrors();
    $this->actingAs(person(Role::Member))->get('/admin/announcements')->assertForbidden();
});

test('header buttons show with their colour and have no submenus', function () {
    $this->actingAs(person(Role::Editor))->put('/admin/menus/buttons', ['items' => [
        ['depth' => 0, 'label' => 'Give now', 'url' => '/blog', 'color' => 'green', 'style' => 'solid'],
        ['depth' => 1, 'label' => 'Visit us', 'url' => '/blog', 'color' => 'blue', 'style' => 'outline'],
    ]])->assertSessionHasNoErrors();

    expect(MenuItem::whereNotNull('parent_id')->count())->toBe(0);
    $this->get('/blog')->assertSeeInOrder(['Give now', 'Visit us'])->assertSee('background:#15803d', false)->assertSee('border-color:#1d4ed8', false);
});
