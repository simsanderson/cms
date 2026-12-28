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

test('their orders and downloads are there, bought signed in or as a guest, and nobody else\'s', function () {
    $member = person(Role::Member);
    $file = App\Models\Media::create(['disk' => 'local', 'path' => 'a.pdf', 'name' => 'a', 'ext' => 'pdf', 'title' => 'Guide', 'mime' => 'application/pdf', 'type' => 'document', 'size' => 1]);
    $order = function (string $token, array $more) use ($file) {
        $made = App\Models\Order::create($more + ['token' => str_pad($token, 40, $token), 'name' => 'A', 'email' => 'someone@example.test', 'language' => 'en', 'status' => 'paid', 'currency' => 'USD', 'subtotal' => 500, 'total' => 500, 'paid_at' => now()]);
        $made->items()->create(['title' => "Guide {$token}", 'kind' => 'download', 'file_id' => $file->id, 'price' => 500, 'quantity' => 1]);

        return $made;
    };
    // The same file bought twice is offered once, from the newer order.
    $guest = $order('g', ['email' => strtoupper($member->email)]);
    $own = $order('o', ['user_id' => $member->id]);
    $other = $order('x', []);
    $dropped = $order('c', ['user_id' => $member->id, 'status' => 'cancelled', 'paid_at' => null]);

    $this->actingAs($member)->get('/account')->assertOk()
        ->assertSee($guest->token)->assertSee($own->token)->assertDontSee($other->token)->assertDontSee($dropped->token)
        ->assertSee("/order/{$own->token}/file/")->assertDontSee("/order/{$guest->token}/file/");
});

test('a header laid out without the account link still has it', function () {
    App\Models\Template::create(['type' => 'header', 'blocks' => App\Blocks\Blocks::clean([['type' => 'site-name']])]);

    $this->actingAs(person(Role::Member))->get('/')->assertSee(url('/account'));
});
