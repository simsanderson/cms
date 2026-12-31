<?php

use App\Enums\Role;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Term;
use App\Models\Course;

test('each screen that adds a person searches only for those who may use it', function () {
    Setting::saveGroup('academy', ['on' => true]);
    $secretary = person(Role::Secretary);
    $supervisor = person(Role::DormSupervisor);
    $student = person(Role::Member);
    $student->forceFill(['name' => 'Ruth Moabite'])->save();

    foreach (['/admin/academy/classes/people', '/admin/enrollments/people'] as $url) {
        $this->actingAs($secretary)->getJson("$url?q=moab")->assertOk()->assertExactJson([['id' => $student->id, 'name' => 'Ruth Moabite', 'email' => $student->email]]);
        $this->actingAs($supervisor)->getJson("$url?q=moab")->assertForbidden();
        $this->actingAs($student)->getJson("$url?q=moab")->assertForbidden();
    }

    $this->actingAs($supervisor)->getJson('/admin/academy/dorms/people?q=moab')->assertOk()->assertJsonCount(1);
    $this->actingAs($secretary)->getJson('/admin/academy/dorms/people?q=moab')->assertForbidden();
    $this->actingAs($secretary)->getJson('/admin/programs/people?q=moab')->assertForbidden();
    $this->actingAs(person(Role::Principal))->getJson('/admin/programs/people?q=moab')->assertOk()->assertJsonCount(1);
    $this->actingAs($secretary)->getJson('/admin/enrollments/people?q=m')->assertExactJson([]);
});

test('a teacher finds their classes on the dashboard', function () {
    Setting::saveGroup('academy', ['on' => true]);
    $teacher = person(Role::Instructor);
    $term = Term::create(['name' => 'Spring', 'starts_on' => now()->subWeek()->toDateString(), 'ends_on' => now()->addMonths(4)->toDateString()]);
    $course = Course::create(['title' => 'Romans', 'slug' => 'romans', 'audience' => 'all']);
    SchoolClass::create(['course_id' => $course->id, 'term_id' => $term->id, 'teachers' => [$teacher->id]]);
    SchoolClass::create(['course_id' => $course->id, 'term_id' => $term->id, 'section' => 'B', 'teachers' => []]);

    $this->actingAs($teacher)->get('/admin')->assertOk()->assertInertia(fn ($page) => $page->has('classes', 1)->where('classes.0.grades', true));
    $this->actingAs(person(Role::Secretary))->get('/admin')->assertOk()->assertInertia(fn ($page) => $page->has('classes', 0));
});
