<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Submission;

function courseToFinish(): Course
{
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'all', 'published' => true, 'price' => 2500]);
    $course->lessons()->create(['title' => 'First', 'position' => 1, 'published' => true]);
    $course->lessons()->create(['title' => 'Second', 'position' => 2, 'published' => true]);

    return $course;
}

test('progress stays when an enrollment ends and is there again with the next', function () {
    $course = courseToFinish();
    [$first, $second] = $course->lessons()->orderBy('position')->get()->all();
    $member = person(Role::Member);
    $this->actingAs($member);
    $this->post("/courses/grief/{$first->id}/finished", ['done' => 1])->assertRedirect('/courses/grief');
    expect(DB::table('lesson_progress')->count())->toBe(0);

    $enrolled = Enrollment::create(['user_id' => $member->id, 'course_id' => $course->id]);
    $this->post("/courses/grief/{$first->id}/finished", ['done' => 1])->assertRedirect("/courses/grief/{$second->id}");
    $this->post("/courses/grief/{$first->id}/finished", ['done' => 1]);
    $this->get('/courses/grief')->assertSee('You have finished 1 of 2 lessons.')->assertSee('Go on to the next lesson');

    $enrolled->update(['ended_at' => now()]);
    $this->get('/courses/grief')->assertSee('You have finished 1 of 2 lessons.')->assertSee('Your progress is kept');
    $this->get('/account')->assertSee('1 of 2 lessons');

    Enrollment::create(['user_id' => $member->id, 'course_id' => $course->id]);
    $this->get("/courses/grief/{$first->id}")->assertSee('You have finished this lesson.');
    $this->post("/courses/grief/{$first->id}/finished", ['done' => 0]);
    expect(DB::table('lesson_progress')->count())->toBe(0);
});

test('a program finishes itself once every lesson is finished and every test passed', function () {
    $course = courseToFinish();
    $test = $course->works()->create(['kind' => 'test', 'title' => 'Quiz', 'position' => 1, 'pass_mark' => 100, 'attempts' => 1,
        'questions' => [['id' => 'a', 'q' => 'Q', 'type' => 'one', 'options' => ['x', 'y'], 'right' => [1], 'answers' => []]]]);
    $program = Program::create(['title' => 'Track', 'slug' => 'track', 'audience' => 'all', 'published' => true, 'price' => 100]);
    $program->courses()->attach($course->id, ['position' => 1]);
    $member = person(Role::Member);
    $this->actingAs($member);
    $enrolled = Enrollment::create(['user_id' => $member->id, 'program_id' => $program->id]);
    ProgramStudent::create(['program_id' => $program->id, 'user_id' => $member->id]);

    foreach ($course->lessons as $lesson) {
        $this->post("/courses/grief/{$lesson->id}/finished", ['done' => 1]);
    }

    $address = "/courses/grief/work/{$test->id}";
    $this->post($address, ['a' => ['a' => '0']]);
    $this->post($address, ['a' => ['a' => '1']]);
    expect(Submission::count())->toBe(1)->and(ProgramStudent::sole()->finished_at)->toBeNull();

    // Enrolling again, the one try allowed is theirs afresh.
    $this->travel(1)->days();
    $enrolled->update(['ended_at' => now()]);
    Enrollment::create(['user_id' => $member->id, 'program_id' => $program->id]);
    $this->post($address, ['a' => ['a' => '1']]);
    expect(Submission::count())->toBe(2)->and(ProgramStudent::sole()->finished_at)->not->toBeNull();
    $this->get('/programs/track')->assertSee('You have finished this program.');

    $this->actingAs(person(Role::Editor))->get('/admin/enrollments')->assertOk()->assertSee('1 of 1 courses');
});
