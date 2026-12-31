<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Program;
use App\Models\ProgramStudent;
use Illuminate\Support\Facades\Mail;

test('finishing a course or program that gives a certificate earns one, shown at its own address', function () {
    Mail::fake();
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'audience' => 'members', 'published' => true, 'certificate' => true]);
    $lesson = $course->lessons()->create(['title' => 'Only', 'position' => 1, 'published' => true]);
    $program = Program::create(['title' => 'Certificate', 'slug' => 'certificate', 'audience' => 'members', 'published' => true, 'certificate' => true]);
    $program->courses()->attach($course, ['position' => 0]);
    $member = person(Role::Member);

    $this->actingAs($member)->post("/courses/grief/{$lesson->id}/finished", ['done' => 1]);
    expect(Certificate::count())->toBe(2);
    Mail::assertSent(SiteNotice::class, 2);
    $one = Certificate::whereNotNull('course_id')->sole();
    $this->get('/courses/grief')->assertSee('See your certificate');
    $this->get('/account')->assertSee('My certificates');

    // Anyone given the address can see it is real; unmarking the lesson does not take it back.
    auth()->logout();
    $this->get("/certificate/{$one->code}")->assertOk()->assertSee($member->name)->assertSee('Grief')->assertSee('Certificate of completion');
    $this->get('/certificate/NOTONE')->assertNotFound();

    $this->actingAs(person(Role::Editor));
    $this->get('/admin/certificates')->assertOk()->assertSee($one->code);
    $this->post("/admin/certificates/{$one->id}/name", ['name' => 'Right Name']);
    $this->delete("/admin/certificates/{$one->id}");
    $this->get("/certificate/{$one->code}")->assertSee('withdrawn')->assertDontSee('Right Name');
    $this->post("/admin/certificates/{$one->id}/restore");
    $this->get("/certificate/{$one->code}")->assertSee('Right Name');
});

test('turned on later it reaches those already finished, quietly, and unmarking a program withdraws it', function () {
    Mail::fake();
    $program = Program::create(['title' => 'Masters', 'slug' => 'masters', 'audience' => 'members', 'published' => true]);
    $member = person(Role::Member);
    $student = ProgramStudent::create(['program_id' => $program->id, 'user_id' => $member->id, 'finished_at' => now()->subMonth()]);
    $this->actingAs(person(Role::Editor));

    $this->put("/admin/programs/{$program->id}", ['title' => 'Masters', 'slug' => 'masters', 'audience' => 'members', 'published' => true, 'certificate' => true, 'courses' => []])->assertSessionHasNoErrors();
    expect(Certificate::sole()->issued_at->isSameDay(now()->subMonth()))->toBeTrue();
    Mail::assertNothingSent();

    $this->put("/admin/program-students/{$student->id}", ['finished' => false]);
    expect(Certificate::sole()->withdrawn_at)->not->toBeNull();
    $this->put("/admin/program-students/{$student->id}", ['finished' => true]);
    expect(Certificate::sole()->withdrawn_at)->toBeNull();
});

test('what certificates say is set in settings', function () {
    $this->actingAs(person(Role::Editor))->post('/admin/settings/certificate', ['heading' => 'x'])->assertForbidden();
    $this->actingAs(person(Role::Owner))->post('/admin/settings/certificate', ['organization' => 'The School', 'signer' => 'A. Teacher'])->assertSessionHasNoErrors();
    expect(\App\Services\Certificates::wording())->toMatchArray(['organization' => 'The School', 'signer' => 'A. Teacher', 'heading' => 'Certificate of completion']);
});

test('a certificate prints as a numbered wallet card, and not once withdrawn', function () {
    $one = Certificate::create(['code' => 'ABC123DEF456', 'user_id' => person(Role::Member)->id, 'name' => 'A. Student', 'title' => 'Grief', 'issued_at' => now()]);

    $this->get('/certificate/ABC123DEF456?as=sheet')->assertOk()->assertSee('Number ABC123DEF456')->assertSee('<svg', false)->assertSee('letter portrait', false);
    $this->get('/certificate/ABC123DEF456?as=card')->assertOk()->assertSee('size: 85.6mm 53.98mm', false);
    $one->update(['withdrawn_at' => now()]);
    $this->get('/certificate/ABC123DEF456?as=card')->assertOk()->assertSee('withdrawn')->assertDontSee('A. Student');
});
