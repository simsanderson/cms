<?php

use App\Enums\Role;
use App\Models\AiChange;
use App\Models\AiConversation;
use App\Models\ApiKey;
use App\Models\Blog;
use App\Models\BlogEntry;
use App\Models\Page;
use App\Services\AiLog;
use App\Services\Custom;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    config(['cms.custom_path' => storage_path('framework/testing/custom')]);
    File::deleteDirectory(Custom::path());
});

afterEach(fn () => File::deleteDirectory(Custom::path()));

function mcp(string $key, string $method, array $params = [], array $headers = [])
{
    auth()->logout();

    return test()->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params],
        ['Authorization' => "Bearer $key"] + $headers);
}

function called(string $key, string $tool, array $arguments): array
{
    $result = mcp($key, 'tools/call', ['name' => $tool, 'arguments' => $arguments])->assertOk()->json('result');

    return ['failed' => $result['isError'], 'answer' => json_decode($result['content'][0]['text'], true)];
}

function names(string $key): array
{
    return array_column(mcp($key, 'tools/list')->assertOk()->json('result.tools'), 'name');
}

test('it opens to a key only, in both the older and the newer protocol', function () {
    $key = ApiKey::issue(person(Role::Editor), 'Laptop');

    mcp('cms_wrong', 'tools/list')->assertStatus(401);
    mcp($key, 'tools/list', [], ['Origin' => 'https://elsewhere.example'])->assertForbidden();
    $this->get('/api/mcp')->assertStatus(405);

    mcp($key, 'initialize', ['protocolVersion' => '2025-06-18'])->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18');
    $this->postJson('/api/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['Authorization' => "Bearer $key"])->assertStatus(202);
    mcp($key, 'resources/list')->assertOk()->assertJsonPath('error.code', -32601);

    $meta = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']];
    mcp($key, 'server/discover', $meta, ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'server/discover'])
        ->assertOk()->assertJsonPath('result.resultType', 'complete')->assertJsonPath('result.supportedVersions.0', '2026-07-28');
    mcp($key, 'tools/list', $meta)->assertStatus(400)->assertJsonPath('error.code', -32020);
});

test('a key does what its person may do and no more', function () {
    $editor = person(Role::Editor);
    $key = ApiKey::issue($editor, 'Laptop');

    expect(names($key))->toContain('save_content')->not->toContain('save_settings', 'write_file', 'read_file');
    expect(called($key, 'save_content', ['type' => 'product', 'values' => ['title' => 'Mug']])['failed'])->toBeTrue();
    mcp($key, 'tools/call', ['name' => 'write_file', 'arguments' => []])->assertJsonPath('error.code', -32602);

    $made = called($key, 'save_content', ['type' => 'page', 'values' => ['title' => 'Visit', 'slug' => 'visit']]);
    expect($made['failed'])->toBeFalse()->and(Page::where('slug', 'visit')->exists())->toBeTrue()
        ->and(AiChange::sole()->only('source', 'user_id'))->toBe(['source' => 'mcp', 'user_id' => $editor->id]);
    AiLog::undo(AiChange::sole());
    expect(Page::where('slug', 'visit')->exists())->toBeFalse();

    // A change of role counts at once.
    $editor->forceFill(['role' => Role::Member])->save();
    mcp($key, 'tools/list')->assertStatus(401);
});

test('a writer reaches only their own blog', function () {
    $writer = person(Role::Writer);
    $mine = Blog::create(['name' => 'Mine', 'slug' => 'mine', 'user_id' => $writer->id]);
    $theirs = Blog::create(['name' => 'Theirs', 'slug' => 'theirs']);
    $letter = BlogEntry::forceCreate(['blog_id' => $theirs->id, 'title' => 'Private', 'slug' => 'private', 'written_on' => '2026-01-01']);
    $key = ApiKey::issue($writer, 'Phone');

    expect(names($key))->toBe(['list_content', 'read_content', 'save_content']);
    expect(called($key, 'list_content', ['type' => 'blog'])['answer']['records'])->toHaveCount(1);
    expect(called($key, 'read_content', ['type' => 'blog_entry', 'id' => $letter->id])['failed'])->toBeTrue();
    expect(called($key, 'save_content', ['type' => 'blog_entry', 'values' => ['blog_id' => $theirs->id, 'title' => 'No', 'slug' => 'no']])['failed'])->toBeTrue();
    expect(called($key, 'save_content', ['type' => 'page', 'values' => ['title' => 'No', 'slug' => 'no']])['failed'])->toBeTrue();
    expect(called($key, 'save_content', ['type' => 'blog_entry', 'values' => ['blog_id' => $mine->id, 'title' => 'Hello', 'slug' => 'hello']])['failed'])->toBeFalse();
});

test('the owner with two-step reaches everything, and code still waits for a yes', function () {
    $owner = person(Role::Owner, twoStep: true);
    $key = ApiKey::issue($owner, 'Desktop');

    expect(names($key))->toContain('save_settings', 'write_file');
    $answer = called($key, 'write_file', ['path' => 'custom/routes.php', 'contents' => '<?php', 'why' => 'A page']);
    expect($answer['answer'])->toHaveKey('waiting')->and(is_file(Custom::path('routes.php')))->toBeFalse()
        ->and(AiConversation::sole()->pending)->toHaveCount(1);

    $talk = AiConversation::sole();
    $this->actingAs($owner)->postJson("/admin/companion/{$talk->id}/decide", ['file' => $talk->pending[0]['id'], 'apply' => true])->assertOk();
    expect(is_file(Custom::path('routes.php')))->toBeTrue();
});

test('keys are made with the password, deleted by their owner, and end with the password', function () {
    $editor = person(Role::Editor);
    $this->actingAs($editor);

    $this->post('/admin/profile/ai-keys', ['name' => 'Laptop', 'password' => 'wrong'])->assertSessionHasErrors('password');
    $this->post('/admin/profile/ai-keys', ['name' => 'Laptop', 'password' => 'password'])->assertSessionHas('new_key');
    expect(ApiKey::sole()->key_hash)->toBe(ApiKey::hash(session('new_key')));

    $this->actingAs(person(Role::Editor))->delete('/admin/profile/ai-keys/'.ApiKey::sole()->id)->assertNotFound();
    $this->actingAs($editor)->put('/admin/user/password', ['current_password' => 'password', 'password' => 'another-long-password', 'password_confirmation' => 'another-long-password']);
    expect(ApiKey::count())->toBe(0);

    $this->actingAs(person(Role::Member))->post('/admin/profile/ai-keys', ['name' => 'x', 'password' => 'password']);
    expect(ApiKey::count())->toBe(0);
});
