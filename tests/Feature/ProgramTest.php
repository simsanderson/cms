<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Program;
use App\Models\ProgramStudent;

test('a course in a program that requires another stays shut until it is finished or skipped', function () {
    $course = Course::create(['title' => 'Advanced', 'slug' => 'advanced', 'audience' => 'members', 'published' => true]);
    $lesson = $course->lessons()->create(['title' => 'One', 'position' => 1]);
    $first = Program::create(['title' => 'Certificate', 'slug' => 'certificate', 'audience' => 'members', 'published' => true]);
    $second = Program::create(['title' => 'Masters', 'slug' => 'masters', 'audience' => 'members', 'published' => true, 'requires_id' => $first->id]);
    $second->courses()->attach($course);
    $member = person(Role::Member);
    $address = "/courses/advanced/{$lesson->id}";

    $this->get('/programs')->assertOk()->assertDontSee('Masters');
    $this->get($address)->assertRedirect('/admin/login');
    $this->actingAs($member)->get('/programs/masters')->assertOk()->assertSee('Finish this program first:')->assertSee('Certificate');
    $this->get('/courses/advanced')->assertForbidden()->assertSee('Certificate');
    $this->get($address)->assertForbidden();

    $record = ProgramStudent::create(['program_id' => $second->id, 'user_id' => $member->id, 'skip' => true]);
    $this->get($address)->assertOk();
    $record->delete();
    $this->get($address)->assertForbidden();

    ProgramStudent::create(['program_id' => $first->id, 'user_id' => $member->id, 'finished_at' => now()]);
    $this->get($address)->assertOk();
    $this->get('/account')->assertSee('My programs')->assertSee('Masters')->assertSee('Finished');
});

test('a course also in an open program, or in none that is published, is not shut', function () {
    $course = Course::create(['title' => 'Shared', 'slug' => 'shared', 'audience' => 'members', 'published' => true]);
    $first = Program::create(['title' => 'A', 'slug' => 'a', 'audience' => 'members', 'published' => true]);
    $locked = Program::create(['title' => 'B', 'slug' => 'b', 'audience' => 'members', 'published' => false, 'requires_id' => $first->id]);
    $locked->courses()->attach($course);
    $this->actingAs(person(Role::Member))->get('/courses/shared')->assertOk();

    $locked->update(['published' => true]);
    $this->get('/courses/shared')->assertForbidden();
    $first->courses()->attach($course);
    $this->get('/courses/shared')->assertOk();
});

test('editors build programs without circles and record who finished', function () {
    $this->actingAs(person(Role::Editor));
    $course = Course::create(['title' => 'C', 'slug' => 'c']);
    $other = Course::create(['title' => 'D', 'slug' => 'd']);
    $this->post('/admin/programs', ['title' => 'A', 'slug' => 'a', 'audience' => 'members', 'courses' => [$other->id, $course->id]])->assertSessionHasNoErrors();
    $a = Program::sole();
    expect($a->courses()->pluck('title')->all())->toBe(['D', 'C']);

    $this->post('/admin/programs', ['title' => 'B', 'slug' => 'b', 'audience' => 'members', 'requires_id' => $a->id])->assertSessionHasNoErrors();
    $b = Program::where('slug', 'b')->sole();
    $this->put("/admin/programs/{$a->id}", ['title' => 'A', 'slug' => 'a', 'audience' => 'members', 'requires_id' => $b->id])->assertSessionHasErrors('requires_id');
    $this->delete("/admin/programs/{$a->id}");
    expect(Program::count())->toBe(2);

    $member = person(Role::Member);
    $this->post("/admin/programs/{$b->id}/students", ['email' => 'nobody@example.test'])->assertSessionHasErrors('email');
    $this->post("/admin/programs/{$b->id}/students", ['email' => strtoupper($member->email)])->assertSessionHasNoErrors();
    $record = ProgramStudent::sole();
    $this->put("/admin/program-students/{$record->id}", ['finished' => true])->assertSessionHasNoErrors();
    $this->put("/admin/program-students/{$record->id}", ['skip' => true]);
    expect($record->fresh()->finished_at)->not->toBeNull()->and($record->fresh()->skip)->toBeTrue();

    $this->get('/admin/programs')->assertOk();
    $this->get("/admin/programs/{$b->id}/edit")->assertOk()->assertSee($member->email);
    $this->actingAs($member)->get('/admin/programs')->assertForbidden();
});
