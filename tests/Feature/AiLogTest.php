<?php

use App\Enums\Role;
use App\Models\AiChange;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Translation;
use App\Services\AiLog;
use Illuminate\Support\Facades\Http;

test('what the AI makes, changes and removes is all put back', function () {
    $kept = Post::create(['title' => 'As it was', 'slug' => 'kept', 'published' => true, 'audience' => 'all']);
    $gone = Post::create(['title' => 'To be removed', 'slug' => 'gone', 'published' => true, 'audience' => 'all']);

    AiLog::record('Reworked the posts', 'companion', function () use ($kept, $gone) {
        $kept->update(['title' => 'Rewritten']);
        $gone->delete();
        Post::create(['title' => 'Made up', 'slug' => 'made', 'audience' => 'all']);
        AiLog::write('storage/app/ai-check.txt', 'new file');
    });

    $change = AiChange::sole();
    expect($change->steps()->count())->toBe(4)->and(Post::where('slug', 'made')->exists())->toBeTrue();
    // Nothing of the content is readable in the log itself.
    expect($change->steps()->first()->after)->not->toContain('Rewritten');

    $this->actingAs(person(Role::Owner, twoStep: true));
    $this->get("/admin/ai-changes/{$change->id}")->assertOk()->assertSee('Rewritten');
    $this->post("/admin/ai-changes/{$change->id}/undo")->assertRedirect();

    expect($kept->refresh()->title)->toBe('As it was')
        ->and(Post::find($gone->id)?->title)->toBe('To be removed')
        ->and(Post::where('slug', 'made')->exists())->toBeFalse()
        ->and(is_file(storage_path('app/ai-check.txt')))->toBeFalse();
});

test('what someone changed afterwards is left alone unless they insist', function () {
    $post = Post::create(['title' => 'Original', 'slug' => 'one', 'published' => true, 'audience' => 'all']);
    AiLog::record('Renamed it', 'companion', fn () => $post->update(['title' => 'By the AI']));
    $post->update(['title' => 'By a person']);
    $change = AiChange::sole();

    $this->actingAs(person(Role::Owner, twoStep: true))->post("/admin/ai-changes/{$change->id}/undo");
    expect($post->refresh()->title)->toBe('By a person');

    $this->post("/admin/ai-changes/{$change->id}/undo?regardless=1");
    expect($post->refresh()->title)->toBe('Original');
});

test('translating the missing wording is logged and can be undone', function () {
    Setting::saveGroup('translator', ['key' => 'k']);
    Setting::saveGroup('languages', ['added' => ['es'], 'site' => 'en']);
    Translation::put('en', 'A line only this site has', 'A line only this site has');
    Http::fake(['openrouter.ai/*' => function ($request) {
        $asked = json_decode($request['messages'][1]['content'], true);

        return Http::response(['choices' => [['message' => ['content' => json_encode((object) array_map(fn (string $text) => "ES $text", $asked))]]]]);
    }]);

    $this->actingAs(person(Role::Owner, twoStep: true))->post('/admin/translations/missing');
    expect(Translation::where('locale', 'es')->count())->toBeGreaterThan(0);

    $this->post('/admin/ai-changes/'.AiChange::sole()->id.'/undo');
    expect(Translation::where('locale', 'es')->count())->toBe(0);
});

test('only the owner sees the AI\'s changes, and it cannot write outside the site', function () {
    $this->actingAs(person(Role::Admin))->get('/admin/ai-changes')->assertForbidden();

    expect(fn () => AiLog::record('x', 'companion', fn () => AiLog::write('../outside.txt', 'x')))->toThrow(RuntimeException::class);
    expect(AiChange::count())->toBe(0);
});
