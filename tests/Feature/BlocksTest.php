<?php

use App\Blocks\Blocks;
use App\Models\Form;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;

function block(string $type, array $props = [], array $more = []): array
{
    static $n = 0;

    return ['id' => 'block-'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), 'type' => $type, 'props' => $props] + $more;
}

function everyBlock(): array
{
    return [
        block('quote', ['text' => 'A saying', 'name' => 'Someone']),
        block('gallery', ['across' => '3', 'items' => [['image' => '/uploads/one.jpg', 'alt' => 'One', 'caption' => 'In the gallery']]]),
        block('audio', ['url' => '/uploads/talk.mp3', 'title' => 'A talk']),
        block('document', ['url' => '/uploads/letter.pdf', 'title' => 'A letter']),
        block('slideshow', ['items' => [['image' => '/banner.jpg', 'alt' => 'A banner', 'url' => '']]]),
        block('section', [], ['slots' => ['content' => [block('heading', ['text' => 'Inside a section'])]]]),
        block('columns', ['count' => '3'], ['slots' => ['col1' => [block('text', ['html' => '<p>First column</p>'])]]]),
        block('divider'),
        block('image', ['src' => '/uploads/a.png', 'alt' => 'A picture']),
        block('buttons', ['items' => [['label' => 'Give', 'url' => '/give', 'look' => 'outline']]]),
        block('video', ['url' => 'https://youtu.be/dQw4w9WgXcQ']),
        block('hero', ['title' => 'Welcome', 'image' => '/uploads/a.png', 'button' => 'Visit', 'url' => '/visit']),
        block('steps', ['title' => 'The path', 'items' => [['title' => 'Come', 'text' => 'Any week']]]),
        block('cards', ['items' => [['title' => 'A card']]]),
        block('team', ['items' => [['name' => 'A person', 'role' => 'Helper']]]),
        block('stories', ['items' => [['quote' => 'It helped', 'name' => 'A friend']]]),
        block('questions', ['items' => [['question' => 'When?', 'answer' => 'Friday']]]),
        block('downloads', ['title' => 'Handouts', 'open' => 'no', 'items' => [['name' => 'A sheet', 'file' => '/uploads/a.pdf']]]),
        block('numbers', ['items' => [['number' => '20', 'label' => 'years']]]),
        block('help', ['title' => 'Call us', 'phone' => '(555) 010-2000']),
        block('times', ['items' => [['name' => 'Meeting', 'when' => 'Friday 7pm']], 'map' => 'https://example.test/map']),
        block('form', ['form' => 'contact']),
        block('news-front'), block('ad'), block('newsletter'), block('signup-form'), block('posts', ['count' => '3']),
        block('events', ['count' => '3']),
        block('products', ['title' => 'New']),
        block('courses', ['title' => 'Popular']),
        block('course-search'),
        block('checkout-steps'),
        block('give', ['title' => 'Give', 'amounts' => '10, 25']),
        block('sermons', ['count' => '3']),
    ];
}

it('draws every kind of block', function () {
    Form::create(['name' => 'Contact', 'slug' => 'contact', 'notify' => [], 'fields' => [['key' => 'name', 'label' => 'Your name', 'type' => 'text', 'required' => true]]]);
    Post::create(['title' => 'News of the week', 'slug' => 'news', 'published' => true]);
    Page::create(['title' => 'Home page', 'slug' => 'start', 'published' => true, 'blocks' => Blocks::clean(everyBlock())]);

    // What stands for parts of a page is tried with the templates.
    $usual = array_keys(array_filter(Blocks::all(), fn ($block) => $block->where() === [] && $block->key() !== 'search-box'));
    expect(array_values(array_diff($usual, array_column(everyBlock(), 'type'), ['heading', 'text'])))->toBe([]);

    $this->get('/start')->assertOk()->assertSeeInOrder(['Inside a section', 'First column', 'A picture', 'Give',
        'www.youtube.com/embed/dQw4w9WgXcQ', 'Welcome', 'The path', 'A card', 'A person', 'It helped', 'When?', 'years',
        'tel:5550102000', 'Friday 7pm', 'Your name', 'News of the week'], false);
});

it('keeps only what a block may hold', function () {
    $clean = Blocks::clean([
        block('nonsense', ['text' => 'gone']),
        block('heading', ['text' => 'Kept', 'level' => '9', 'onclick' => 'x'], ['style' => ['desktop' => ['space' => 'large', 'align' => 'sideways'], 'watch' => ['space' => 'large']]]),
        block('image', ['src' => 'javascript:alert(1)', 'url' => '//elsewhere.example']),
    ]);

    expect($clean)->toHaveCount(2)
        ->and($clean[0]['props'])->toBe(['eyebrow' => '', 'text' => 'Kept', 'intro' => '', 'level' => '2'])
        ->and($clean[0]['style'])->toBe(['desktop' => ['space' => 'large']])
        ->and($clean[1]['props']['src'])->toBe('')
        ->and($clean[1]['props']['url'])->toBe('');
});

it('never shows a script typed into a block', function () {
    $html = Blocks::render([
        block('text', ['html' => '<p onclick="x()">Words<script>bad()</script></p>']),
        block('heading', ['text' => '<script>bad()</script>']),
        block('video', ['url' => 'https://evil.example/frame']),
    ]);

    expect($html)->not->toContain('<script>')->not->toContain('onclick')->not->toContain('<iframe')->toContain('&lt;script&gt;');
});

it('limits how deep and how many blocks go', function () {
    $deep = block('heading', ['text' => 'Deepest']);

    for ($i = 0; $i < 6; $i++) {
        $deep = block('section', [], ['slots' => ['content' => [$deep]]]);
    }

    expect(Blocks::render(Blocks::clean([$deep])))->not->toContain('Deepest')
        ->and(Blocks::clean(array_map(fn () => block('divider'), range(1, 300))))->toHaveCount(Blocks::MAX);
});

it('gives each block its classes for each screen size', function () {
    $html = Blocks::render([block('columns', ['count' => '3'], ['style' => ['desktop' => ['background' => 'tint'], 'phone' => ['columns' => '2', 'hide' => 'yes']]])]);

    expect($html)->toContain('columns-3')->toContain('bg-tint')->toContain('p-c-2')->toContain('p-h-yes');
});

it('saves blocks from the editor and shows them in the reader\'s language', function () {
    $this->actingAs(User::factory()->create(['role' => 'owner']));
    $heading = block('heading', ['text' => 'Welcome']);
    $steps = block('steps', ['items' => [['title' => 'Come']]]);

    $this->post('/admin/pages', [
        'title' => 'Start', 'slug' => 'start', 'published' => true, 'body' => '', 'blocks' => [$heading, $steps],
    ])->assertSessionHasNoErrors();
    $page = Page::sole();

    $this->post('/admin/settings/languages', ['code' => 'fr']);
    $this->put("/admin/pages/{$page->id}", [
        'title' => 'Start', 'slug' => 'start', 'published' => true, 'blocks' => [$heading, $steps],
        'translations' => ['fr' => ['title' => 'Début', 'blocks' => [
            "{$heading['id']}.text" => 'Bienvenue', "{$steps['id']}.items.0.title" => 'Venez', 'gone.text' => 'dropped',
        ]]],
    ])->assertSessionHasNoErrors();
    $page->refresh();

    expect($page->translations['fr']['blocks'])->toHaveCount(2)
        ->and($page->translations['fr']['mark'])->toBe($page->wordsMark());

    app()->setLocale('fr');
    expect($page->shownBlocks())->toContain('Bienvenue')->toContain('Venez')->not->toContain('Welcome');

    // Changing the original words shows the translation as behind.
    app()->setLocale('en');
    $heading['props']['text'] = 'Hello';
    $this->put("/admin/pages/{$page->id}", ['title' => 'Start', 'slug' => 'start', 'published' => true, 'blocks' => [$heading, $steps]]);
    expect($page->refresh()->translations['fr']['mark'])->not->toBe($page->wordsMark());
});

it('keeps a translation current on a page without blocks', function () {
    $page = Page::create(['title' => 'Old', 'slug' => 'old', 'body' => '<p>Words</p>', 'published' => true]);

    expect($page->wordsMark())->toBe(sha1(implode("\0", ['Old', '', '<p>Words</p>'])));
});
