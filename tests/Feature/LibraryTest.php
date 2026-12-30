<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\LibrarySubscription;
use App\Models\Media;
use App\Models\MemberLevel;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Setting;
use App\Models\Video;
use App\Services\Enrollment;
use App\Services\Library;
use App\Services\Progress;
use App\Services\Subscriptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function video(array $more = []): Video
{
    return Video::create($more + ['title' => 'On hope', 'slug' => 'hope', 'topic' => 'Grief', 'speaker' => 'A. Speaker', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'published' => true]);
}

test('the library lists by topic and speaker, and only those who have it can play', function () {
    video();
    video(['title' => 'Unfinished', 'slug' => 'draft', 'published' => false]);
    video(['title' => 'On anger', 'slug' => 'anger', 'topic' => 'Anger', 'speaker' => 'B. Other']);

    // Without the library: the contents are listed, but nothing opens them.
    $this->get('/library')->assertOk()->assertSee('for those who have it')->assertSee('On hope')->assertDontSee('/library/hope"', false)->assertDontSee('/library/hope>', false);
    $this->get('/library/hope')->assertRedirect('/library');
    $this->get('/search?q=hope')->assertOk()->assertDontSee('On hope');

    $level = MemberLevel::create(['name' => 'Viewers', 'rank' => 1, 'library' => true]);
    $user = person(Role::Member);
    $user->update(['member_level_id' => $level->id]);
    $this->actingAs($user)->get('/search?q=hope')->assertSee('On hope');
    $this->get('/library')->assertSee('/library/hope>', false);

    $this->get('/library')->assertOk()->assertSeeInOrder(['On anger', 'On hope'])->assertDontSee('Unfinished');
    video(['title' => 'Hope again', 'slug' => 'again', 'topic' => 'Grief']);
    $this->get('/library')->assertSeeInOrder(['On hope', 'Hope again']);
    $this->get('/library?topic=Grief')->assertSee('On hope')->assertDontSee('On anger');
    $this->get('/library?speaker=B.+Other')->assertDontSee('On hope');
    $this->get('/library?search=anger')->assertSee('On anger')->assertDontSee('On hope');
    $this->get('/library/draft')->assertNotFound();
    $this->get('/library/hope')->assertSee('<iframe', false);
});

test('a program opens the library while studying and afterwards for as long as it says', function () {
    $user = person(Role::Member);
    $open = fn () => app(Library::class)->access($user->fresh())->open;
    $program = Program::create(['title' => 'Masters', 'slug' => 'masters', 'audience' => 'all', 'library' => true, 'library_months' => 2]);
    $without = Program::create(['title' => 'Certificate', 'slug' => 'cert', 'audience' => 'all']);

    app(Enrollment::class)->enroll($without, $user->id, null);
    expect($open())->toBeFalse();
    $enrollment = app(Enrollment::class)->enroll($program, $user->id, 12);
    expect($open())->toBeTrue();

    ProgramStudent::where('program_id', $program->id)->update(['finished_at' => now()]);
    expect($open())->toBeTrue();
    $this->travel(3)->months();
    expect($open())->toBeFalse();
    $program->update(['library_months' => null]);
    expect($open())->toBeTrue();

    // Called off, what it included goes with it.
    $enrollment->update(['ended_at' => now()]);
    expect($open())->toBeFalse();
});

test('finishing a course is kept, and can leave the library open for good', function () {
    $user = person(Role::Member);
    $course = Course::create(['title' => 'Hope', 'slug' => 'hope-course', 'audience' => 'all', 'library' => true, 'published' => true]);
    $lesson = $course->lessons()->create(['title' => 'One', 'position' => 1, 'published' => true]);
    app(Enrollment::class)->enroll($course, $user->id, 1);
    app(Progress::class)->mark($lesson->id, $user->id, true);
    app(Progress::class)->finish($course, $user->id);
    $this->travel(1)->years();
    expect(app(Library::class)->access($user)->open)->toBeTrue();
});

test('a subscription opens the library for what was paid, and stops when something bought includes it', function () {
    Mail::fake();
    Storage::fake('local');
    Setting::saveGroup('paypal', ['client_id' => 'id', 'secret' => 'secret', 'mode' => 'sandbox']);
    Setting::saveGroup('library', ['monthly' => 900, 'yearly' => null]);
    $media = Media::create(['name' => 'clip', 'ext' => 'mp4', 'type' => 'video/mp4', 'path' => 'clip.mp4', 'disk' => 'local', 'size' => 4, 'title' => 'clip', 'audience' => 'staff']);
    Storage::disk('local')->put('clip.mp4', 'film');
    video(['video_url' => null, 'video_id' => $media->id]);
    $paid = [];
    $state = 'ACTIVE';
    Http::fake(function ($request) use (&$paid, &$state) {
        return Http::response(match (true) {
            str_contains($request->url(), 'oauth2') => ['access_token' => 't', 'expires_in' => 3600],
            str_contains($request->url(), 'catalogs') => ['id' => 'PROD'],
            str_contains($request->url(), '/plans') => ['id' => 'PLAN'],
            str_contains($request->url(), 'transactions') => ['transactions' => $paid],
            str_ends_with($request->url(), '/subscriptions') => ['id' => 'SUB1', 'links' => [['rel' => 'approve', 'href' => 'https://paypal.test/approve']]],
            str_ends_with($request->url(), '/cancel') => [],
            default => ['status' => $state],
        });
    });
    $this->actingAs($user = person(Role::Member));
    $open = fn () => app(Library::class)->access($user->fresh())->open;

    $this->get('/library/hope/file')->assertNotFound();
    $this->post('/library/subscribe', ['every' => 'year'])->assertRedirect('/library');
    $this->post('/library/subscribe', ['every' => 'month'])->assertRedirect('https://paypal.test/approve');
    Http::assertSent(fn ($request) => str_contains($request->url(), '/plans') && $request['billing_cycles'][0]['total_cycles'] === 0);
    expect($open())->toBeFalse();

    $paid = [['status' => 'COMPLETED', 'time' => now()->toIso8601String(), 'amount_with_breakdown' => ['gross_amount' => ['value' => '9.00']]]];
    $this->get('/library/subscribed')->assertRedirect('/library');
    expect($open())->toBeTrue();
    $this->get('/library/hope/file')->assertOk();
    $this->get('/account')->assertSee('$9.00 a month')->assertSee('Stop my subscription');

    $program = Program::create(['title' => 'Doctorate', 'slug' => 'doc', 'audience' => 'all', 'library' => true]);
    app(Enrollment::class)->enroll($program, $user->id, null);
    expect(LibrarySubscription::sole()->status)->toBe('ended');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/SUB1/cancel'));
});

test('stopping by hand keeps what was paid for, and a time that has passed shuts it', function () {
    Http::fake();
    $user = person(Role::Member);
    $one = LibrarySubscription::create(['user_id' => $user->id, 'every' => 'month', 'amount' => 900, 'currency' => 'USD', 'subscription' => 'S', 'status' => 'ended', 'paid_until' => now()->addDays(10)]);
    expect(app(Library::class)->access($user)->open)->toBeTrue();
    $this->travel(11)->days();
    expect(app(Library::class)->access($user)->open)->toBeFalse()->and($one->charging())->toBeFalse();
});

test('staff add a video, and an uploaded file is taken out of public view', function () {
    Storage::fake('uploads');
    Storage::fake('local');
    Storage::disk('uploads')->put('clip.mp4', 'film');
    $media = Media::create(['name' => 'clip', 'ext' => 'mp4', 'type' => 'video/mp4', 'path' => 'clip.mp4', 'disk' => 'uploads', 'size' => 4, 'title' => 'clip', 'audience' => 'all']);
    $this->actingAs(person(Role::Owner, twoStep: true));

    $this->post('/admin/videos', ['title' => 'Nothing to play'])->assertSessionHasErrors('video_url');
    $this->post('/admin/videos', ['title' => 'Subscribe', 'video_id' => $media->id])->assertSessionHasErrors('slug');
    $this->post('/admin/videos', ['title' => 'On hope', 'video_id' => $media->id, 'topic' => 'Grief', 'published' => true])->assertSessionHasNoErrors();
    expect(Video::sole()->slug)->toBe('on-hope')->and($media->fresh()->disk)->toBe('local');
    $this->delete("/admin/media/{$media->id}");
    expect(Media::count())->toBe(1);

    $this->post('/admin/settings/library', ['monthly' => '9', 'yearly' => '90'])->assertSessionHasNoErrors();
    expect(Setting::group('library')['yearly'])->toBe(9000);
});

test('the first year can cost something else than the years after', function () {
    Setting::saveGroup('paypal', ['client_id' => 'id', 'secret' => 'secret', 'mode' => 'sandbox']);
    Setting::saveGroup('library', ['monthly' => null, 'yearly' => 18000, 'first_yearly' => 16000]);
    Http::fake(fn ($request) => Http::response(match (true) {
        str_contains($request->url(), 'oauth2') => ['access_token' => 't', 'expires_in' => 3600],
        str_contains($request->url(), 'catalogs') => ['id' => 'PROD'],
        str_contains($request->url(), '/plans') => ['id' => 'PLAN'],
        default => ['id' => 'SUB1', 'links' => [['rel' => 'approve', 'href' => 'https://paypal.test/approve']]],
    }));

    $this->actingAs(person(Role::Member))->post('/library/subscribe', ['every' => 'year'])->assertRedirect('https://paypal.test/approve');
    Http::assertSent(fn ($request) => str_contains($request->url(), '/plans')
        && $request['billing_cycles'][0]['tenure_type'] === 'TRIAL' && $request['billing_cycles'][0]['pricing_scheme']['fixed_price']['value'] === '160.00'
        && $request['billing_cycles'][1]['pricing_scheme']['fixed_price']['value'] === '180.00');
    expect(LibrarySubscription::sole()->first_amount)->toBe(16000);
});

test('a whole YouTube playlist can be shown', function () {
    expect(App\Support\VideoLink::embed('https://www.youtube.com/playlist?list=PLabcdefghij123'))->toBe('https://www.youtube.com/embed/videoseries?list=PLabcdefghij123')
        ->and(App\Support\VideoLink::embed('https://www.youtube.com/embed/videoseries?list=PLabcdefghij123'))->toBe('https://www.youtube.com/embed/videoseries?list=PLabcdefghij123')
        ->and(App\Support\VideoLink::embed('https://youtu.be/dQw4w9WgXcQ'))->toBe('https://www.youtube.com/embed/dQw4w9WgXcQ');
});

test('the library keeps what each member has watched, and only for those who have it', function () {
    $one = video();
    $level = MemberLevel::create(['name' => 'Viewers', 'rank' => 1, 'library' => true]);
    $user = person(Role::Member);
    $user->update(['member_level_id' => $level->id]);
    $send = fn (int $seconds, bool $ended) => $this->postJson('/library/hope/watched', ['source' => 'link', 'seconds' => $seconds, 'ended' => $ended]);

    $this->actingAs($user);
    $send(300, false)->assertOk()->assertJson(['watched' => false]);
    // Going back is kept too: it is where they are.
    $send(100, false)->assertOk();
    expect((int) DB::table('video_watching')->value('seconds'))->toBe(100);
    $send(600, true)->assertJson(['watched' => true]);
    $send(20, false)->assertJson(['watched' => true]);
    $this->get('/library')->assertSee('class="video-done"', false);
    $this->get('/library/hope')->assertSee('Mark as not watched');

    $this->post('/library/hope/mark', ['watched' => 0])->assertRedirect('/library/hope');
    $this->get('/library')->assertDontSee('class="video-done"', false);

    $this->actingAs(person(Role::Member))->postJson('/library/hope/watched', ['source' => 'link', 'seconds' => 1, 'ended' => true])->assertForbidden();
});
