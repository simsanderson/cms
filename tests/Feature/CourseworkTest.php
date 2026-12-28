<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Course;
use App\Models\Submission;
use App\Models\Work;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function courseForWork(): Course
{
    return Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true]);
}

function quiz(Course $course, array $more = []): Work
{
    $work = $course->works()->make($more + ['kind' => 'test', 'title' => 'Quiz', 'position' => 1, 'pass_mark' => 60, 'questions' => [
        ['id' => 'q1', 'q' => 'Pick one', 'type' => 'one', 'options' => ['Red', 'Blue'], 'right' => [1], 'answers' => []],
        ['id' => 'q2', 'q' => 'Pick two', 'type' => 'many', 'options' => ['A', 'B', 'C'], 'right' => [0, 2], 'answers' => []],
        ['id' => 'q3', 'q' => 'Who wept?', 'type' => 'text', 'options' => [], 'right' => [], 'answers' => ['Zanzibar']],
    ]]);
    $work->save();

    return $work;
}

test('a test with fixed answers marks itself, never says which was right, and counts the tries', function () {
    $work = quiz(courseForWork(), ['attempts' => 2]);
    $address = "/courses/grief/work/{$work->id}";
    $this->get($address)->assertRedirect('/admin/login');
    $this->actingAs(person(Role::Member))->get($address)->assertOk()->assertSee('Pick one')->assertDontSee('Zanzibar');

    $this->post($address, ['a' => ['q1' => '1']])->assertSessionHasErrors('a.q2');
    $this->post($address, ['a' => ['q1' => '0', 'q2' => ['0'], 'q3' => 'no']]);
    expect(Submission::sole()->only('status', 'score'))->toBe(['status' => 'redo', 'score' => 0]);
    $this->get($address)->assertSee('Not passed')->assertSee('Wrong')->assertDontSee('Zanzibar')->assertSee('Hand in');

    $this->post($address, ['a' => ['q1' => '1', 'q2' => ['2', '0'], 'q3' => '  zanzibar ']]);
    expect(Submission::latest('id')->first()->only('status', 'score'))->toBe(['status' => 'passed', 'score' => 100]);
    // Passed, so there is nothing more to hand in.
    $this->post($address, ['a' => ['q1' => '1', 'q2' => ['0'], 'q3' => 'x']]);
    expect(Submission::count())->toBe(2);
    $this->get('/account')->assertSee('My assignments and tests')->assertSee('100%');
});

test('no more tries than the test allows, and a written answer waits for staff', function () {
    $course = courseForWork();
    $once = quiz($course, ['attempts' => 1]);
    $this->actingAs(person(Role::Member));
    $this->post("/courses/grief/work/{$once->id}", ['a' => ['q1' => '0', 'q2' => ['0'], 'q3' => 'x']]);
    $this->post("/courses/grief/work/{$once->id}", ['a' => ['q1' => '1', 'q2' => ['0', '2'], 'q3' => 'Zanzibar']]);
    expect(Submission::count())->toBe(1);

    $essay = quiz($course, ['questions' => [['id' => 'w', 'q' => 'Why?', 'type' => 'written', 'options' => [], 'right' => [], 'answers' => []]]]);
    $this->post("/courses/grief/work/{$essay->id}", ['a' => ['w' => 'Because.']]);
    expect(Submission::latest('id')->first()->only('status', 'score'))->toBe(['status' => 'waiting', 'score' => null]);
});

test('an assignment is handed in, staff are told and mark it, and the student is told', function () {
    Storage::fake('local');
    Mail::fake();
    $teacher = person(Role::Instructor);
    $course = courseForWork();
    $work = $course->works()->create(['kind' => 'assignment', 'title' => 'Journal', 'position' => 1]);
    $member = person(Role::Member);
    $address = "/courses/grief/work/{$work->id}";

    $this->actingAs($member)->post($address, [])->assertSessionHasErrors('text');
    $this->post($address, ['file' => UploadedFile::fake()->create('evil.html', 1, 'text/html')])->assertSessionHasErrors('file');
    $this->post($address, ['text' => 'My week', 'file' => UploadedFile::fake()->create('week.pdf', 2, 'application/pdf')])->assertSessionHasNoErrors();
    $one = Submission::sole();
    Storage::disk('local')->assertExists($one->file);
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo($teacher->email));
    $this->get("/my-work/{$one->id}/file")->assertOk();
    // Waiting, so it cannot be handed in twice.
    $this->post($address, ['text' => 'Again']);
    expect(Submission::count())->toBe(1);

    $this->actingAs(person(Role::Member))->get("/my-work/{$one->id}/file")->assertNotFound();
    $this->get('/admin/marking')->assertForbidden();

    $this->actingAs($teacher)->get('/admin/marking')->assertOk()->assertSee('Journal');
    $this->get("/admin/marking/{$one->id}")->assertOk()->assertSee('My week');
    $this->put("/admin/marking/{$one->id}", ['status' => 'redo', 'comment' => 'Say more'])->assertRedirect('/admin/marking');
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo($member->email) && str_contains($mail->body, 'Say more'));
    $this->get('/admin/courses')->assertForbidden();

    $this->actingAs($member)->get($address)->assertSee('Needs more work')->assertSee('Say more')->assertSee('Hand in');
    $member->delete();
    Storage::disk('local')->assertMissing($one->file);
});

test('editors write tests, and one with a question that cannot be marked is refused', function () {
    $this->actingAs(person(Role::Editor));
    $course = courseForWork();
    $send = fn (array $question) => $this->post("/admin/courses/{$course->id}/work", ['kind' => 'test', 'title' => 'T', 'pass_mark' => 50, 'questions' => [$question]]);

    $send(['q' => 'Q', 'type' => 'one', 'options' => ['a', 'b'], 'right' => []])->assertSessionHasErrors('questions.0.q');
    $send(['q' => 'Q', 'type' => 'text', 'answers' => ['']])->assertSessionHasErrors('questions.0.q');
    // A blank choice is dropped and the mark stays on the one chosen.
    $send(['q' => 'Q', 'type' => 'one', 'options' => ['a', '', 'c'], 'right' => [2]])->assertSessionHasNoErrors();
    $work = Work::sole();
    expect($work->questions[0]['options'])->toBe(['a', 'c'])->and($work->questions[0]['right'])->toBe([1]);

    $this->get("/admin/work/{$work->id}/edit")->assertOk();
    $this->get("/admin/courses/{$course->id}/edit")->assertOk();
    $this->get('/courses/grief')->assertSee('Assignments and tests');
});
