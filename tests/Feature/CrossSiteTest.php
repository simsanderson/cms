<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Media;
use App\Models\Order;
use App\Models\Program;
use App\Services\StringCatalog;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function sentCourse(array $more = []): array
{
    return $more + [
        'id' => 5, 'title' => 'Grief', 'slug' => 'grief', 'members' => true, 'price' => 2500, 'currency' => 'USD', 'months' => 6, 'in_order' => true,
        'lessons' => [
            ['id' => 11, 'title' => 'One', 'body' => '<p>Read</p>', 'published' => true, 'position' => 1,
                'documents' => [['path' => '/shared-file/1?signature=x', 'key' => 'abc', 'name' => 'Notes.pdf']]],
            ['id' => 12, 'title' => 'Two', 'published' => true, 'position' => 2],
        ],
        'works' => [['id' => 21, 'lesson' => 11, 'kind' => 'test', 'title' => 'Check', 'pass_mark' => 70, 'published' => true, 'position' => 1,
            'questions' => [['id' => 'q1', 'q' => 'What helps most?', 'type' => 'one', 'options' => ['Time', 'Hope'], 'right' => [1]]]]],
    ];
}

test('a sent course arrives as a draft with its lessons and tests, and sending again keeps what is this site’s own', function () {
    Storage::fake('uploads');
    Storage::fake('local');
    $from = siteNamed('caller');
    $this->withToken('caller')->postJson('/api/courses', sentCourse())->assertForbidden();
    $from->update(['may_send_content' => true]);
    Http::fake(['https://caller.test/shared-file/*' => Http::response("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")]);

    $this->withToken('caller')->postJson('/api/courses', sentCourse())->assertOk()->assertJson(['missing' => false, 'unpriced' => false]);
    $course = Course::sole();
    $lesson = $course->lessons()->where('source_id', 11)->sole();
    expect($course->only('published', 'price', 'months', 'in_order', 'audience'))->toBe(['published' => false, 'price' => 2500, 'months' => 6, 'in_order' => true, 'audience' => 'members'])
        ->and($course->lessons()->count())->toBe(2)->and($lesson->files)->toBe([Media::sole()->id])->and(Media::sole()->disk)->toBe('local')
        ->and($course->works()->sole()->lesson_id)->toBe($lesson->id)
        ->and(app(StringCatalog::class)->all())->toHaveKey('What helps most?');

    $course->update(['published' => true, 'price' => 3000, 'slug' => 'loss']);
    $mine = $course->lessons()->create(['title' => 'Ours', 'position' => 9]);
    $again = sentCourse(['title' => 'Grief and loss', 'price' => 9900, 'works' => []]);
    array_pop($again['lessons']);
    $this->withToken('caller')->postJson('/api/courses', $again)->assertOk();

    expect($course->fresh()->only('title', 'published', 'price', 'slug'))->toBe(['title' => 'Grief and loss', 'published' => true, 'price' => 3000, 'slug' => 'loss'])
        // What is no longer sent is off show, not gone, and what was added here stays.
        ->and($course->lessons()->where('source_id', 12)->sole()->published)->toBeFalse()->and($mine->fresh()->published)->toBeTrue()
        ->and($course->works()->sole()->published)->toBeFalse()->and(Media::count())->toBe(1);

    $this->withToken('caller')->postJson('/api/programs', ['id' => 3, 'title' => 'Certificate', 'slug' => 'cert', 'courses' => [5], 'price' => 10000, 'currency' => 'EUR'])
        ->assertOk()->assertJson(['unpriced' => true]);
    expect(Program::sole()->courses()->pluck('courses.id')->all())->toBe([$course->id])->and(Program::sole()->price)->toBeNull();
});

test('a course and a program are sent to a connected site from their lists', function () {
    $site = siteNamed('other');
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'all', 'published' => true]);
    $course->lessons()->create(['title' => 'One', 'position' => 1]);
    $program = Program::create(['title' => 'Certificate', 'slug' => 'cert', 'audience' => 'all']);
    $program->courses()->attach($course, ['position' => 0]);
    $this->actingAs(person(Role::Owner, twoStep: true));
    Http::fake(['*' => Http::response(['id' => 1, 'missing' => false, 'unpriced' => false])]);

    $this->get('/admin/courses')->assertInertia(fn ($list) => $list->where('rows.0.actions.2.label', 'Send to sites'));
    $this->post("/admin/courses/{$course->id}/send", ['sites' => [$site->id]])->assertSessionHasNoErrors();
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/courses') && $request['lessons'][0]['title'] === 'One');
    $this->post("/admin/programs/{$program->id}/send", ['sites' => [$site->id]]);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/api/programs') && $request['courses'] === [$course->id]);
});

test('orders are seen across sites only where the site allows it', function () {
    Mail::fake();
    $from = siteNamed('caller');
    $order = Order::create(['token' => str_repeat('a', 40), 'name' => 'Near Buyer', 'email' => 'near@example.test', 'language' => 'en', 'status' => 'paid', 'currency' => 'USD', 'subtotal' => 500, 'shipping' => 0, 'total' => 500]);
    $order->items()->create(['title' => 'Book', 'kind' => 'physical', 'price' => 500, 'quantity' => 1]);

    $this->withToken('caller')->getJson('/api/orders')->assertForbidden();
    $from->update(['may_see_orders' => true]);
    $this->withToken('caller')->getJson('/api/orders?search=near')->assertOk()->assertJsonPath('orders.0.name', 'Near Buyer')->assertJsonMissingPath('orders.0.email');
    $this->withToken('caller')->getJson('/api/orders?search=nobody')->assertJsonCount(0, 'orders');

    $this->actingAs(person(Role::Owner, twoStep: true));
    Http::fake(['*/api/orders*' => Http::response(['orders' => [['id' => 9, 'number' => '1009', 'date' => now()->subDay()->toIso8601String(), 'name' => 'Far Buyer', 'what' => 'Course', 'total' => 2500, 'currency' => 'USD', 'status' => 'sent']], 'last' => 1])]);
    $this->get('/admin/orders/all')->assertInertia(fn ($list) => $list->where('rows.0.cells.name', 'Near Buyer')->where('rows.1.cells.name', 'Far Buyer')->where('rows.1.cells.status', 'Sent'));
    $this->get("/admin/connected-sites/{$from->id}/orders")->assertInertia(fn ($list) => $list->where('rows.0.cells.total', '$25.00'));
    $this->actingAs(person(Role::Editor, twoStep: true))->get('/admin/orders/all')->assertForbidden();
});
