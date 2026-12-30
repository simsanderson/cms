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

test('lessons and work are put in a new order all at once, and only with every one of them', function () {
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true]);
    $lessons = collect([1, 2, 3])->map(fn (int $at) => $course->lessons()->create(['title' => "L$at", 'position' => $at]));
    $work = collect([1, 2])->map(fn (int $at) => $course->works()->create(['kind' => 'assignment', 'title' => "W$at", 'position' => $at]));
    $new = [$lessons[2]->id, $lessons[0]->id, $lessons[1]->id];
    $address = "/admin/courses/{$course->id}";

    $this->actingAs(person(Role::Member))->post("$address/lessons/order", ['ids' => $new])->assertForbidden();
    $this->actingAs(person(Role::Editor));
    $this->post("$address/lessons/order", ['ids' => array_slice($new, 0, 2)])->assertSessionHasErrors('ids');
    $this->post("$address/lessons/order", ['ids' => $new])->assertSessionHasNoErrors();
    expect($course->lessons()->pluck('id')->all())->toBe($new);
    $this->post("$address/work/order", ['ids' => [$work[1]->id, $work[0]->id]]);
    expect($course->works()->pluck('title')->all())->toBe(['W2', 'W1']);
});

test('lessons can wait some days after joining, but never from someone who has begun', function () {
    $course = App\Models\Course::create(['title' => 'Money', 'slug' => 'money', 'audience' => 'members', 'published' => true, 'opens_after_days' => 7]);
    $lesson = $course->lessons()->create(['title' => 'One', 'published' => true, 'position' => 1]);
    $work = $course->works()->create(['kind' => 'assignment', 'title' => 'Budget', 'published' => true, 'position' => 2, 'pass_mark' => 70]);
    $member = person(App\Enums\Role::Member);
    App\Models\Enrollment::create(['user_id' => $member->id, 'course_id' => $course->id]);

    $this->actingAs($member)->get('/courses/money')->assertOk()->assertSee('The lessons open on');
    $this->get("/courses/money/{$lesson->id}")->assertRedirect('/courses/money');
    $this->get("/courses/money/work/{$work->id}")->assertForbidden();

    $this->travel(8)->days();
    $this->get("/courses/money/{$lesson->id}")->assertOk();
    $this->get("/courses/money/work/{$work->id}")->assertOk();
});
