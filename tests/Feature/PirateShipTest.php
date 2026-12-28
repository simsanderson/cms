<?php

use App\Enums\Role;
use App\Models\Order;
use App\Models\ShopKey;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

function wooOrder(string $status = 'paid'): Order
{
    $order = Order::create([
        'token' => Str::random(40), 'name' => 'Pat van Buyer', 'email' => 'a@example.com', 'language' => 'en', 'status' => $status,
        'currency' => 'USD', 'subtotal' => 2000, 'total' => 2000, 'address' => ['line1' => '1 Main', 'city' => 'Austin', 'region' => 'Texas', 'postcode' => '78701', 'country' => 'US'],
    ]);
    $order->items()->create(['title' => 'Mug', 'kind' => 'physical', 'price' => 1000, 'quantity' => 2]);

    return $order;
}

function wooKeys(): array
{
    [, $key, $secret] = ShopKey::make('Pirate Ship');

    return ['Authorization' => 'Basic '.base64_encode("$key:$secret")];
}

test('orders are read the WooCommerce way, only with a key', function () {
    $order = wooOrder();
    wooOrder('waiting');

    $this->getJson('/wp-json/wc/v1')->assertOk()->assertJsonPath('namespace', 'wc/v1');
    $this->getJson('/wp-json/wc/v3/orders')->assertUnauthorized()->assertJsonPath('data.status', 401);
    $this->getJson('/wp-json/wc/v3/orders?status=processing', wooKeys())->assertOk()->assertHeader('X-WP-Total', '1')
        ->assertJsonPath('0.id', $order->id)->assertJsonPath('0.status', 'processing')->assertJsonPath('0.shipping.first_name', 'Pat van')
        ->assertJsonPath('0.shipping.state', 'TX')->assertJsonPath('0.total', '20.00')->assertJsonPath('0.line_items.0.quantity', 2);
    $this->getJson('/wp-json/wc/v3/orders?status=completed', wooKeys())->assertOk()->assertExactJson([]);
    $this->getJson('/wp-json/wc/v3/system_status', wooKeys())->assertNotFound()->assertJsonPath('code', 'rest_no_route');
    $this->get('/wp-json')->assertOk();
});

test('a bought label marks the order sent and tells the buyer once, with the number', function () {
    Mail::fake();
    $order = wooOrder();
    $keys = wooKeys();

    $this->putJson("/wp-json/wc/v3/orders/{$order->id}", ['status' => 'completed'], $keys)->assertOk()->assertJsonPath('status', 'completed');
    Mail::assertNothingSent();
    $this->postJson("/wp-json/wc/v3/orders/{$order->id}/notes", ['note' => 'Shipped by USPS, tracking number 9400 1112 0255 5555 5555 55'], $keys)->assertCreated();
    $this->postJson("/wp-json/wc/v3/orders/{$order->id}/notes", ['note' => 'Tracking 9400111202555555555555 again'], $keys);

    expect($order->fresh()->only('status', 'tracking'))->toBe(['status' => 'sent', 'tracking' => '9400111202555555555555']);
    Mail::assertSentCount(1);

    // A refunded label puts it back.
    $this->putJson("/wp-json/wc/v3/orders/{$order->id}", ['status' => 'processing'], $keys)->assertJsonPath('status', 'processing');
    expect($order->fresh()->tracking)->toBeNull();
});

test('only the owner can let Pirate Ship in, and no one else is given keys', function () {
    Http::fake();
    $asked = ['app_name' => 'Pirate Ship', 'scope' => 'read_write', 'user_id' => '12', 'return_url' => 'https://ship.pirateship.com/done', 'callback_url' => 'https://api.pirateship.com/keys'];
    $url = '/wc-auth/v1/authorize?'.http_build_query($asked);

    $this->actingAs(person(Role::Admin))->get($url)->assertForbidden();
    $this->actingAs(person(Role::Owner));
    $this->get($url)->assertOk()->assertSee('api.pirateship.com');
    $this->post('/wc-auth/v1/authorize', ['yes' => '1', 'callback_url' => 'https://pirateship.com.evil.test/keys'] + $asked)->assertStatus(422);
    $this->post('/wc-auth/v1/authorize', ['yes' => '0'] + $asked)->assertRedirect('https://ship.pirateship.com/done?success=0&user_id=12');
    expect(ShopKey::count())->toBe(0);
    $this->post('/wc-auth/v1/authorize', ['yes' => '1'] + $asked)->assertRedirect('https://ship.pirateship.com/done?success=1&user_id=12');
    Http::assertSent(fn (Sent $call) => $call->url() === $asked['callback_url'] && str_starts_with($call['consumer_key'], 'ck_') && ShopKey::matching($call['consumer_key'], $call['consumer_secret']) !== null);

    $this->post('/admin/settings/shop-keys')->assertSessionHas('new_key');
    $this->delete('/admin/settings/shop-keys/'.ShopKey::first()->id)->assertSessionHasNoErrors();
    expect(ShopKey::count())->toBe(1);
});
