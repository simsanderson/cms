<?php

use App\Blocks\Blocks;
use App\Blocks\Layouts;
use App\Blocks\Templates;
use App\Enums\Role;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\SavedBlock;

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

    $this->actingAs(person(Role::Editor))->put("/admin/pages/{$page->id}/blocks", ['publish' => true,'blocks' => [heading('head-one', 'Hello', $style)]])->assertSessionHasNoErrors();

    expect($page->fresh()->blocks[0]['style'])->toEqual($style)
        ->and($page->fresh()->translations['es']['blocks'])->toBe(['head-one.text' => 'Hola']);
    $this->get('/about')->assertSee('a-center p-h-yes', false);
});

it('saves nothing when there are more blocks than a page holds', function () {
    $page = blocksPage([heading('head-one', 'Hello')]);
    $many = array_map(fn ($i) => heading("b$i", 'x'), range(1, 150));
    $section = ['id' => 's1', 'type' => 'section', 'props' => [], 'style' => [], 'slots' => ['content' => $many]];
    $more = ['id' => 's2', 'type' => 'section', 'props' => [], 'style' => [], 'slots' => ['content' => $many]];

    $this->actingAs(person(Role::Editor))->put("/admin/pages/{$page->id}/blocks", ['publish' => true,'blocks' => [$section, $more]])->assertSessionHasErrors('blocks');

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

it('keeps blocks and page layouts for later, and offers ready-made pages', function () {
    $page = blocksPage([heading('head-one', 'Hello')]);
    $editor = person(Role::Editor);

    $this->actingAs($editor)->post('/admin/blocks/saved', ['name' => 'Greeting', 'kind' => 'block', 'blocks' => [heading('head-one', 'Hello')]])->assertSessionHasNoErrors();

    $this->get("/admin/pages/{$page->id}/builder")->assertInertia(fn ($inertia) => $inertia
        ->where('library.saved.0.name', 'Greeting')->has('library.layouts', 4));

    $this->delete('/admin/blocks/saved/'.SavedBlock::sole()->id)->assertSessionHasNoErrors();
    expect(SavedBlock::count())->toBe(0);

    $this->post('/admin/blocks/saved', ['name' => 'Two', 'kind' => 'block', 'blocks' => [heading('head-one', 'A'), heading('head-two', 'B')]])->assertSessionHasErrors('blocks');
    $this->post('/admin/blocks/saved', ['name' => 'Junk', 'kind' => 'page', 'blocks' => [['type' => 'nothing']]])->assertSessionHasErrors('blocks');
});

it('draws every ready-made layout', function () {
    foreach (Layouts::all() as $layout) {
        expect(Blocks::render($layout['blocks']))->toContain('class="blk');
    }
});

it('keeps saved blocks from those who may not edit', function () {
    $this->actingAs(person(Role::Member))->post('/admin/blocks/saved', ['name' => 'x', 'kind' => 'page', 'blocks' => [heading('head-one', 'A')]])->assertForbidden();
});

it('keeps a published page as it is while a draft is worked on', function () {
    $page = blocksPage([heading('head-one', 'Old words')]);
    $this->actingAs(person(Role::Editor))->put("/admin/pages/{$page->id}/blocks", ['blocks' => [heading('head-one', 'New words')]])->assertSessionHasNoErrors();

    $this->get('/about')->assertSee('Old words')->assertDontSee('New words');
    $this->get("/admin/pages/{$page->id}/preview")->assertOk()->assertSee('New words');
    $this->get("/admin/pages/{$page->id}/builder")->assertInertia(fn ($inertia) => $inertia->where('drafted', true)->where('blocks.0.props.text', 'New words'));

    $this->put("/admin/pages/{$page->id}/blocks", ['publish' => true, 'blocks' => [heading('head-one', 'New words')]]);

    $this->get('/about')->assertSee('New words');
    expect($page->fresh()->draft)->toBeNull();

    $this->put("/admin/pages/{$page->id}/blocks", ['blocks' => [heading('head-one', 'Third')]]);
    $this->delete("/admin/pages/{$page->id}/draft");
    expect($page->fresh()->draft)->toBeNull();
});

it('keeps earlier versions and brings one back', function () {
    $page = blocksPage([heading('head-one', 'First')]);
    $this->actingAs(person(Role::Editor))->put("/admin/pages/{$page->id}/blocks", ['publish' => true, 'blocks' => [heading('head-one', 'Second')]]);

    $first = $page->revisions()->oldest('id')->first();
    expect($page->revisions()->count())->toBe(2);

    $this->get("/admin/pages/{$page->id}/history/{$first->id}")->assertOk()->assertSee('First');
    $this->post("/admin/pages/{$page->id}/history/{$first->id}")->assertSessionHasNoErrors();

    $this->get('/about')->assertSee('First')->assertDontSee('Second');
    expect($page->revisions()->count())->toBe(3);
});

it('does not give one page the history of another', function () {
    $page = blocksPage([heading('head-one', 'Here')]);
    $other = Page::create(['title' => 'Other', 'slug' => 'other', 'body' => 'Secret']);

    $this->actingAs(person(Role::Editor))->get("/admin/pages/{$page->id}/history/".$other->revisions()->value('id'))->assertNotFound();
    $this->post("/admin/pages/{$page->id}/history/".$other->revisions()->value('id'))->assertNotFound();
});

it('lays each kind of page out by its template, which a site can change', function () {
    blocksPage([heading('head-one', 'Page words')]);
    $owner = person(Role::Owner);
    $this->get('/about')->assertOk()->assertSee('<h1', false)->assertSee('Page words');

    $line = ['id' => 'foot-line', 'type' => 'text', 'props' => ['html' => '<p>Under every page</p>'], 'style' => []];
    $content = ['id' => 'the-content', 'type' => 'page-content', 'props' => [], 'style' => []];
    $this->actingAs($owner)->put('/admin/templates/page/blocks', ['blocks' => [$content, $line]])->assertSessionHasNoErrors();

    $this->get('/about')->assertSee('Page words')->assertSee('Under every page')->assertDontSee('<h1', false);

    $this->put('/admin/templates/page/blocks', ['blocks' => [$line]])->assertSessionHasErrors('blocks');
    $this->delete('/admin/templates/page')->assertSessionHasNoErrors();
    $this->get('/about')->assertDontSee('Under every page')->assertSee('<h1', false);
});

it('gives a missing address the site\'s own page', function () {
    $this->get('/nothing-here')->assertNotFound()->assertSee('Page not found')->assertSee('name="q"', false);
});

it('opens a template in the builder with its own blocks, for owners and admins only', function () {
    $this->actingAs(person(Role::Owner))->get('/admin/templates/post/builder')
        ->assertInertia(fn ($inertia) => $inertia->component('builder')->where('template', 'post')->where('blocks.0.type', 'page-title'));
    $this->postJson('/admin/blocks/draw', ['template' => 'post', 'blocks' => [['type' => 'page-title']]])->assertOk()->assertSee('Page title');
    $this->actingAs(person(Role::Editor))->get('/admin/templates/post/builder')->assertForbidden();
});

it('builds the header and footer from blocks, the built-in ones looking as before', function () {
    blocksPage([heading('head-one', 'Words')]);
    MenuItem::create(['location' => 'header', 'label' => 'Meetings', 'url' => '/about', 'position' => 1]);

    $this->get('/about')->assertSee('id="site-menu"', false)->assertSee('class="name"', false)->assertSee('toggleTheme()', false)->assertDontSee('<footer', false);

    $owner = person(Role::Owner);
    $this->actingAs($owner)->put('/admin/templates/footer/blocks', ['blocks' => [['type' => 'copyright', 'props' => ['text' => 'Our Fellowship']]]])->assertSessionHasNoErrors();
    $this->put('/admin/templates/header/blocks', ['blocks' => [['type' => 'site-name']]]);
    $this->post('/admin/templates/options', ['sticky' => true]);
    $this->post('/admin/templates/header/publish');

    $this->get('/about')->assertSee('Our Fellowship')->assertSee('<footer', false)->assertDontSee('id="site-menu"', false)->assertSee('top sticky', false);
});

it('draws every ready-made header and footer', function () {
    MenuItem::create(['location' => 'footer', 'label' => 'Privacy', 'url' => '/about', 'position' => 1]);

    foreach ([...Templates::layouts('header'), ...Templates::layouts('footer')] as $layout) {
        expect(Blocks::render($layout['blocks']))->toContain('<');
    }
});

it('lets the copyright name be typed on the page', function () {
    $html = $this->actingAs(person(Role::Owner, true))->postJson('/admin/blocks/draw', ['template' => 'footer', 'blocks' => [['id' => 'copy-one', 'type' => 'copyright', 'props' => ['text' => 'Our Fellowship'], 'style' => []]]])
        ->assertOk()->json('html');

    expect($html)->toContain('data-edit="text"', 'Our Fellowship');
});

it('lays out the cart, sign-up and account pages from their own templates', function () {
    $this->actingAs(person(Role::Owner, true));

    foreach (['cart' => '/cart', 'account' => '/account'] as $type => $address) {
        $this->put("/admin/templates/$type/blocks", ['blocks' => [['type' => 'page-title'], ['type' => 'text', 'props' => ['html' => "<p>Above the $type</p>"]], ['type' => 'page-content']]])->assertSessionHasNoErrors();
        $this->get($address)->assertOk()->assertSee("Above the $type");
    }

    foreach (['cart', 'checkout', 'order', 'register', 'account'] as $type) {
        $this->get("/admin/templates/$type/builder")->assertOk();
        $this->put("/admin/templates/$type/blocks", ['blocks' => [['type' => 'page-title']]])->assertSessionHasErrors('blocks');
    }
});

test('a slideshow shows its pictures and a button for each', function () {
    $html = Blocks::render(Blocks::clean([['type' => 'slideshow', 'props' => ['items' => [
        ['image' => '/a.jpg', 'alt' => 'First', 'url' => '/events'], ['image' => '/b.jpg', 'alt' => 'Second', 'url' => ''], ['image' => '', 'alt' => 'Nothing', 'url' => ''],
    ]]]]));

    expect($html)->toContain('src="/a.jpg"')->toContain('href="/events"')->toContain('Slide 2')->not->toContain('Slide 3')->toContain('data-block="');
});
