<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Order;
use App\Models\PaymentPlan;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Term;
use App\Models\TuitionEntry;
use App\Services\Academy;
use App\Services\Tuition;

function school(array $settings = [], string $starts = '+1 week'): array
{
    Setting::saveGroup('academy', $settings + ['on' => true, 'by' => 'credit', 'rate' => 100, 'fee' => 25]);
    $term = Term::create(['name' => 'Spring', 'starts_on' => now()->modify($starts)->toDateString(), 'ends_on' => now()->addMonths(4)->toDateString()]);
    $classes = collect(['One', 'Two'])->map(function (string $title) use ($term) {
        $course = Course::create(['title' => $title, 'slug' => strtolower($title), 'audience' => 'members', 'published' => true]);

        return SchoolClass::create(['term_id' => $term->id, 'course_id' => $course->id, 'credits' => 3, 'published' => true]);
    });

    return [$term, ...$classes->all()];
}

test('registering charges by credit, with the term fee once, and leaving before the term takes it back', function () {
    [, $one, $two] = school();
    $student = person(Role::Member);
    $academy = app(Academy::class);

    $first = $academy->register($one->load('term', 'course'), $student);
    expect(Tuition::balance($student->id))->toBe(32500);
    $second = $academy->register($two->load('term', 'course'), $student);
    expect(Tuition::balance($student->id))->toBe(62500);

    $academy->drop($second->load('schoolClass.term', 'schoolClass.course'));
    expect(Tuition::balance($student->id))->toBe(32500);
    $academy->drop($first->load('schoolClass.term', 'schoolClass.course'));
    expect(Tuition::balance($student->id))->toBe(0);
});

test('a term price is charged once, and once the term has begun a drop leaves the charge', function () {
    [, $one, $two] = school(['by' => 'term', 'rate' => 900, 'fee' => 0], '-1 day');
    $student = person(Role::Member);
    $places = collect([$one, $two])->map(fn (SchoolClass $class) => app(Academy::class)->register($class->load('term', 'course'), $student));

    expect(Tuition::balance($student->id))->toBe(90000);
    $places->each(fn ($place) => app(Academy::class)->drop($place->load('schoolClass.term', 'schoolClass.course')));
    expect(Tuition::balance($student->id))->toBe(90000);
});

test('staff write in money and credits, and only those who handle money can', function () {
    [, $one] = school();
    $student = person(Role::Member);
    app(Academy::class)->register($one->load('term', 'course'), $student);
    $bursar = person(Role::Bursar);

    $this->actingAs($bursar)->get("/admin/academy/tuition/{$student->id}")->assertOk();
    $this->actingAs($bursar)->post("/admin/academy/tuition/{$student->id}", ['kind' => 'payment', 'amount' => '200', 'method' => 'check'])->assertSessionHasNoErrors();
    $this->actingAs($bursar)->post("/admin/academy/tuition/{$student->id}", ['kind' => 'credit', 'amount' => '25', 'description' => 'Scholarship'])->assertSessionHasNoErrors();
    expect(Tuition::balance($student->id))->toBe(10000);
    $this->actingAs($bursar)->get('/admin/academy/tuition')->assertOk();
    $this->actingAs(person(Role::Secretary))->get('/admin/academy/tuition')->assertForbidden();
    $this->actingAs($student)->get('/admin/academy/tuition')->assertForbidden();
});

test('a student pays part of what they owe, and it comes off the account', function () {
    [, $one] = school();
    $student = person(Role::Member);
    app(Academy::class)->register($one->load('term', 'course'), $student);

    $this->actingAs($student)->get('/academy/account')->assertOk()->assertSee('325');
    $this->actingAs($student)->post('/academy/account/pay', ['amount' => '400'])->assertSessionHasErrors('amount');
    $this->actingAs($student)->post('/academy/account/pay', ['amount' => '100'])->assertRedirect();
    $order = Order::sole();
    expect($order->total)->toBe(10000);
    $this->actingAs($student)->get('/order/'.$order->token)->assertOk();
    expect(Tuition::balance($student->id))->toBe(32500);

    $order->update(['status' => 'paid', 'paid_at' => now()]);
    expect(Tuition::balance($student->id))->toBe(22500);
    // Given back, it is owed again.
    $order->update(['status' => 'cancelled']);
    expect(Tuition::balance($student->id))->toBe(32500);
});

test('set payments come off as each arrives, and what is to come is not asked for again', function () {
    [, $one] = school(['fee' => 0]);
    $student = person(Role::Member);
    app(Academy::class)->register($one->load('term', 'course'), $student);
    $order = app(Tuition::class)->order($student, 30000, 'en');
    $plan = PaymentPlan::create(['order_id' => $order->id, 'user_id' => $student->id, 'count' => 3, 'amount' => 10000, 'currency' => $order->currency, 'status' => 'active', 'subscription' => 'I-TEST', 'live' => false]);

    $plan->update(['paid' => 1]);
    $order->update(['status' => 'paid', 'paid_at' => now()]);
    expect([Tuition::balance($student->id), Tuition::due($student->id)])->toBe([20000, 0]);

    $plan->update(['paid' => 3, 'status' => 'done']);
    expect(Tuition::balance($student->id))->toBe(0)->and(TuitionEntry::where('kind', 'payment')->count())->toBe(1);
});

test('a hold stops the next term and the transcript only when the site turns it on', function () {
    [$term, $one] = school();
    $student = person(Role::Member);
    TuitionEntry::create(['user_id' => $student->id, 'kind' => 'charge', 'description' => 'Last year', 'amount' => 5000]);

    expect(app(Academy::class)->refusal($one->load('term', 'course'), $student))->toBeNull();
    $this->actingAs($student)->get('/academy/transcript')->assertOk();

    Setting::saveGroup('academy', ['on' => true, 'hold' => true]);
    expect(app(Academy::class)->refusal($one, $student))->not->toBeNull();
    $this->actingAs($student)->get('/academy/transcript')->assertRedirect('/academy/account');
});

test('the rates are saved on the settings page', function () {
    $this->actingAs(person(Role::Admin))->post('/admin/settings/academy', ['on' => true, 'by' => 'credit', 'rate' => '120', 'fee' => '', 'parts' => 4, 'remind' => 0, 'hold' => false, 'programs' => [['id' => 7, 'by' => 'term', 'rate' => '900'], ['id' => 8, 'by' => '', 'rate' => '']]])->assertSessionHasNoErrors();
    expect(Setting::group('academy'))->toMatchArray(['by' => 'credit', 'rate' => '120', 'parts' => 4, 'remind' => 0, 'programs' => [7 => ['by' => 'term', 'rate' => '900']]]);
});

test('a standing discount follows the classes, leaves the fee alone, and can be ended', function () {
    [, $one, $two] = school();
    $student = person(Role::Member);
    $bursar = person(Role::Bursar);
    $this->actingAs($bursar)->post('/admin/academy/tuition/discount', ['student' => $student->id, 'percent' => '50', 'reason' => 'Family'])->assertSessionHasNoErrors();
    $this->actingAs($bursar)->get('/admin/academy/tuition')->assertOk();

    app(Academy::class)->register($one->load('term', 'course'), $student);
    expect(Tuition::balance($student->id))->toBe(17500);
    $place = app(Academy::class)->register($two->load('term', 'course'), $student);
    expect(Tuition::balance($student->id))->toBe(32500);
    app(Academy::class)->drop($place->load('schoolClass.term', 'schoolClass.course'));
    expect(Tuition::balance($student->id))->toBe(17500);

    $discount = \App\Models\TuitionDiscount::sole();
    $this->actingAs($bursar)->get("/admin/academy/tuition/{$student->id}")->assertOk();
    $this->actingAs($bursar)->delete("/admin/academy/tuition/{$student->id}/discount/{$discount->id}")->assertSessionHasNoErrors();
    expect(Tuition::balance($student->id))->toBe(32500);
});

test('a tuition code comes off once, and is no good in the shop', function () {
    [, $one] = school();
    $student = person(Role::Member);
    $code = \App\Models\DiscountCode::create(['code' => 'SCHOLAR', 'percent' => 100, 'active' => true, 'tuition' => true, 'most_uses' => 1]);
    expect($code->off([['product' => 1, 'total' => 1000]]))->toBe([0]);

    $this->actingAs($student)->post('/academy/account/code', ['code' => 'scholar'])->assertSessionHasErrors('code');
    app(Academy::class)->register($one->load('term', 'course'), $student);
    $this->actingAs($student)->get('/academy/account')->assertOk()->assertSee('name="code"', false);
    $this->actingAs($student)->post('/academy/account/code', ['code' => 'scholar'])->assertSessionHasNoErrors();
    expect(Tuition::balance($student->id))->toBe(2500)->and($code->fresh()->uses)->toBe(1);
    $this->actingAs($student)->post('/academy/account/code', ['code' => 'scholar'])->assertSessionHasErrors('code');
});
