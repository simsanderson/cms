<?php

use App\Enums\Role;
use App\Models\Byline;
use App\Models\Post;
use App\Models\Section;

test('a paper has sections, bylines, a front page and a feed', function () {
    $this->actingAs(person(Role::Editor))->post('/admin/sections', ['name' => 'Local news', 'position' => 1])->assertSessionHasNoErrors();
    $this->post('/admin/bylines', ['name' => 'Ann Writer', 'about' => 'Covers the town.'])->assertSessionHasNoErrors();
    $section = Section::sole();
    $byline = Byline::sole();
    $this->post('/admin/posts', ['title' => 'Bridge opens', 'slug' => 'bridge', 'published' => true, 'audience' => 'all', 'section_id' => $section->id, 'byline_id' => $byline->id])->assertSessionHasNoErrors();
    auth()->logout();

    $this->get('/blog/bridge')->assertSee('By Ann Writer')->assertSee('/blog/section/local-news', false);
    $this->get('/blog/section/local-news')->assertOk()->assertSee('Bridge opens');
    $this->get('/blog/by/ann-writer')->assertOk()->assertSee('Covers the town.')->assertSee('Bridge opens');
    $this->get('/feed')->assertOk()->assertSee('<dc:creator>Ann Writer</dc:creator>', false);
    $this->get('/blog/section/local-news/feed')->assertOk()->assertSee('Bridge opens');
    \App\Models\Page::create(['title' => 'Home', 'slug' => 'home', 'is_home' => true, 'published' => true, 'blocks' => \App\Blocks\Blocks::clean([['type' => 'news-front']])]);
    $this->get('/')->assertSee('Bridge opens')->assertDontSee('Nothing has been posted');
});

test('a post set for later is not shown until its time', function () {
    $post = Post::create(['title' => 'Tomorrow story', 'slug' => 'later', 'published' => true, 'published_at' => now()->addDay(), 'audience' => 'all']);

    $this->get('/blog/later')->assertNotFound();
    $this->get('/blog')->assertDontSee('Tomorrow story');
    $this->get('/feed')->assertDontSee('Tomorrow story');
    $this->get('/search?q=tomorrow')->assertDontSee('/blog/later', false);

    $this->travel(2)->days();
    $this->get('/blog/later')->assertOk();
    $this->get('/blog')->assertSee('Tomorrow story');
});
