<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Term;
use App\Models\User;

/** What each job reaches, one address from each part of the admin. */
const PARTS = [
    'pages' => '/admin/pages', 'users' => '/admin/users', 'courses' => '/admin/courses', 'applications' => '/admin/applications',
    'classes' => '/admin/academy/classes', 'terms' => '/admin/academy/terms', 'grading' => '/admin/marking', 'forms' => '/admin/forms',
    'orders' => '/admin/orders', 'tuition' => '/admin/academy/tuition', 'dorms' => '/admin/academy/dorms', 'products' => '/admin/products', 'plans' => '/admin/payment-plans', 'media' => '/admin/media/browse',
];

test('each job reaches its own part of the admin and no more', function (Role $role, array $may) {
    Setting::saveGroup('academy', ['on' => true]);
    $person = person($role);

    foreach (PARTS as $part => $path) {
        $status = $this->actingAs($person)->get($path)->getStatusCode();
        expect([$part => $status])->toBe([$part => in_array($part, $may, true) ? 200 : 403]);
    }
})->with([
    'principal' => [Role::Principal, ['dorms', 'courses', 'applications', 'classes', 'terms', 'grading', 'forms', 'media']],
    'secretary' => [Role::Secretary, ['applications', 'classes', 'terms', 'forms']],
    'teacher' => [Role::Instructor, ['classes', 'grading']],
    'dorm supervisor' => [Role::DormSupervisor, ['dorms']],
    'bursar' => [Role::Bursar, ['orders', 'plans', 'tuition']],
    'store manager' => [Role::StoreManager, ['orders', 'products', 'media']],
]);

test('a teacher writes the lessons of their own classes only', function () {
    Setting::saveGroup('academy', ['on' => true]);
    $teacher = person(Role::Instructor);
    $mine = Course::create(['title' => 'Mine', 'slug' => 'mine', 'audience' => 'members', 'published' => false]);
    $theirs = Course::create(['title' => 'Theirs', 'slug' => 'theirs', 'audience' => 'members', 'published' => true]);
    $term = Term::create(['name' => 'Now', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()]);
    SchoolClass::create(['term_id' => $term->id, 'course_id' => $mine->id, 'teachers' => [$teacher->id], 'published' => true]);
    $other = $theirs->lessons()->create(['title' => 'Not yours', 'position' => 1]);

    $this->actingAs($teacher)->get("/admin/courses/{$mine->id}/edit")->assertOk();
    $this->actingAs($teacher)->post("/admin/courses/{$mine->id}/lessons", ['title' => 'Week one', 'published' => true])->assertSessionHasNoErrors()->assertRedirect();
    $lesson = Lesson::where('course_id', $mine->id)->sole();
    $this->actingAs($teacher)->get("/admin/lessons/{$lesson->id}/edit")->assertOk();
    $this->actingAs($teacher)->post("/admin/courses/{$mine->id}/work", ['kind' => 'assignment', 'title' => 'Essay', 'published' => true, 'pass_mark' => 70])->assertSessionHasNoErrors();
    // They see it as students will, before the course is open.
    $this->actingAs($teacher)->get("/courses/mine/{$lesson->id}")->assertOk();

    // Not the price or who sees it, and nothing of another course.
    $this->actingAs($teacher)->put("/admin/courses/{$mine->id}", ['title' => 'Taken'])->assertForbidden();
    $this->actingAs($teacher)->get("/admin/courses/{$theirs->id}/edit")->assertForbidden();
    $this->actingAs($teacher)->post("/admin/courses/{$theirs->id}/lessons", ['title' => 'No'])->assertForbidden();
    $this->actingAs($teacher)->delete("/admin/lessons/{$other->id}")->assertForbidden();

    // Once the term is over, so is the writing.
    $term->update(['starts_on' => now()->subMonths(3)->toDateString(), 'ends_on' => now()->subDay()->toDateString()]);
    $this->actingAs($teacher)->get("/admin/courses/{$mine->id}/edit")->assertForbidden();
});

test('a person can hold several jobs, and a member holds none', function () {
    $admin = person(Role::Admin);
    $secretary = person(Role::Secretary);
    $this->actingAs($admin)->put("/admin/users/{$secretary->id}", ['name' => $secretary->name, 'email' => $secretary->email, 'role' => 'secretary', 'also' => ['bursar']])->assertSessionHasNoErrors();
    $this->actingAs($secretary->fresh())->get('/admin/orders')->assertOk();
    $this->actingAs($secretary->fresh())->get('/admin/applications')->assertOk();

    // Admin and editor are not jobs to be picked up this way.
    $this->actingAs($admin)->put("/admin/users/{$secretary->id}", ['name' => $secretary->name, 'email' => $secretary->email, 'role' => 'secretary', 'also' => ['admin']])->assertSessionHasErrors('also.0');

    $this->actingAs($admin)->put("/admin/users/{$secretary->id}", ['name' => $secretary->name, 'email' => $secretary->email, 'role' => 'member'])->assertSessionHasNoErrors();
    expect(User::find($secretary->id)->also)->toBeNull();
    $this->actingAs(User::find($secretary->id))->get('/admin/orders')->assertForbidden();
});

test('a teacher sees the work and questions of their own students only', function () {
    Setting::saveGroup('academy', ['on' => true]);
    [$teacher, $editor] = [person(Role::Instructor), person(Role::Editor)];
    [$mine, $other] = [person(Role::Member), person(Role::Member)];
    $course = Course::create(['title' => 'Shared', 'slug' => 'shared', 'audience' => 'members', 'published' => true]);
    $term = Term::create(['name' => 'Now', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()]);
    $class = SchoolClass::create(['term_id' => $term->id, 'course_id' => $course->id, 'teachers' => [$teacher->id], 'published' => true]);
    app(\App\Services\Academy::class)->register($class, $mine, byStaff: true);
    $work = $course->works()->create(['kind' => 'assignment', 'title' => 'Essay', 'published' => true]);
    [$ours, $theirs] = [$work->submissions()->create(['user_id' => $mine->id, 'status' => 'waiting']), $work->submissions()->create(['user_id' => $other->id, 'status' => 'waiting'])];
    [$asked, $elsewhere] = collect([$mine, $other])->map(fn (User $one) => \App\Models\CourseQuestion::create(['course_id' => $course->id, 'user_id' => $one->id, 'name' => $one->name, 'body' => 'Why?']))->all();

    $this->actingAs($teacher)->get("/admin/marking/{$ours->id}")->assertOk();
    $this->actingAs($teacher)->get("/admin/marking/{$theirs->id}")->assertNotFound();
    $this->actingAs($teacher)->put("/admin/marking/{$theirs->id}", ['status' => 'passed'])->assertNotFound();
    $this->actingAs($teacher)->get("/admin/questions/{$asked->id}")->assertOk();
    $this->actingAs($teacher)->get("/admin/questions/{$elsewhere->id}")->assertNotFound();
    $this->actingAs($teacher)->delete("/admin/questions/{$elsewhere->id}")->assertNotFound();
    $this->actingAs($editor)->get("/admin/marking/{$theirs->id}")->assertOk();

    // A course that names them to grade it is theirs too.
    $course->forceFill(['markers' => [$teacher->id]])->save();
    $this->actingAs($teacher)->get("/admin/marking/{$theirs->id}")->assertOk();
});
