<?php

use App\Enums\Role;
use App\Models\AiChange;
use App\Models\AiConversation;
use App\Models\Page;
use App\Models\Setting;
use App\Services\AiLog;
use App\Services\Companion\Content;
use App\Services\Companion\Tools;
use App\Services\Custom;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['cms.custom_path' => storage_path('framework/testing/custom')]);
    File::deleteDirectory(Custom::path());
    Setting::saveGroup('translator', ['key' => 'k']);
});

afterEach(fn () => File::deleteDirectory(Custom::path()));

function calls(array ...$tools): array
{
    return ['choices' => [['message' => ['content' => '', 'tool_calls' => collect($tools)->map(fn (array $one, int $i) => [
        'id' => "call-$i-".uniqid(), 'type' => 'function', 'function' => ['name' => $one[0], 'arguments' => json_encode($one[1])],
    ])->all()]]]];
}

test('a request is carried out step by step, logged, and can be undone', function () {
    Http::fake(['openrouter.ai/*' => Http::sequence()
        ->push(calls(['save_content', ['type' => 'page', 'values' => ['title' => 'Visit us', 'slug' => 'visit', 'body' => '<p>Sundays.</p>', 'published' => true]]], ['write_file', ['path' => 'custom/site.css', 'contents' => 'h1{color:red}', 'why' => 'Red headings']]))
        ->push(['choices' => [['message' => ['content' => 'I made the page.']]]])]);
    $this->actingAs(person(Role::Owner, twoStep: true));

    $talk = $this->postJson('/admin/companion', ['message' => 'Make a visit page'])->assertOk()->json();
    $this->postJson("/admin/companion/{$talk['id']}/step")->assertOk()->assertJsonPath('working', true);
    $this->postJson("/admin/companion/{$talk['id']}/step")->assertOk()->assertJsonPath('working', false);

    expect(Page::where('slug', 'visit')->exists())->toBeTrue()->and(AiChange::sole()->summary)->toBe('Make a visit page');
    auth()->logout();
    $this->get('/visit')->assertSee('Sundays.')->assertSee('h1{color:red}', false);

    AiLog::undo(AiChange::sole());
    expect(Page::where('slug', 'visit')->exists())->toBeFalse()->and(is_file(Custom::path('site.css')))->toBeFalse();
});

test('code waits for the owner, and code that fails is turned off', function () {
    Http::fake(['openrouter.ai/*' => Http::sequence()
        ->push(calls(['write_file', ['path' => 'custom/routes.php', 'contents' => "<?php\n\\Illuminate\\Support\\Facades\\Route::get('/hello', fn () => 'hello there');", 'why' => 'A hello page']]))
        ->push(['choices' => [['message' => ['content' => 'Waiting for you.']]]])]);
    $this->actingAs(person(Role::Owner, twoStep: true));
    $talk = $this->postJson('/admin/companion', ['message' => 'Add a hello page'])->json();
    $file = $this->postJson("/admin/companion/{$talk['id']}/step")->json('pending.0');
    expect(is_file(Custom::path('routes.php')))->toBeFalse();

    $this->postJson("/admin/companion/{$talk['id']}/decide", ['file' => $file['id'], 'apply' => true])->assertOk()->assertJsonCount(0, 'pending');
    $this->get('/custom/hello')->assertOk()->assertSee('hello there');

    File::put(Custom::path('boot.php'), "<?php\nnothing_of_this_name();");
    $this->get('/blog')->assertOk();
    expect(Custom::off())->toContain('nothing_of_this_name');
});

test('it is kept from people, keys, the program\'s files and code that will not parse', function () {
    $tools = new Tools;
    expect(fn () => $tools->run('list_content', ['type' => 'user']))->toThrow(RuntimeException::class)
        ->and(fn () => $tools->run('read_settings', ['group' => 'paypal']))->toThrow(RuntimeException::class)
        ->and(fn () => $tools->run('read_file', ['path' => 'site.php']))->toThrow(RuntimeException::class)
        ->and(fn () => $tools->run('read_file', ['path' => 'app/../site.php']))->toThrow(RuntimeException::class)
        ->and(fn () => Custom::check('app/Models/User.php', '<?php'))->toThrow(RuntimeException::class)
        ->and(fn () => Custom::check('custom/boot.php', '<?php if ('))->toThrow(RuntimeException::class)
        ->and(fn () => Custom::check('custom/views/blog/show.blade.php', '@if (true) <p>no end</p>'))->toThrow(RuntimeException::class)
        ->and(fn () => Content::save('page', null, ['title' => 'x', 'slug' => 'admin']))->toThrow(RuntimeException::class)
        ->and(fn () => Content::delete('course', 1))->toThrow(RuntimeException::class);

    $this->actingAs(person(Role::Owner))->postJson('/admin/companion', ['message' => 'hi'])->assertForbidden();
    $this->actingAs(person(Role::Admin, twoStep: true))->get('/admin/companion')->assertForbidden();
    expect(AiConversation::count())->toBe(0);
});

test('across a circle, each site does its own work and keeps its own log', function () {
    $site = siteNamed('Second');
    $circle = \App\Models\Circle::create(['name' => 'Both']);
    $circle->sites()->attach($site);
    Http::fake([
        'openrouter.ai/*' => Http::sequence()
            ->push(calls(['save_content', ['type' => 'page', 'site' => 'Second', 'values' => ['title' => 'News', 'slug' => 'news']]]))
            ->push(['choices' => [['message' => ['content' => 'Done.']]]]),
        '*/api/companion' => Http::response(['result' => ['saved' => true, 'id' => 7], 'pending' => []]),
    ]);
    $this->actingAs(person(Role::Owner, twoStep: true));
    $talk = $this->postJson('/admin/companion', ['message' => 'Add news there', 'circle' => $circle->id])->json();
    $this->postJson("/admin/companion/{$talk['id']}/step")->assertOk();

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/companion') && $request['tool'] === 'save_content' && data_get($request->data(), 'input.values.slug') === 'news' && data_get($request->data(), 'input.site') === null);
    // Nothing changed here.
    expect(Page::where('slug', 'news')->exists())->toBeFalse()->and(AiChange::count())->toBe(0);
});

test('another site\'s companion is let in only when allowed, and what it does is logged', function () {
    $site = siteNamed('Head');
    $ask = fn (string $tool, array $input, bool $approved = false) => $this->withToken('Head')->postJson('/api/companion', ['tool' => $tool, 'input' => (object) $input, 'ref' => '1-1', 'ask' => 'Add news', 'approved' => $approved]);

    $ask('list_content', ['type' => 'page'])->assertForbidden();
    $site->update(['may_run_companion' => true]);

    $ask('save_content', ['type' => 'page', 'values' => ['title' => 'News', 'slug' => 'news', 'body' => '<p>Hi</p>']])->assertOk()->assertJsonPath('result.saved', true);
    $ask('save_content', ['type' => 'page', 'values' => ['title' => 'More', 'slug' => 'more']])->assertOk();
    expect(AiChange::sole()->summary)->toBe('From Head: Add news')->and(AiChange::sole()->steps()->count())->toBe(2);

    $code = ['path' => 'custom/routes.php', 'contents' => '<?php', 'why' => 'x'];
    $ask('write_file', $code)->assertOk()->assertJsonPath('pending.0.path', 'custom/routes.php');
    expect(is_file(Custom::path('routes.php')))->toBeFalse();
    $ask('write_file', $code, true)->assertOk();
    expect(is_file(Custom::path('routes.php')))->toBeTrue();
    $ask('list_content', ['type' => 'user'])->assertOk()->assertJsonStructure(['result' => ['error']]);
});
