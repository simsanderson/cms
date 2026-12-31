<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Media;
use App\Models\Order;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Term;
use App\Models\TuitionEntry;
use App\Services\Academy;
use App\Services\Gradebook;
use App\Services\Progress;

function reviewClass(string $starts = '-1 week', string $ends = '+1 month'): SchoolClass
{
    Setting::saveGroup('academy', ['on' => true, 'by' => 'credit', 'rate' => 100, 'fee' => 0]);
    $term = Term::create(['name' => 'Spring', 'starts_on' => now()->modify($starts)->toDateString(), 'ends_on' => now()->modify($ends)->toDateString()]);
    $course = Course::create(['title' => 'Survey', 'slug' => 'survey', 'audience' => 'members', 'published' => true]);

    return SchoolClass::create(['term_id' => $term->id, 'course_id' => $course->id, 'credits' => 3, 'published' => true])->load('term', 'course');
}

function libraryFile(?int $by = null): Media
{
    return Media::forceCreate(['user_id' => $by, 'disk' => 'uploads', 'name' => 'x', 'path' => 'x.pdf', 'type' => 'application/pdf', 'ext' => 'pdf', 'size' => 1, 'title' => 'Paper', 'audience' => 'all']);
}

test('a passing grade finishes the course, whether or not the lessons were ticked', function () {
    $class = reviewClass();
    $class->course->lessons()->create(['title' => 'One', 'published' => true, 'position' => 1]);
    $student = person(Role::Member);
    app(Academy::class)->register($class, $student);
    $gradebook = app(Gradebook::class);
    $class->forceFill(['pass_fail' => true])->save();
    $class->registrations()->update(['grade_override' => 'P']);
    $gradebook->release($class->fresh(['term', 'course']));

    expect(app(Progress::class)->course($class->course, $student->id)->complete)->toBeFalse()
        ->and(\Illuminate\Support\Facades\DB::table('course_finishes')->where('user_id', $student->id)->count())->toBe(1);
});

test('a teacher may only put their own files with a lesson', function () {
    Setting::saveGroup('academy', ['on' => true]);
    $teacher = person(Role::Instructor);
    $class = reviewClass();
    $class->update(['teachers' => [$teacher->id]]);
    $theirs = libraryFile();
    $lesson = ['title' => 'One', 'published' => true, 'files' => [$theirs->id]];

    $this->actingAs($teacher)->post("/admin/courses/{$class->course_id}/lessons", $lesson)->assertSessionHasErrors('files');
    expect(Lesson::count())->toBe(0)->and($theirs->fresh()->disk)->toBe('uploads');

    $this->actingAs(person(Role::Editor))->post("/admin/courses/{$class->course_id}/lessons", ['files' => []] + $lesson)->assertSessionHasNoErrors();
});

test('a part-paid tuition order that is stopped keeps what was received, and worked-out charges cannot be removed', function () {
    $class = reviewClass();
    $student = person(Role::Member);
    app(Academy::class)->register($class, $student);
    $order = Order::create(['token' => 't', 'user_id' => $student->id, 'name' => 'S', 'email' => $student->email, 'language' => 'en', 'status' => 'waiting', 'currency' => 'USD', 'subtotal' => 30000, 'total' => 30000]);
    $order->items()->create(['title' => 'Tuition', 'kind' => 'tuition', 'price' => 30000, 'quantity' => 1]);
    $order->plan()->create(['user_id' => $student->id, 'count' => 4, 'amount' => 7500, 'currency' => 'USD', 'paid' => 2, 'status' => 'active', 'subscription' => 'I-1', 'live' => false]);
    $order->forceFill(['status' => 'paid'])->save();
    $order->forceFill(['status' => 'cancelled'])->save();

    expect((int) TuitionEntry::where('source', 'order:'.$order->id)->value('amount'))->toBe(-15000);

    $charge = TuitionEntry::where('kind', 'charge')->first();
    $this->actingAs(person(Role::Admin))->delete("/admin/academy/tuition/{$student->id}/{$charge->id}")->assertNotFound();
});

test('new order numbers start above those brought from an old shop', function () {
    $order = fn (array $more = []) => Order::create($more + ['token' => \Illuminate\Support\Str::random(20), 'name' => 'S', 'email' => 's@example.com', 'language' => 'en', 'status' => 'paid', 'currency' => 'USD', 'subtotal' => 1, 'total' => 1]);
    $order(['old_number' => '1500']);

    expect($order()->number())->toBe('1501');
});

test('a file kept for staff that a lesson holds is not handed to another teacher by its number', function () {
    $class = reviewClass();
    $file = libraryFile();
    $file->update(['audience' => 'staff']);
    $class->course->lessons()->create(['title' => 'One', 'files' => [$file->id], 'published' => true]);

    $this->actingAs(person(Role::Instructor))->get("/private/{$file->id}/file")->assertForbidden();
});

test('an address typed at sign-up but never proved does not keep its password when an import finds it', function () {
    $typed = person(Role::Member);
    $typed->forceFill(['pending' => 'email', 'password' => 'typed-by-a-stranger-1'])->save();
    $typed->claimFromImport();

    expect(\Illuminate\Support\Facades\Hash::check('typed-by-a-stranger-1', $typed->fresh()->password))->toBeFalse()
        ->and($typed->fresh()->pending)->toBeNull();

    $proved = person(Role::Member);
    $was = $proved->password;
    $proved->claimFromImport();
    expect($proved->fresh()->password)->toBe($was);
});

test('an event ending on another day needs the time it ends', function () {
    $this->actingAs(person(Role::Admin))->post('/admin/events', [
        'title' => 'Camp', 'slug' => 'camp', 'start_date' => '2027-06-01', 'start_time' => '09:00', 'end_date' => '2027-06-03', 'timezone' => 'UTC', 'published' => true, 'audience' => 'all', 'party' => 1,
    ])->assertSessionHasErrors('end_time');
});
