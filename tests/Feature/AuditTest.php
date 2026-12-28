<?php

use App\Enums\Role;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Media;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Sermon;
use App\Services\CourseSharing;
use App\Services\StarterSite;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('a course set to give a certificate later, and a program joined already complete', function () {
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true]);
    $lesson = $course->lessons()->create(['title' => 'Only', 'position' => 1, 'published' => true]);
    $member = person(Role::Member);
    $this->actingAs($member)->post("/courses/grief/{$lesson->id}/finished", ['done' => 1]);
    $editor = person(Role::Editor);

    $this->actingAs($editor)->put("/admin/courses/{$course->id}", ['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true, 'certificate' => true])->assertSessionHasNoErrors();
    expect(Certificate::where('course_id', $course->id)->count())->toBe(1);

    $program = Program::create(['title' => 'Track', 'slug' => 'track', 'audience' => 'members', 'published' => true, 'certificate' => true]);
    $program->courses()->attach($course, ['position' => 0]);
    $this->post("/admin/programs/{$program->id}/students", ['email' => $member->email])->assertSessionHasNoErrors();
    expect(ProgramStudent::sole()->finished_at)->not->toBeNull()->and(Certificate::where('program_id', $program->id)->count())->toBe(1);
});

test('a sent course brings the words of its questions and no others', function () {
    $site = siteNamed('there');

    app(CourseSharing::class)->receiveCourse($site, [
        'id' => 1, 'title' => 'Sent', 'slug' => 'sent', 'currency' => 'USD', 'price' => null, 'body' => null, 'audience' => 'members',
        'works' => [['id' => 1, 'kind' => 'test', 'title' => 'Quiz', 'position' => 1, 'published' => true, 'pass_mark' => 50, 'attempts' => 0, 'questions' => [['q' => 'What is grace?', 'options' => ['A gift', 'A wage'], 'answer' => 0]]]],
        'wording' => ['es' => ['What is grace?' => '¿Qué es la gracia?', 'Sign in' => 'Otra cosa']],
    ]);

    expect(Translation::where('locale', 'es')->pluck('key')->all())->toBe(['What is grace?']);
});

test('lesson files are kept from the public, and a sermon file stays where it is', function () {
    Storage::fake('uploads');
    Storage::fake('local');
    $file = function (string $name) {
        Storage::disk('uploads')->put($name, 'data');

        return Media::create(['disk' => 'uploads', 'name' => $name, 'path' => $name, 'ext' => 'mp4', 'type' => 'video/mp4', 'title' => $name, 'size' => 4]);
    };
    $own = $file('lesson.mp4');
    $shown = $file('sermon.mp4');
    Sermon::create(['title' => 'Sunday', 'slug' => 'sunday', 'preached_on' => '2026-01-04', 'video_id' => $shown->id, 'published' => true]);
    $course = Course::create(['title' => 'C', 'slug' => 'c', 'audience' => 'members', 'published' => true]);
    $course->lessons()->create(['title' => 'A', 'position' => 1, 'video_id' => $own->id, 'audio_id' => $shown->id])->keepFiles(app(\App\Services\FileAccess::class));

    expect($own->refresh()->disk)->toBe('local')->and($shown->refresh()->disk)->toBe('uploads');
    $this->actingAs(person(Role::Editor))->post('/admin/videos', ['title' => 'V', 'video_id' => $shown->id])->assertSessionHasErrors('video_id');
});

test('a starter without payments shows no giving, and its ways in lead somewhere', function () {
    StarterSite::apply('nonprofit', User::factory()->create(['role' => Role::Owner]));

    $this->get('/')->assertOk()->assertDontSee('Every gift goes to the work.')->assertDontSee('#contact')->assertDontSee('#start')->assertSee('/contact-us', false);
});

test('a member has their own profile, and no page takes an address the system answers', function () {
    $this->actingAs(person(Role::Member))->get('/admin/profile')->assertOk();
    $this->get('/admin')->assertForbidden();

    $this->actingAs(person(Role::Editor))->post('/admin/pages', ['title' => 'Events', 'slug' => 'events', 'audience' => 'all'])->assertSessionHasErrors('slug');
});

test('later pages follow their parent layout until given their own', function () {
    \App\Models\Template::create(['type' => 'page', 'blocks' => [['type' => 'page-title'], ['type' => 'text', 'props' => ['html' => '<p>Ours</p>']], ['type' => 'page-content']]]);
    $this->get('/events')->assertOk()->assertSee('Ours');

    \App\Models\Template::create(['type' => 'event', 'blocks' => [['type' => 'page-title'], ['type' => 'page-content']]]);
    $this->get('/events')->assertOk()->assertDontSee('Ours');
});

test('a copy with no price cannot go on sale, and test orders never reach shipping', function () {
    $site = siteNamed('main');
    $copy = new \App\Models\Product;
    $copy->forceFill(['title' => 'Book', 'slug' => 'book', 'kind' => 'physical', 'price' => 0, 'source_site_id' => $site->id, 'source_id' => 1, 'published' => false])->save();

    $this->actingAs(person(Role::Owner))->put("/admin/products/{$copy->id}", ['title' => 'Book', 'slug' => 'book', 'kind' => 'physical', 'price' => '0', 'published' => true])->assertSessionHasErrors('price');
    expect(\App\Models\Order::real()->toSql())->toContain('paypal_order');
});
