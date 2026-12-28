<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\DiscountCode;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\Program;
use App\Models\ProgramStudent;

function paidCourse(array $more = []): Course
{
    $course = Course::create($more + ['title' => 'Grief', 'slug' => 'grief', 'audience' => 'all', 'published' => true, 'price' => 2500, 'months' => 6]);
    $course->lessons()->create(['title' => 'First', 'position' => 1, 'published' => true]);

    return $course;
}

/** What settling a payment does to the order. */
function pay(Order $order, string $status = 'paid'): void
{
    $order->settle(['purchase_units' => [['payments' => ['captures' => [['id' => 'C1', 'status' => $status === 'paid' ? 'COMPLETED' : 'PENDING', 'amount' => ['currency_code' => $order->currency, 'value' => '25.00']]]]]]]);
}

test('a course with a price is shut until it is paid for, and shut again when the order is cancelled', function () {
    $course = paidCourse();
    $lesson = $course->lessons()->sole();
    $this->get('/courses/grief')->assertOk()->assertSee('25.00')->assertSee('Sign in to enroll')->assertDontSee('Start the first lesson');
    $this->get("/courses/grief/{$lesson->id}")->assertRedirect('/courses/grief');
    $this->get('/courses/grief/enroll')->assertRedirect('/admin/login');

    $member = person(Role::Member);
    $this->actingAs($member)->get('/courses/grief')->assertSee('Enroll');
    // A plain visit, as after signing in, orders nothing.
    $this->get('/courses/grief/enroll')->assertRedirect('/courses/grief');
    expect(Order::count())->toBe(0);

    $this->post('/courses/grief/enroll');
    $this->post('/courses/grief/enroll');
    $order = Order::with('items')->sole();
    expect($order->total)->toBe(2500)->and($order->enrolls())->toBeTrue()->and(Enrollment::count())->toBe(0);
    $this->get('/order/'.$order->token)->assertSee('Pay with PayPal')->assertDontSee('Back to the cart');

    pay($order);
    expect(Enrollment::sole()->ends_at->isSameDay(now()->addMonthsNoOverflow(6)))->toBeTrue();
    $this->get("/courses/grief/{$lesson->id}")->assertOk();
    $this->get('/courses/grief')->assertSee('You are enrolled until')->assertSee('Start the first lesson');
    $this->get('/account')->assertSee('Grief')->assertSee('Open until');
    $this->get('/order/'.$order->token)->assertSee('Go to the course');

    $order->update(['status' => 'cancelled']);
    $this->get("/courses/grief/{$lesson->id}")->assertRedirect('/courses/grief');
});

test('a payment PayPal holds lets nobody in, and a run out enrollment can be bought again', function () {
    $course = paidCourse(['months' => 1]);
    $this->actingAs(person(Role::Member))->post('/courses/grief/enroll');
    $order = Order::sole();
    pay($order, 'held');
    expect(Enrollment::count())->toBe(0);
    $this->post('/courses/grief/enroll')->assertRedirect('/order/'.$order->token);

    pay($order->refresh());
    expect(Enrollment::count())->toBe(1);
    $this->post('/courses/grief/enroll');
    expect(Order::count())->toBe(1);

    $this->travel(2)->months();
    $this->get('/courses/grief/'.$course->lessons()->sole()->id)->assertRedirect('/courses/grief');
    $this->post('/courses/grief/enroll');
    expect(Order::count())->toBe(2);
});

test('a price changed before paying is not charged at the old one', function () {
    $course = paidCourse();
    $this->actingAs(person(Role::Member))->post('/courses/grief/enroll');
    $course->update(['price' => 3000]);
    $order = Order::sole();
    $this->post('/order/'.$order->token.'/pay')->assertRedirect('/order/'.$order->token)->assertSessionHasErrors('order');
    $this->post('/courses/grief/enroll');
    expect(Order::sole()->total)->toBe(3000);
});

test('enrolling in a program opens its courses, and a free one needs no order', function () {
    $course = paidCourse(['price' => null, 'months' => null]);
    $program = Program::create(['title' => 'Track', 'slug' => 'track', 'audience' => 'all', 'published' => true, 'price' => 0]);
    $program->courses()->attach($course->id, ['position' => 1]);
    $member = person(Role::Member);

    $this->actingAs($member)->get('/courses/grief')->assertSee('It is also part of:')->assertSee('Track');
    $this->get('/programs/track')->assertSee('Free')->assertSee('Enroll');
    $this->post('/programs/track/enroll')->assertRedirect('/programs/track');
    expect(Order::count())->toBe(0)->and(ProgramStudent::where('user_id', $member->id)->count())->toBe(1);
    $this->get('/courses/grief/'.$course->lessons()->sole()->id)->assertOk();

    // Already in through the program, so the course is not sold to them as well.
    $course->update(['price' => 2500]);
    $this->get('/courses/grief')->assertDontSee('25.00');
    $this->post('/courses/grief/enroll');
    expect(Order::count())->toBe(0);
});

test('staff enroll someone without payment and can end it', function () {
    $course = paidCourse();
    $member = person(Role::Member);
    $this->actingAs(person(Role::Editor));
    $this->post('/admin/enrollments', ['email' => 'nobody@example.test', 'what' => "course:{$course->id}"])->assertSessionHasErrors('email');
    $this->post('/admin/enrollments', ['email' => $member->email, 'what' => "course:{$course->id}"])->assertSessionHasNoErrors();
    $this->get('/admin/enrollments')->assertOk()->assertSee('Without payment');
    $this->delete('/admin/enrollments/'.Enrollment::sole()->id);
    expect(Enrollment::running()->count())->toBe(0);

    $this->put("/admin/courses/{$course->id}", ['title' => 'Grief', 'slug' => 'grief', 'audience' => 'all', 'published' => true, 'price' => '12.50', 'months' => 3])->assertSessionHasNoErrors();
    expect($course->refresh()->only('price', 'months'))->toBe(['price' => 1250, 'months' => 3]);
    $this->put("/admin/courses/{$course->id}", ['title' => 'Grief', 'slug' => 'grief', 'audience' => 'all', 'published' => true, 'price' => ''])->assertSessionHasNoErrors();
    expect($course->refresh()->price)->toBeNull();
});

test('a discount code comes off a course, only one made for it, and can make it free', function () {
    $course = paidCourse();
    $other = Course::create(['title' => 'Other', 'slug' => 'other', 'audience' => 'all', 'published' => true]);
    $half = DiscountCode::create(['code' => 'HALF', 'percent' => 50, 'courses' => [$course->id]]);
    DiscountCode::create(['code' => 'ELSE', 'percent' => 50, 'courses' => [$other->id]]);
    DiscountCode::create(['code' => 'GOODS', 'percent' => 50, 'products' => [99]]);
    $free = DiscountCode::create(['code' => 'FREE', 'percent' => 100, 'most_uses' => 1]);

    $this->actingAs(person(Role::Member))->post('/courses/grief/enroll');
    $order = Order::sole();
    $address = '/order/'.$order->token;

    foreach (['ELSE', 'GOODS', 'nothing'] as $wrong) {
        $this->post($address.'/code', ['code' => $wrong])->assertSessionHasErrors('code');
    }

    $this->post($address.'/code', ['code' => 'half'])->assertSessionHasNoErrors();
    expect($order->refresh()->only('discount', 'total', 'code'))->toBe(['discount' => 1250, 'total' => 1250, 'code' => 'HALF']);
    $this->get($address)->assertSee('Code HALF')->assertSee('Pay with PayPal');

    // A code turned off since is not honoured at payment.
    $half->update(['active' => false]);
    $this->post($address.'/pay')->assertSessionHasErrors('order');

    $this->post($address.'/code', ['code' => 'FREE']);
    $this->get($address)->assertSee('Finish, nothing to pay');
    $this->post($address.'/pay')->assertRedirect($address);
    expect(Enrollment::running()->count())->toBe(1)->and($free->refresh()->uses)->toBe(1);
});

test('staff limit a code to courses', function () {
    $course = paidCourse();
    $this->actingAs(person(Role::Owner, true));
    $this->post('/admin/discounts', ['code' => 'ONE', 'percent' => 10, 'courses' => [$course->id], 'active' => true])->assertSessionHasNoErrors();
    expect(DiscountCode::sole()->courses)->toBe([$course->id]);
    $this->get('/admin/discounts')->assertOk();
});
