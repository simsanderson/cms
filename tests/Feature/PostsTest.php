<?php

use App\Enums\Role;
use App\Models\Post;

test('a post is listed on the blog once published, dated from then', function () {
    $this->actingAs(person(Role::Editor));

    $this->post('/admin/posts', ['title' => 'Big News', 'slug' => 'big-news', 'body' => '<p>It happened</p>', 'published' => false])
        ->assertSessionHasNoErrors();

    auth()->logout();
    $this->get('/blog')->assertOk()->assertDontSee('Big News');
    $this->get('/blog/big-news')->assertNotFound();

    $post = Post::sole();
    $post->update(['published' => true]);
    $date = $post->published_at;
    $post->update(['title' => 'Bigger News']);

    expect($post->published_at->equalTo($date))->toBeTrue();
    $this->get('/blog')->assertSee('Bigger News');
    $this->get('/blog/big-news')->assertOk()->assertSee('It happened');
});
