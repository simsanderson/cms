<?php

use App\Blocks\Blocks;

test('files are listed under a name that folds, and only safe addresses are kept', function () {
    [$block] = Blocks::clean([['id' => 'aaaaaaaaaa', 'type' => 'downloads', 'props' => ['title' => 'Books', 'items' => [
        ['name' => 'First', 'file' => '/private/1/file'], ['name' => 'Bad', 'file' => 'javascript:alert(1)'],
    ]]]]);

    expect($block['props']['items'])->toBe([['name' => 'First', 'file' => '/private/1/file'], ['name' => 'Bad', 'file' => '']]);

    App\Models\Page::create(['title' => 'Handouts', 'slug' => 'handouts', 'published' => true, 'blocks' => [$block]]);

    $this->get('/handouts')->assertOk()->assertSee('Books')->assertSee('2 files')->assertSee('href="/private/1/file"', false)->assertDontSee('javascript:alert', false);
});
