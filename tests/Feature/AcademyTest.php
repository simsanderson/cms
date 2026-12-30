<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Registration;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Term;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

test('a site without the academy has none of it', function () {
    $this->actingAs(person(Role::Member))->get('/academy')->assertNotFound();
    $this->actingAs(person(Role::Owner))->get('/admin/academy/classes')->assertNotFound();
    $this->get('/account')->assertOk()->assertDontSee('Register for classes');
});

test('a term, a class, registration with seats and a waiting list, and attendance', function () {
    Mail::fake();
    $editor = person(Role::Editor);
    [$teacher, $other] = [person(Role::Instructor), person(Role::Instructor)];
    [$ann, $bo] = [person(Role::Member), person(Role::Member)];
    $course = Course::create(['title' => 'Listening', 'slug' => 'listening', 'audience' => 'members', 'published' => true, 'price' => 0, 'approval' => true]);
    $first = Course::create(['title' => 'Basics', 'slug' => 'basics', 'audience' => 'members', 'published' => true]);

    $this->actingAs($editor)->post('/admin/settings/academy', ['on' => true])->assertForbidden();
    $this->actingAs(person(Role::Owner, true))->post('/admin/settings/academy', ['on' => true])->assertRedirect();

    $this->actingAs($editor)->post('/admin/academy/terms', ['name' => 'Fall', 'starts_on' => now()->subDay()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()])->assertRedirect()->assertSessionHasNoErrors();
    $term = Term::sole();
    $this->actingAs($editor)->post('/admin/academy/classes', ['term_id' => $term->id, 'course_id' => $course->id, 'teachers' => [(string) $teacher->id], 'days' => ['mon', 'wed'], 'starts_at' => '09:00', 'ends_at' => '10:30', 'seats' => 1, 'credits' => 3, 'published' => true])->assertSessionHasNoErrors();
    $class = SchoolClass::sole();

    $this->actingAs($ann)->get('/academy')->assertOk()->assertSee('Listening')->assertSee('1 seat left');
    $this->actingAs($ann)->post("/academy/{$class->id}/register")->assertSessionHasNoErrors();
    $this->actingAs($bo)->post("/academy/{$class->id}/register")->assertSessionHasNoErrors();

    $places = fn () => Registration::orderBy('id')->pluck('status')->all();
    expect($places())->toBe(['registered', 'waiting'])
        ->and(Enrollment::running()->where('user_id', $ann->id)->where('course_id', $course->id)->exists())->toBeTrue()
        ->and(Enrollment::where('user_id', $bo->id)->exists())->toBeFalse();
    $this->actingAs($ann)->get('/account')->assertOk()->assertSee('Listening')->assertSee('Register for classes');

    // Only its own teacher, or an editor.
    $this->actingAs($other)->get("/admin/academy/classes/{$class->id}")->assertForbidden();
    $this->actingAs($teacher)->get('/admin/academy/classes')->assertOk();
    $this->actingAs($teacher)->get("/admin/academy/classes/{$class->id}")->assertOk();
    $this->actingAs($teacher)->post("/admin/academy/classes/{$class->id}/students", ['email' => $bo->email])->assertForbidden();
    $this->actingAs($teacher)->post("/admin/academy/classes/{$class->id}/attendance", ['date' => now()->toDateString(), 'marks' => [$ann->id => 'absent', $bo->id => 'present']])->assertSessionHasNoErrors();
    expect(DB::table('academy_attendance')->pluck('state', 'user_id')->all())->toBe([$ann->id => 'absent']);

    // A seat given up goes to the next in line, who can then open the course.
    $this->actingAs($ann)->post("/academy/{$class->id}/drop")->assertRedirect();
    expect($places())->toBe(['dropped', 'registered'])
        ->and(Enrollment::running()->where('user_id', $ann->id)->exists())->toBeFalse()
        ->and(Enrollment::running()->where('user_id', $bo->id)->where('course_id', $course->id)->exists())->toBeTrue();

    // A course to be finished first holds them back, but not staff adding them.
    $class->update(['requires_course_id' => $first->id, 'seats' => null]);
    $this->actingAs($ann)->post("/academy/{$class->id}/register")->assertSessionHasErrors('class'.$class->id);
    $this->actingAs($editor)->post("/admin/academy/classes/{$class->id}/students", ['email' => $ann->email])->assertSessionHasNoErrors();
    expect($places())->toBe(['registered', 'registered']);

    $this->actingAs($editor)->delete("/admin/academy/terms/{$term->id}");
    expect(Term::count())->toBe(1);
    $this->actingAs($editor)->delete("/admin/academy/classes/{$class->id}")->assertRedirect();
    expect(SchoolClass::count())->toBe(0)->and(Enrollment::running()->count())->toBe(0);
});
