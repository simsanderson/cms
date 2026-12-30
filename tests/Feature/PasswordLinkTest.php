<?php

use App\Enums\Role;
use App\Models\Setting;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

test('staff can get a link for someone to set their password with', function () {
    $member = person(Role::Member);
    $this->actingAs(person(Role::Admin))->post("/admin/users/{$member->id}/password-link")->assertRedirect();
    $link = session('notice')['copy'];

    auth()->logout();
    $this->get($link)->assertOk();
    parse_str(parse_url($link, PHP_URL_QUERY), $query);
    $token = basename(parse_url($link, PHP_URL_PATH));
    $this->post('/admin/reset-password', ['token' => $token, 'email' => $query['email'], 'password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password'])->assertSessionHasNoErrors();
    expect(Illuminate\Support\Facades\Hash::check('a-new-long-password', $member->refresh()->password))->toBeTrue();
});

test('an admin cannot get a link for an owner, and a member cannot get one at all', function () {
    $owner = person(Role::Owner);
    $this->actingAs(person(Role::Admin))->post("/admin/users/{$owner->id}/password-link")->assertForbidden();
    $this->actingAs(person(Role::Member))->post("/admin/users/{$owner->id}/password-link")->assertForbidden();
});

test('on a test site a member is not emailed, and staff are told', function () {
    Notification::fake();
    Setting::saveGroup('copy', ['on' => true]);
    $member = person(Role::Member);

    $this->actingAs(person(Role::Admin))->post("/admin/users/{$member->id}/password-email")->assertRedirect();
    expect(session('notice')['type'])->toBe('error');
    Notification::assertNothingSentTo($member, ResetPassword::class);
});
