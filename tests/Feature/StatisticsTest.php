<?php

use App\Enums\Role;
use App\Models\Setting;

test('the measurement number counts visitors, not staff, test sites or private addresses', function () {
    $this->actingAs(person(Role::Owner))->post('/admin/settings/statistics', ['number' => 'nonsense'])->assertSessionHasErrors('number');
    $this->post('/admin/settings/statistics', ['number' => ' g-abc123xyz0 '])->assertSessionHasNoErrors();
    $this->get('/admin/settings?tab=statistics')->assertOk();
    $this->get('/login')->assertDontSee('gtag', false);
    $this->get('/shop')->assertDontSee('gtag', false);

    auth()->logout();
    $this->get('/shop')->assertSee('G-ABC123XYZ0');
    $this->get('/shop?token=x')->assertDontSee('gtag', false);

    Setting::saveGroup('copy', ['on' => true]);
    $this->get('/shop')->assertDontSee('gtag', false);
});
