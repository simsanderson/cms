<?php

use App\Enums\Role;

test('a member has their own page, reached from the header, where this device\'s notices are turned off', function () {
    $this->get('/account')->assertRedirect('/admin/login');

    $member = person(Role::Member);
    $member->forceFill(['number' => 'M-7'])->save();

    $this->actingAs($member)->get('/account')->assertOk()->assertSee('M-7')->assertSee('Turn off for this device');
    $this->get('/')->assertSee(url('/account'))->assertSee('M-7');
});

test('visitors are offered no account link', function () {
    person(Role::Owner);

    $this->get('/')->assertDontSee(url('/account'));
});
