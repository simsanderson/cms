<?php

use App\Enums\Role;
use App\Models\Page;
use App\Models\Setting;
use App\Services\Companion\Tools;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Setting::saveGroup('translator', ['key' => 'k']));

test('people and orders are read, and changed only on the owner saying yes', function () {
    $waiting = person(Role::Member);
    $waiting->forceFill(['pending' => 'approval'])->save();
    $ask = ['action' => 'approve_person', 'values' => ['id' => $waiting->id], 'why' => 'They asked'];
    Http::fake(['openrouter.ai/*' => Http::sequence()->push(['choices' => [['message' => ['content' => '', 'tool_calls' => [
        ['id' => 'a', 'type' => 'function', 'function' => ['name' => 'ask_to', 'arguments' => json_encode($ask)]],
    ]]]]])]);
    $this->actingAs(person(Role::Owner, twoStep: true));

    $talk = $this->postJson('/admin/companion', ['message' => 'Approve them', 'on' => '/about'])->assertOk()->assertJsonPath('lines.0.text', 'Approve them')->json();
    $one = $this->postJson("/admin/companion/{$talk['id']}/step")->assertOk()->json('pending.0');
    expect($waiting->fresh()->pending)->toBe('approval');
    $this->postJson("/admin/companion/{$talk['id']}/decide", ['file' => $one['id'], 'apply' => true])->assertOk();
    expect($waiting->fresh()->pending)->toBeNull();

    $found = (new Tools(office: true))->run('find_people', ['search' => $waiting->name]);
    expect(json_encode($found))->not->toContain('password');
    // Never from another site, or anywhere but the owner's own conversation.
    expect(fn () => (new Tools)->run('find_people', []))->toThrow(RuntimeException::class);
});

test('it translates what is waiting', function () {
    Setting::saveGroup('languages', ['codes' => ['es']]);
    $page = Page::create(['title' => 'About', 'slug' => 'about', 'body' => '<p>Hello</p>', 'published' => true]);
    $tools = new Tools;
    $items = $tools->run('untranslated', ['language' => 'es'])['items'];
    expect($items)->toHaveKey("Page:{$page->id}:title");
    $tools->run('save_translations', ['language' => 'es', 'items' => ["Page:{$page->id}:title" => 'Nosotros', "Page:{$page->id}:body" => '<p>Hola</p>', "Page:{$page->id}:slug" => 'x']]);
    expect($page->fresh()->translations['es'])->toMatchArray(['title' => 'Nosotros', 'mark' => $page->wordsMark()])->not->toHaveKey('slug');
});

test('the owner has the companion on public pages and admin screens, and no one else', function () {
    $this->actingAs(person(Role::Owner, twoStep: true));
    $this->get('/shop')->assertSee('companion-open', false);
    $this->get('/admin/companion?panel=1&on=/shop')->assertOk();
    $this->actingAs(person(Role::Member))->get('/shop')->assertDontSee('companion-open', false);
});

test('applications and student questions are answered only on the owner saying yes', function () {
    $owner = person(Role::Owner, twoStep: true);
    $this->actingAs($owner);
    $student = person(Role::Member);
    $course = \App\Models\Course::create(['title' => 'Basics', 'slug' => 'basics', 'published' => true, 'approval' => true]);
    $application = \App\Models\Application::create(['user_id' => $student->id, 'course_id' => $course->id, 'status' => 'waiting', 'note' => 'Please']);
    $question = \App\Models\CourseQuestion::create(['course_id' => $course->id, 'user_id' => $student->id, 'name' => $student->name, 'body' => 'When?', 'staff' => false]);
    $office = app(\App\Services\Companion\Office::class);

    expect($office->read('list_applications', [])['applications'])->toHaveCount(1)
        ->and($office->read('list_questions', [])['questions'])->toHaveCount(1);
    $office->propose('approve_application', ['id' => $application->id]);
    expect($application->fresh()->status)->toBe('waiting');
    $office->carryOut('approve_application', ['id' => $application->id]);
    $office->carryOut('answer_question', ['id' => $question->id, 'answer' => 'Monday']);
    expect($application->fresh()->status)->toBe('approved')->and($question->fresh()->answered_at)->not->toBeNull();

    $id = (new Tools)->run('save_content', ['type' => 'newsletter', 'values' => ['subject' => 'News']])['id'];
    expect(\App\Models\Newsletter::find($id)->sent_at)->toBeNull();
});

test('publishing from the builder makes a draft page public', function () {
    $this->actingAs(person(Role::Owner, twoStep: true));
    $page = Page::create(['title' => 'New', 'slug' => 'new', 'blocks' => [], 'published' => false]);
    $this->put("/admin/pages/{$page->id}/blocks", ['blocks' => [], 'publish' => true])->assertRedirect();
    expect($page->fresh()->published)->toBeTrue();
});
