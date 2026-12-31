<?php

use App\Enums\Role;
use App\Models\DormAssignment;
use App\Models\DormRoom;
use App\Models\Setting;
use App\Models\Term;
use App\Services\Tuition;

function dorm(array $room = []): array
{
    Setting::saveGroup('academy', ['on' => true]);
    $term = Term::create(['name' => 'Spring', 'starts_on' => now()->addWeek()->toDateString(), 'ends_on' => now()->addMonths(4)->toDateString()]);

    return [$term, DormRoom::create($room + ['building' => 'North', 'name' => '1', 'beds' => 2, 'charge' => 50000])];
}

test('a bed is given, charged, seen by its student, and taken back before the term', function () {
    [$term, $room] = dorm();
    $staff = person(Role::DormSupervisor);
    $student = person(Role::Member);

    $this->actingAs($staff)->post("/admin/academy/dorms/{$room->id}", ['student' => $student->id, 'term_id' => $term->id])->assertSessionHasNoErrors();
    expect(DormAssignment::sole()->bed)->toBe(1)->and(Tuition::balance($student->id))->toBe(50000);
    $this->actingAs($staff)->get("/admin/academy/dorms/{$room->id}")->assertOk();
    $this->actingAs($student)->get('/account')->assertOk()->assertSee('North 1, bed 1');

    // Moving changes the charge; there is one bed a term.
    $other = DormRoom::create(['building' => 'North', 'name' => '2', 'beds' => 1, 'charge' => 40000]);
    $this->actingAs($staff)->post("/admin/academy/dorms/{$other->id}", ['student' => $student->id, 'term_id' => $term->id])->assertSessionHasNoErrors();
    expect(DormAssignment::sole()->room_id)->toBe($other->id)->and(Tuition::balance($student->id))->toBe(40000);

    $this->actingAs($staff)->delete("/admin/academy/dorms/{$other->id}/".DormAssignment::sole()->id)->assertSessionHasNoErrors();
    expect(DormAssignment::count())->toBe(0)->and(Tuition::balance($student->id))->toBe(0);
});

test('a full room takes no more, and a room for women takes no man', function () {
    [$term, $room] = dorm(['beds' => 1, 'for' => 'women']);
    $staff = person(Role::DormSupervisor);
    [$first, $second] = [person(Role::Member), person(Role::Member)];
    $give = fn ($student, array $more = []) => $this->actingAs($staff)->post("/admin/academy/dorms/{$room->id}", $more + ['student' => $student->id, 'term_id' => $term->id]);

    $give($first)->assertSessionHasErrors('student');
    $give($first, ['sex' => 'male'])->assertSessionHasErrors('student');
    $give($first, ['sex' => 'female'])->assertSessionHasNoErrors();
    $give($second, ['sex' => 'female'])->assertSessionHasErrors('student');
    expect(DormAssignment::count())->toBe(1)->and($first->fresh()->sex)->toBe('female');

    // Not deleted from under them.
    $this->actingAs($staff)->delete("/admin/academy/dorms/{$room->id}");
    expect(DormRoom::count())->toBe(1);
    $this->actingAs($first)->get('/admin/academy/dorms')->assertForbidden();
});

test('a room is added and changed with a form', function () {
    dorm();
    $staff = person(Role::DormSupervisor);

    $this->actingAs($staff)->post('/admin/academy/dorms', ['building' => 'South', 'name' => '4', 'beds' => 3, 'for' => '', 'charge' => '250'])->assertSessionHasNoErrors();
    expect(DormRoom::where('building', 'South')->sole()->charge)->toBe(25000);
    $this->actingAs($staff)->post('/admin/academy/dorms', ['building' => 'South', 'name' => '4', 'beds' => 1])->assertSessionHasErrors('name');
    $this->actingAs($staff)->get('/admin/academy/dorms')->assertOk();
});
