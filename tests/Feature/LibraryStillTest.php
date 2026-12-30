<?php

use App\Models\Video;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('a video shows a picture the site keeps, without giving away its address', function () {
    Storage::fake('local');
    Http::fake(['i.ytimg.com/*' => Http::response('jpeg', 200, ['Content-Type' => 'image/jpeg'])]);
    Video::create(['title' => 'On hope', 'slug' => 'hope', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'published' => true]);
    Video::create(['title' => 'Not yet', 'slug' => 'draft', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'published' => false]);

    $this->get('/library')->assertOk()->assertSee('/library/hope/still', false)->assertDontSee('dQw4w9WgXcQ', false);
    $this->get('/library/hope/still')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get('/library/hope/still')->assertOk();
    $this->get('/library/draft/still')->assertNotFound();
    Http::assertSentCount(1);
});
