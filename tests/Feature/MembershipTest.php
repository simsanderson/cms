<?php

use App\Enums\Role;
use App\Models\Enrollment;
use App\Models\MemberLevel;
use App\Models\Order;
use App\Models\Page;
use App\Support\Audience;
use Illuminate\Support\Facades\Mail;

test('a page kept to a level that can be joined offers it, and joining free opens it', function () {
    $level = MemberLevel::create(['name' => 'Friends', 'rank' => 1, 'price' => 0, 'about' => 'Extra reading']);
    $higher = MemberLevel::create(['name' => 'Staff picked', 'rank' => 5]);
    Page::create(['title' => 'Inside', 'slug' => 'inside', 'body' => '<p>The secret words</p>', 'published' => true, 'audience' => "level:{$level->id}"]);
    Page::create(['title' => 'Closed', 'slug' => 'closed', 'published' => true, 'audience' => "level:{$higher->id}"]);

    $this->get('/inside')->assertForbidden()->assertSee('Inside')->assertSee('Friends')->assertDontSee('The secret words');
    $this->get('/closed')->assertRedirect();
    $this->get('/membership')->assertOk()->assertSee('Extra reading')->assertDontSee('Staff picked');

    $this->actingAs($user = person(Role::Member));
    $this->post("/membership/{$higher->id}/join")->assertNotFound();
    $this->post("/membership/{$level->id}/join")->assertRedirect('/membership');
    $this->post("/membership/{$level->id}/join");
    $this->get('/inside')->assertOk()->assertSee('The secret words');
    $this->get('/closed')->assertForbidden();
    expect(Enrollment::count())->toBe(1);
});

test('a paid membership opens on payment, runs out, renews from where it ends and ends on cancelling', function () {
    Mail::fake();
    $level = MemberLevel::create(['name' => 'Gold', 'rank' => 2, 'price' => 1000, 'months' => 1]);
    $user = person(Role::Member);
    $this->actingAs($user);
    $allowed = fn () => (new Audience($user->fresh()))->allows("level:{$level->id}");

    $this->post("/membership/{$level->id}/join");
    $order = Order::sole();
    expect($order->only('total', 'status'))->toBe(['total' => 1000, 'status' => 'waiting'])->and($order->enrolls())->toBeTrue()->and($allowed())->toBeFalse();
    $this->get('/order/'.$order->token)->assertOk()->assertSee('Gold');

    $order->update(['status' => 'paid']);
    expect($allowed())->toBeTrue();
    $first = Enrollment::sole()->ends_at;
    $this->get('/account')->assertSee('Gold')->assertSee('Renew or change');

    $this->post("/membership/{$level->id}/join");
    $again = Order::latest('id')->first();
    $again->update(['status' => 'paid']);
    expect(Enrollment::latest('id')->first()->ends_at->toDateString())->toBe($first->copy()->addMonthsNoOverflow(1)->toDateString());

    $again->update(['status' => 'cancelled']);
    expect($allowed())->toBeTrue();
    $this->travel(2)->months();
    expect($allowed())->toBeFalse();
});

test('staff set the price of a level, and give a membership without payment', function () {
    $this->actingAs(person(Role::Owner, twoStep: true));
    $this->post('/admin/member-levels', ['name' => 'Gold', 'rank' => 2, 'price' => '12.50', 'months' => 12, 'about' => ''])->assertSessionHasNoErrors();
    $level = MemberLevel::sole();
    expect($level->only('price', 'months'))->toBe(['price' => 1250, 'months' => 12]);

    $member = person(Role::Member);
    $this->post('/admin/enrollments', ['email' => $member->email, 'what' => "level:{$level->id}"])->assertSessionHasNoErrors();
    $this->get('/admin/enrollments')->assertInertia(fn ($list) => $list->where('rows.0.cells.what', 'Membership: Gold'));
    expect((new Audience($member))->allows("level:{$level->id}"))->toBeTrue();
});

test('a member who was asked to sign in goes back to where they were, and never into the admin', function () {
    $member = person(Role::Member);
    $sign = fn () => $this->post('/admin/login', ['email' => $member->email, 'password' => 'password']);

    $this->get('/account')->assertRedirect();
    $sign()->assertRedirect(url('/account'));
    $this->post('/admin/logout');

    $this->get('/admin/pages')->assertRedirect();
    $sign()->assertRedirect(url('/'));
});
