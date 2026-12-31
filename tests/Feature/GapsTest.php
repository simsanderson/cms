<?php

use App\Models\AiChange;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Services\AiLog;
use App\Services\Companion\Content;
use App\Enums\Role;
use App\Support\Told;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

test('staff messages go to who the site chose, and to everyone who may where it chose nobody', function () {
    $one = person(Role::Admin);
    $two = person(Role::Admin);
    $may = collect([$one, $two]);

    expect(Told::who('payments', $may)[0])->toHaveCount(2);

    $this->actingAs($one)->post('/admin/settings/told', ['kinds' => ['payments' => ['notify' => [$two->id], 'emails' => 'books@example.com']]])->assertSessionHasNoErrors();

    [$people, $addresses] = Told::who('payments', $may);
    expect($people->pluck('id')->all())->toBe([$two->id])->and($addresses)->toBe(['books@example.com']);
});

test('an old address leads to what took its place, and the sitemap lists only what anyone may read', function () {
    Page::create(['title' => 'Team', 'slug' => 'team', 'published' => true, 'audience' => 'all']);
    Page::create(['title' => 'Inside', 'slug' => 'inside', 'published' => true, 'audience' => 'members']);

    $this->get('/about-us/team')->assertRedirect(url('/team'))->assertStatus(301);
    $this->get('/nothing/here')->assertNotFound();
    $this->get('/sitemap.xml')->assertOk()->assertSee(url('team'))->assertDontSee(url('inside'));

    $this->actingAs(person(Role::Admin))->post('/admin/settings/redirects', ['list' => 'https://old.example.org/staff/ /team'])->assertSessionHasNoErrors();
    expect(Setting::group('redirects')['list'])->toBe(['staff' => '/team']);
    $this->get('/staff')->assertRedirect(url('/team'));
});

test('a WordPress post comes over with its section and writer', function () {
    Http::fake([
        'https://old.example.org/wp-json/wp/v2/posts*' => Http::response([['id' => 5, 'slug' => 'spring', 'title' => ['rendered' => 'Spring'], 'content' => ['rendered' => '<p>It came.</p>'], 'excerpt' => ['rendered' => '<p>Came</p>'], 'date_gmt' => '2026-03-01T10:00:00', 'modified_gmt' => '2026-03-01T10:00:00', 'categories' => [2], 'author' => 1, 'featured_media' => 0]]),
        'https://old.example.org/wp-json/wp/v2/categories*' => Http::response([['id' => 2, 'name' => 'News', 'slug' => 'news']]),
        'https://old.example.org/wp-json/wp/v2/users*' => Http::response([['id' => 1, 'name' => 'Pat', 'slug' => 'pat']]),
        '*' => Http::response([]),
    ]);

    $import = app(App\Services\WordPressImport::class)->from('https://old.example.org');
    expect($import->posts())->toBe(['added' => 1, 'had' => 0])->and($import->posts())->toBe(['added' => 0, 'had' => 1]);

    $post = Post::where('slug', 'spring')->first();
    expect([$post->section->name, $post->byline->name, $post->excerpt])->toBe(['News', 'Pat', 'Came']);
});

test('a lesson sits under its part, and the AI can make a term but not a test without questions', function () {
    $course = Course::create(['title' => 'Basics', 'slug' => 'basics', 'published' => true, 'audience' => 'all']);
    Lesson::make(['title' => 'First', 'part' => 'Week 1', 'published' => true, 'position' => 1])->forceFill(['course_id' => $course->id])->save();

    $this->get('/courses/basics')->assertSee('Week 1');

    Content::save('term', null, ['name' => 'Fall', 'starts_on' => '2027-09-01', 'ends_on' => '2027-12-01']);
    expect(App\Models\Term::count())->toBe(1);

    expect(fn () => Content::save('assignment', null, ['course_id' => $course->id, 'kind' => 'test', 'title' => 'Quiz', 'pass_mark' => 50]))->toThrow(Exception::class);
});

test('what the AI only did is listed and cannot be taken back', function () {
    AiLog::did('Mark order 1 as sent', 'companion', fn () => null);

    $change = AiChange::first();
    expect(AiLog::undo($change))->toBe(['undone' => 0, 'skipped' => 0]);
    $this->actingAs(person(Role::Owner))->get('/admin/ai-changes')->assertOk();
});

test('a refund goes through PayPal, in part and then in full, and never more than was taken', function () {
    Setting::saveGroup('paypal', ['client_id' => 'id', 'secret' => 'shh', 'mode' => 'sandbox']);
    Http::fake(['*/oauth2/token' => Http::response(['access_token' => 't', 'expires_in' => 3600]), '*/refund' => Http::response(['status' => 'COMPLETED'])]);
    $order = App\Models\Order::forceCreate(['token' => str_repeat('a', 40), 'status' => 'paid', 'name' => 'Pat', 'email' => 'pat@example.com', 'currency' => 'USD', 'subtotal' => 1000, 'shipping' => 0, 'total' => 1000, 'capture' => 'CAP1', 'live' => false, 'language' => 'en']);
    $admin = person(Role::Admin);

    $this->actingAs($admin)->post("/admin/orders/{$order->id}/refund", ['amount' => '12.00'])->assertSessionHasErrors('amount');
    $this->actingAs($admin)->post("/admin/orders/{$order->id}/refund", ['amount' => '4.00'])->assertSessionHasNoErrors();
    expect($order->fresh()->only('refunded', 'money_back', 'status'))->toBe(['refunded' => 400, 'money_back' => 'part', 'status' => 'paid']);

    $this->actingAs($admin)->post("/admin/orders/{$order->id}/refund", ['amount' => '6.00'])->assertSessionHasNoErrors();
    expect($order->fresh()->only('refunded', 'money_back', 'status'))->toBe(['refunded' => 1000, 'money_back' => 'all', 'status' => 'cancelled']);

    $this->actingAs(person(Role::Editor))->post("/admin/orders/{$order->id}/refund", ['amount' => '1.00'])->assertForbidden();
});

test('export files are imported only on a test site, and are removed afterwards', function () {
    // A real file: a faked one is held open by the test, and Windows will not delete an open file.
    $file = function () {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'csv'), "id,total,timestamp,status\n1,10,2026-01-01 10:00:00,success\n");

        return new Illuminate\Http\UploadedFile($path, 'orders.csv', 'text/csv', null, true);
    };
    $this->withoutDefer();
    $owner = person(Role::Owner);

    $this->actingAs($owner)->post('/admin/settings/migration/upload', ['kind' => 'payments', 'file' => $file()])->assertSessionHasErrors('file');

    Setting::saveGroup('copy', ['on' => true]);
    $this->actingAs($owner)->post('/admin/settings/migration/upload', ['kind' => 'payments', 'file' => $file(), 'timezone' => 'UTC'])->assertRedirect()->assertSessionHasNoErrors();

    expect(implode(' ', Setting::group('migration')['lines']))->toContain('added 1')
        ->and(Illuminate\Support\Facades\File::allFiles(storage_path('app/imports'), true))->toBe([]);
});

test('the events page has its own heading, finds events and looks back', function () {
    $make = fn (string $title, $at) => App\Models\Event::create(['title' => $title, 'slug' => Illuminate\Support\Str::slug($title), 'starts_at' => $at, 'timezone' => 'UTC', 'audience' => 'all', 'published' => true, 'party' => 1]);
    $make('Summer Camp', now()->addMonth());
    $make('Old Retreat', now()->subMonth());

    $this->actingAs(person(Role::Admin))->post('/admin/events/heading', ['title' => 'Training Events'])->assertSessionHasNoErrors();

    $this->get('/events')->assertSee('Training Events')->assertSee('Summer Camp')->assertDontSee('Old Retreat');
    $this->get('/events?past=1')->assertSee('Old Retreat')->assertDontSee('Summer Camp');
    $this->get('/events?q=nothing-here')->assertDontSee('Summer Camp')->assertSee('No events match that.');
});
