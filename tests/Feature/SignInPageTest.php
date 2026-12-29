<?php

use App\Enums\Role;

test('the site has its own sign-in page, and those signed in are taken to their account', function () {
    $this->get('/login')->assertOk()->assertSee('action="'.url('/admin/login').'"', false);

    $this->actingAs(person(Role::Owner))->get('/login')->assertRedirect('/account');
    $this->get('/register')->assertRedirect('/account');
});

test('a wrong password comes back to the site page, a right one takes a member to the site', function () {
    $member = person(Role::Member);

    $this->from('/login')->post('/admin/login', ['email' => $member->email, 'password' => 'not this one'])->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->from('/login')->post('/admin/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect(url('/account'));
});

test('a page that wants signing in sends to the site page, the admin to its own', function () {
    $this->withSession(['url.intended' => url('/courses/x')])->get('/admin/login')->assertRedirect('/login');
    $this->withSession(['url.intended' => url('/admin/pages')])->get('/admin/login')->assertOk();
});
