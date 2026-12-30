<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Media;
use App\Support\VideoLink;
use Illuminate\Support\Facades\Storage;

function courseWith(array $course = [], array $lesson = []): array
{
    $made = Course::create($course + ['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true]);
    $one = $made->lessons()->create($lesson + ['title' => 'First', 'body' => '<p>Read this</p><script>alert(1)</script>', 'position' => 1]);

    return [$made, $one];
}

function lessonFile(string $type, string $ext): Media
{
    Storage::disk('local')->put("x.{$ext}", 'data');

    return Media::create(['disk' => 'local', 'name' => 'x', 'path' => "x.{$ext}", 'ext' => $ext, 'type' => $type, 'title' => 'Work sheet', 'size' => 4, 'audience' => 'staff']);
}

test('a lesson shows its words, video, audio and documents, to those the course is for', function () {
    Storage::fake('local');
    $sound = lessonFile('audio/mpeg', 'mp3');
    $paper = lessonFile('application/pdf', 'pdf');
    [$course, $lesson] = courseWith(lesson: ['video_url' => 'https://vimeo.com/123456789/abc123', 'audio_id' => $sound->id, 'files' => [$paper->id]]);
    $next = $course->lessons()->create(['title' => 'Second', 'position' => 2]);
    $address = "/courses/grief/{$lesson->id}";

    $this->get('/courses')->assertOk()->assertDontSee('Grief');
    $this->get($address)->assertRedirect('/admin/login');
    $this->get("{$address}/file/{$paper->id}")->assertRedirect('/admin/login');

    $member = person(Role::Member);
    $this->actingAs($member)->get('/courses')->assertSee('Grief');
    $this->get($address)->assertOk()->assertSee('Read this')->assertDontSee('alert(1)')->assertSee('player.vimeo.com/video/123456789?h=abc123', false)
        ->assertSee("{$address}/file/{$sound->id}")->assertSee('Work sheet')->assertSee('Second');
    $this->get("{$address}/file/{$paper->id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    // A file of another lesson is not had through this one.
    $this->get("/courses/grief/{$next->id}/file/{$paper->id}")->assertNotFound();

    $this->get('/account')->assertSee('My courses')->assertSee('Continue: First');
});

test('an unpublished course or lesson is for editors only', function () {
    [$course, $lesson] = courseWith(['published' => false]);
    $this->actingAs(person(Role::Member))->get('/courses/grief')->assertNotFound();
    $this->get("/courses/grief/{$lesson->id}")->assertNotFound();
    $this->actingAs(person(Role::Editor))->get('/courses/grief')->assertOk()->assertSee('First');

    $course->update(['published' => true]);
    $lesson->update(['published' => false]);
    $this->actingAs(person(Role::Member))->get("/courses/grief/{$lesson->id}")->assertNotFound();
});

test('editors write courses, order their lessons, and a lesson\'s file is not deleted from under it', function () {
    Storage::fake('local');
    $this->actingAs(person(Role::Editor));
    $this->post('/admin/courses', ['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members'])->assertSessionHasNoErrors();
    $course = Course::sole();
    $sound = lessonFile('audio/mpeg', 'mp3');

    $this->post("/admin/courses/{$course->id}/lessons", ['title' => 'A', 'video_url' => 'https://example.com/film'])->assertSessionHasErrors('video_url');
    $this->post("/admin/courses/{$course->id}/lessons", ['title' => 'A', 'video_id' => $sound->id])->assertSessionHasErrors('video_id');
    $this->post("/admin/courses/{$course->id}/lessons", ['title' => 'A', 'files' => [$sound->id]])->assertSessionHasNoErrors();
    $this->post("/admin/courses/{$course->id}/lessons", ['title' => 'B'])->assertSessionHasNoErrors();
    $this->post('/admin/lessons/'.Lesson::where('title', 'B')->value('id').'/move', ['by' => -1]);
    expect($course->lessons()->pluck('title')->all())->toBe(['B', 'A']);

    $this->delete("/admin/media/{$sound->id}");
    expect(Media::find($sound->id))->not->toBeNull();

    $this->get('/admin/courses')->assertOk();
    $this->get("/admin/courses/{$course->id}/edit")->assertOk();
    $this->actingAs(person(Role::Member))->get('/admin/courses')->assertForbidden();
});

test('only YouTube and Vimeo are ever framed', function () {
    expect(VideoLink::embed('https://youtu.be/dQw4w9WgXcQ'))->toBe('https://www.youtube.com/embed/dQw4w9WgXcQ')
        ->and(VideoLink::embed('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=4'))->toBe('https://www.youtube.com/embed/dQw4w9WgXcQ')
        ->and(VideoLink::embed('https://evil.test/?u=https://youtu.be/dQw4w9WgXcQ'))->toBeNull();
});

test('a student keeps a note on a lesson that nobody else sees', function () {
    [, $one] = courseWith();
    $this->actingAs(person(App\Enums\Role::Member));
    $this->post("/courses/grief/{$one->id}/note", ['note' => 'Read it again'])->assertRedirect("/courses/grief/{$one->id}#notes");
    $this->get("/courses/grief/{$one->id}")->assertSee('Read it again');

    $this->actingAs(person(App\Enums\Role::Member))->get("/courses/grief/{$one->id}")->assertDontSee('Read it again');
});
