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

test('a gradebook, released grades and a transcript', function () {
    Mail::fake();
    Setting::saveGroup('academy', ['on' => true]);
    [$teacher, $other] = [person(Role::Instructor), person(Role::Instructor)];
    [$ann, $bo] = [person(Role::Member), person(Role::Member)];
    $course = Course::create(['title' => 'Listening', 'slug' => 'listening', 'audience' => 'members', 'published' => true]);
    $essay = $course->works()->create(['kind' => 'assignment', 'title' => 'Essay', 'published' => true]);
    $term = Term::create(['name' => 'Fall', 'starts_on' => now()->subMonth()->toDateString(), 'ends_on' => now()->addMonth()->toDateString()]);
    $class = SchoolClass::create(['term_id' => $term->id, 'course_id' => $course->id, 'teachers' => [$teacher->id], 'credits' => 3, 'published' => true]);
    app(\App\Services\Academy::class)->register($class, $ann, byStaff: true);
    app(\App\Services\Academy::class)->register($class, $bo, byStaff: true);
    $essay->submissions()->create(['user_id' => $ann->id, 'status' => 'passed', 'score' => 80]);
    $path = "/admin/academy/classes/{$class->id}/grades";

    $this->actingAs($other)->get($path)->assertForbidden();
    $this->actingAs($teacher)->post("$path/coursework")->assertSessionHasNoErrors();
    $this->actingAs($teacher)->post("$path/items", ['name' => 'Participation', 'weight' => 3])->assertSessionHasNoErrors();
    [$work, $mine] = \App\Models\GradeItem::orderBy('id')->get()->all();
    $this->actingAs($teacher)->get($path)->assertOk();
    $this->actingAs($teacher)->post($path, ['scores' => [$ann->id => [$mine->id => 100]]])->assertSessionHasNoErrors();

    // (80 × 1 + 100 × 3) / 4 = 95; Bo has nothing, which counts as 0.
    $this->actingAs($ann)->get('/academy/grades')->assertOk()->assertSee('Participation')->assertSee('95');
    $this->actingAs($teacher)->post("$path/release")->assertSessionHasNoErrors();
    expect(\App\Models\Grade::where('user_id', $ann->id)->value('grade'))->toBe('A')
        ->and(\App\Models\Grade::where('user_id', $bo->id)->value('grade'))->toBe('F');
    $this->actingAs($ann)->get('/academy/transcript')->assertOk()->assertSee('Listening')->assertSee('4.00')->assertSee('Credits earned: 3');

    // Released grades stay put until taken back, and the student cannot walk away from them.
    $this->actingAs($teacher)->post($path, ['scores' => [$bo->id => [$mine->id => 100]]])->assertStatus(409);
    $this->actingAs($ann)->post("/academy/{$class->id}/drop")->assertForbidden();
    $this->actingAs($teacher)->post("$path/take-back");
    expect(\App\Models\Grade::count())->toBe(0);

    // A grade chosen by hand stands over the scores, and incomplete stays out of the average.
    $this->actingAs($teacher)->post($path, ['finals' => [$bo->id => 'I']])->assertSessionHasNoErrors();
    $this->actingAs($teacher)->post("$path/release");
    $record = app(\App\Services\Gradebook::class)->transcript($bo->id);
    expect($record['average'])->toBeNull()->and($record['earned'])->toBe(0.0);

    // The record outlives the class, and only editors see another person's.
    $this->actingAs(person(Role::Editor))->delete("/admin/academy/classes/{$class->id}");
    $this->actingAs(person(Role::Editor))->get("/admin/academy/transcripts/{$ann->id}")->assertOk()->assertSee('Listening');
    $this->actingAs($teacher)->get("/admin/academy/transcripts/{$ann->id}")->assertForbidden();
});

test('a letter scale that cannot be read is refused', function () {
    $owner = person(Role::Owner, true);
    $this->actingAs($owner)->post('/admin/settings/academy', ['on' => true, 'scale' => "A 90\nF 0 0"])->assertSessionHasErrors('scale');
    $this->actingAs($owner)->post('/admin/settings/academy', ['on' => true, 'scale' => "A 90 4\nB 50 3"])->assertSessionHasErrors('scale');
    $this->actingAs($owner)->post('/admin/settings/academy', ['on' => true, 'scale' => '', 'pass' => ''])->assertSessionHasNoErrors();
    expect(\App\Services\Gradebook::scaleText())->toBe(\App\Services\Gradebook::SCALE);
});
