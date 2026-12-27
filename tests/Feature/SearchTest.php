<?php

use App\Enums\Role;
use App\Models\Page;
use App\Models\Post;

function written(string $title, array $more = []): Page
{
    static $n = 0;

    return Page::create(array_merge(['title' => $title, 'slug' => 'found-'.++$n, 'published' => true, 'body' => '<p>Words</p>'], $more));
}

it('finds pages and posts by their words, blocks and all', function () {
    written('Alphapage', ['body' => '<p>Every <b>Friday</b> evening</p>']);
    written('Bravopage', ['body' => '', 'blocks' => [['id' => 'head-one', 'type' => 'heading', 'props' => ['text' => 'A Friday supper'], 'style' => []]]]);
    Post::create(['title' => 'Charliepage', 'slug' => 'news', 'body' => '<p>Come on friday</p>', 'published' => true, 'published_at' => now()]);
    written('Zebrapage');

    $this->get('/search?q=friday')->assertOk()->assertSee('Alphapage')->assertSee('Bravopage')->assertSee('Charliepage')->assertDontSee('Zebrapage');
    $this->get('/search?q=friday+supper')->assertSee('Bravopage')->assertDontSee('Alphapage');
});

it('shows nothing that is a draft or kept from the reader', function () {
    written('Deltapage', ['published' => false, 'body' => 'secretword']);
    written('Echopage', ['audience' => 'members', 'body' => 'secretword']);

    $this->get('/search?q=secretword')->assertDontSee('Echopage')->assertDontSee('Deltapage');
    $this->actingAs(person(Role::Member))->get('/search?q=secretword')->assertSee('Echopage')->assertDontSee('Deltapage');
});

it('searches in the language of the reader, ignoring accents', function () {
    written('Gatherings', ['body' => 'We gather', 'translations' => ['es' => ['title' => 'Reuniones', 'body' => 'La reunión es el viernes']]]);

    $this->withUnencryptedCookie('locale', 'es')->get('/search?q=reunion')->assertSee('Reuniones');
    $this->withUnencryptedCookie('locale', 'en')->get('/search?q=reunion')->assertDontSee('Reuniones')->assertDontSee('Gatherings');
});

it('takes odd input without trouble', function () {
    written('Plain');

    $this->get('/search')->assertOk();
    $this->get('/search?q[]=x')->assertOk();
    $this->get('/search?q=%25')->assertOk()->assertDontSee('Plain');
    $this->get('/search?q=<script>')->assertOk()->assertDontSee('<script>x', false);
});
