<?php

use App\Enums\Role;
use App\Models\Course;

test('a student goes from enrolling to a certificate, seeing where they are at each step', function () {
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true, 'certificate' => true, 'in_order' => true, 'price' => 0]);
    $first = $course->lessons()->create(['title' => 'First lesson', 'published' => true, 'position' => 1, 'video_url' => null]);
    $second = $course->lessons()->create(['title' => 'Second lesson', 'published' => true, 'position' => 2]);
    $work = $course->works()->make(['kind' => 'test', 'title' => 'Quiz', 'position' => 1, 'published' => true, 'pass_mark' => 50, 'lesson_id' => $second->id,
        'questions' => [['id' => 'q1', 'q' => 'Pick one', 'type' => 'one', 'options' => ['Red', 'Blue'], 'right' => [1], 'answers' => []]]]);
    $work->save();
    $this->actingAs(person(Role::Member));

    $this->get('/courses/grief')->assertSee('Enroll');
    $this->post('/courses/grief/enroll')->assertRedirect();
    $this->get('/courses/grief')->assertSee('You are enrolled')->assertSee('Start the first lesson')->assertSee('Certificate when you finish');

    $this->get("/courses/grief/{$first->id}")->assertOk()->assertSee('Course contents')->assertSee('0% complete')->assertSee('Mark as finished')->assertDontSee('rel="next"', false);
    $this->get("/courses/grief/{$second->id}")->assertRedirect('/courses/grief');
    $this->post("/courses/grief/{$first->id}/finished", ['done' => 1])->assertRedirect("/courses/grief/{$second->id}");
    $this->get("/courses/grief/{$second->id}")->assertOk()->assertSee('33% complete')->assertSee('Test: Quiz');
    $this->post("/courses/grief/{$second->id}/finished", ['done' => 1])->assertRedirect('/courses/grief');
    $this->get('/courses/grief')->assertDontSee('Well done!');

    $this->get("/courses/grief/work/{$work->id}")->assertOk()->assertSee('Course contents')->assertSee('Pick one');
    $this->post("/courses/grief/work/{$work->id}", ['a' => ['q1' => '1']])->assertSessionHasNoErrors();

    $this->get('/courses/grief')->assertSee('Well done!')->assertSee('See your certificate')->assertSee('100% complete');
    $this->get('/account')->assertSee('My certificates');
});
