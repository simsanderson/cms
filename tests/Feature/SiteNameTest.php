<?php

use App\Enums\Role;
use App\Models\Setting;

test('the owner names the site under Settings', function () {
    $this->actingAs(person(Role::Owner, twoStep: true))->post('/admin/settings/name', ['name' => 'Hill Church'])->assertSessionHasNoErrors();

    expect(Setting::group('site')['name'])->toBe('Hill Church');
});
