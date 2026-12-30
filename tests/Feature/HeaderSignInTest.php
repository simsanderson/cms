<?php

use App\Models\User;

test('a visitor has a sign-in button in the header, and a member does not', function () {
    $this->get('/')->assertOk()->assertSee('class="cta sign-in"', false);
    $this->actingAs(User::factory()->create())->get('/')->assertDontSee('class="cta sign-in"', false);
});
