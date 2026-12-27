<?php

use App\Enums\Role;
use App\Models\Page;
use App\Services\Theme;

function plainPage(string $slug): Page
{
    return Page::create(['title' => ucfirst($slug), 'slug' => $slug, 'body' => '<p>Words</p>', 'published' => true]);
}

it('lays the site\'s changes over whichever style is chosen', function () {
    plainPage('about');
    $owner = person(Role::Owner);

    $this->actingAs($owner)->post('/admin/settings/design', ['design' => ['color' => ['accent' => ['#123456', null]], 'width' => ['content' => '50rem']]])->assertSessionHasNoErrors();
    $this->get('/about')->assertSee('--color-accent:light-dark(#123456,#b45309)', false)->assertSee('--width-content:50rem', false);

    // A colour that was not changed follows the style, the changed one stays.
    $this->post('/admin/settings/appearance', ['style' => 'ocean']);
    $this->get('/about')->assertSee('--color-accent:light-dark(#123456,#1d4ed8)', false);

    $this->post('/admin/settings/design', ['design' => []])->assertSessionHasNoErrors();
    $this->get('/about')->assertDontSee('#123456', false);
});

it('takes no design value that could break out of the style', function () {
    $this->actingAs(person(Role::Owner))->post('/admin/settings/design', ['design' => ['font' => ['body' => 'x;}</style><script>'], 'nonsense' => ['a' => 'b']]])
        ->assertSessionHasErrors('design.font.body');

    expect(Theme::site())->toBe([]);
    $this->actingAs(person(Role::Admin))->post('/admin/settings/design', ['design' => []])->assertForbidden();
});

it('gives one page its own look and leaves the rest alone', function () {
    $page = plainPage('camp');
    plainPage('about');
    $this->actingAs(person(Role::Editor));

    $sent = ['title' => 'Camp', 'slug' => 'camp', 'body' => '<p>Words</p>', 'published' => true];
    $this->put("/admin/pages/{$page->id}", $sent + ['design' => ['color' => ['background' => ['#fafad2', '#101010']]]])->assertSessionHasNoErrors();

    $this->get('/camp')->assertSee('#fafad2', false);
    $this->get('/about')->assertDontSee('#fafad2', false);

    $this->put("/admin/pages/{$page->id}", $sent + ['design' => ['text' => ['size' => 'huge']]])->assertSessionHasErrors('design.text.size');
    $this->put("/admin/pages/{$page->id}", $sent + ['design' => []])->assertSessionHasNoErrors();
    expect($page->refresh()->design)->toBeNull();
});
