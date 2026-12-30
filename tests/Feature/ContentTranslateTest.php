<?php

use App\Models\Page;
use App\Services\ContentTranslator;
use App\Services\Languages;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;

test('one press puts untranslated pages into the other languages and leaves written wording alone', function () {
    Setting::saveGroup('translator', ['key' => 'test-key']);
    Setting::saveGroup('languages', ['on' => ['es']]);
    expect(array_keys(Languages::others()))->toBe(['es']);
    Http::fake(['openrouter.ai/*' => function ($request) {
        $asked = json_decode($request['messages'][1]['content'], true);

        return Http::response(['choices' => [['message' => ['content' => json_encode((object) array_map(fn ($text) => 'ES '.$text, $asked))]]]]);
    }]);
    $page = Page::create(['title' => 'About', 'slug' => 'about', 'body' => '<p>Hello</p>', 'published' => true]);
    $kept = Page::create(['title' => 'Help', 'slug' => 'help', 'published' => true, 'translations' => ['es' => ['title' => 'Ayuda']]]);

    [$saved, $left] = app(ContentTranslator::class)->missing(100);

    expect($saved)->toBeGreaterThan(1)->and($left)->toBe(0)
        ->and($page->fresh()->translations['es']['title'])->toBe('ES About')
        ->and($kept->fresh()->translations['es']['title'])->toBe('Ayuda');
});
