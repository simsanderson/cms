<?php

use App\Enums\Role;
use App\Models\Page;

function blocksPage(array $blocks, array $more = []): Page
{
    return Page::create(['title' => 'About', 'slug' => 'about', 'published' => true, 'blocks' => $blocks] + $more);
}

function heading(string $id, string $text, array $style = []): array
{
    return ['id' => $id, 'type' => 'heading', 'props' => ['text' => $text, 'level' => '2'], 'style' => $style];
}

it('opens the builder for a page made of blocks', function () {
    $page = blocksPage([heading('head-one', 'Hello')]);

    $this->actingAs(person(Role::Editor))->get("/admin/pages/{$page->id}/builder")
        ->assertInertia(fn ($inertia) => $inertia->component('builder')->where('blocks.0.id', 'head-one')->has('blockTypes')->has('styles'));
});

it('sends a page without blocks back to the writing screen', function () {
    $page = Page::create(['title' => 'Plain', 'slug' => 'plain', 'body' => '<p>Words</p>']);

    $this->actingAs(person(Role::Editor))->get("/admin/pages/{$page->id}/builder")->assertRedirect("/admin/pages/{$page->id}/edit");
});

it('saves blocks with their style for each screen size', function () {
    $page = blocksPage([heading('head-one', 'Hello'), heading('head-two', 'Gone')], ['translations' => ['es' => ['blocks' => ['head-one.text' => 'Hola', 'head-two.text' => 'Ido']]]]);
    $style = ['desktop' => ['align' => 'center'], 'phone' => ['hide' => 'yes']];

    $this->actingAs(person(Role::Editor))->put("/admin/pages/{$page->id}/blocks", ['blocks' => [heading('head-one', 'Hello', $style)]])->assertSessionHasNoErrors();

    expect($page->fresh()->blocks[0]['style'])->toEqual($style)
        ->and($page->fresh()->translations['es']['blocks'])->toBe(['head-one.text' => 'Hola']);
    $this->get('/about')->assertSee('a-center p-h-yes', false);
});

it('saves nothing when there are more blocks than a page holds', function () {
    $page = blocksPage([heading('head-one', 'Hello')]);
    $many = array_map(fn ($i) => heading("b$i", 'x'), range(1, 150));
    $section = ['id' => 's1', 'type' => 'section', 'props' => [], 'style' => [], 'slots' => ['content' => $many]];
    $more = ['id' => 's2', 'type' => 'section', 'props' => [], 'style' => [], 'slots' => ['content' => $many]];

    $this->actingAs(person(Role::Editor))->put("/admin/pages/{$page->id}/blocks", ['blocks' => [$section, $more]])->assertSessionHasErrors('blocks');

    expect($page->fresh()->blocks)->toHaveCount(1);
});

it('draws a block for the preview, without scripts', function () {
    $block = ['id' => 'preview-block', 'type' => 'text', 'props' => ['html' => '<p>Hi</p><script>alert(1)</script>'], 'style' => []];

    $html = $this->actingAs(person(Role::Editor))->postJson('/admin/blocks/draw', ['blocks' => [$block]])->assertOk()->json('html');

    expect($html)->toContain('<p>Hi</p>')->not->toContain('<script');
});

it('keeps the builder from those who may not edit', function () {
    $page = blocksPage([heading('head-one', 'Hello')]);

    $this->get("/admin/pages/{$page->id}/builder")->assertRedirect();
    $this->postJson('/admin/blocks/draw', ['blocks' => []])->assertUnauthorized();
});

it('marks each piece of wording in the preview so it can be typed over, and never on the public page', function () {
    $hero = ['id' => 'hero-one', 'type' => 'hero', 'props' => ['title' => 'Welcome', 'text' => '', 'image' => '', 'button' => '', 'url' => ''], 'style' => []];

    $html = $this->actingAs(person(Role::Editor))->postJson('/admin/blocks/draw', ['blocks' => [$hero]])->assertOk()->json('html');

    // Empty fields are there to be filled in.
    expect($html)->toContain('data-edit="title"', 'data-edit="text"', 'data-edit="button"');

    blocksPage([$hero]);

    $this->get('/about')->assertOk()->assertSee('Welcome')->assertDontSee('data-edit')->assertDontSee('<p class="lines"', false);
});
