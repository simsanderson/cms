<?php

use App\Enums\Role;
use App\Services\Captcha;

test('a public form is taken only with the sum done, and each answer only once', function () {
    config(['captcha.on' => true]);
    $member = person(Role::Member);
    $sign = fn (array $more) => $this->post('/admin/login', ['email' => $member->email, 'password' => 'password'] + $more);

    $sign([])->assertSessionHasErrors('email');
    $this->assertGuest();

    $challenge = Captcha::challenge();
    for ($n = 0; ! Captcha::fits($challenge, (string) $n); $n++);

    expect(Captcha::solved($challenge.'x', (string) $n))->toBeFalse();
    $sign(['captcha' => $challenge, 'captcha_n' => (string) $n])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
    expect(Captcha::solved($challenge, (string) $n))->toBeFalse();
});

test('a visitor is given the sum on public forms', function () {
    config(['captcha.on' => true]);
    $this->get('/login')->assertOk()->assertSee('data-captcha', false);
});
