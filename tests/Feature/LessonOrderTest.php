<?php

use App\Enums\Role;
use App\Models\Course;

test('in an ordered course a lesson, its work and its files wait for the ones before', function () {
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true, 'in_order' => true]);
    $one = $course->lessons()->create(['title' => 'First', 'position' => 1, 'published' => true]);
    $two = $course->lessons()->create(['title' => 'Second', 'position' => 2, 'published' => true]);
    $work = $course->works()->create(['kind' => 'assignment', 'title' => 'After two', 'position' => 1, 'lesson_id' => $two->id]);
    $this->actingAs(person(Role::Member));

    $this->get('/courses/grief')->assertSee('taken in order')->assertDontSee("/courses/grief/{$two->id}\"", false)->assertDontSee("/work/{$work->id}\"", false);
    $this->get("/courses/grief/{$two->id}")->assertRedirect('/courses/grief');
    $this->post("/courses/grief/{$two->id}/finished", ['done' => 1])->assertRedirect('/courses/grief');
    $this->get("/courses/grief/work/{$work->id}")->assertForbidden();

    $this->post("/courses/grief/{$one->id}/finished", ['done' => 1]);
    $this->get("/courses/grief/{$two->id}")->assertOk();
    $this->get("/courses/grief/work/{$work->id}")->assertOk();

    $course->update(['in_order' => false]);
    $this->post("/courses/grief/{$one->id}/finished", ['done' => 0]);
    $this->get("/courses/grief/{$two->id}")->assertOk();
});

test('a video lesson is finished only once the video has played to the end', function () {
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true]);
    $lesson = $course->lessons()->create(['title' => 'Film', 'position' => 1, 'published' => true, 'video_url' => 'https://youtu.be/aqz-KE-bpKQ']);
    $address = "/courses/grief/{$lesson->id}";
    $this->actingAs(person(Role::Member));

    $this->get($address)->assertSee('enablejsapi=1', false)->assertSee('data-watch', false)->assertSee('not skip ahead');
    $this->post($address.'/finished', ['done' => 1])->assertSessionHasErrors('watch');

    $this->postJson($address.'/watched', ['source' => 'link', 'seconds' => 90, 'ended' => false])->assertExactJson(['watched' => false]);
    $this->postJson($address.'/watched', ['source' => 'link', 'seconds' => 30, 'ended' => false]);
    expect((int) DB::table('lesson_watching')->value('seconds'))->toBe(90);
    $this->postJson($address.'/watched', ['source' => 'file', 'seconds' => 1, 'ended' => true])->assertUnprocessable();
    $this->postJson($address.'/watched', ['source' => 'link', 'seconds' => 634, 'ended' => true])->assertExactJson(['watched' => true]);

    $this->get($address)->assertDontSee('data-watch', false);
    $this->post($address.'/finished', ['done' => 1])->assertSessionHasNoErrors();
    expect(DB::table('lesson_progress')->count())->toBe(1);

    $this->actingAs(person(Role::Editor))->get($address)->assertDontSee('data-watch', false);
});
