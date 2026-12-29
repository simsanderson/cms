<?php

use App\Models\Order;
use App\Models\Product;
use App\Enums\Role;

test('a choice may be a file instead of something sent, and a product may be listed in several places', function () {
    $product = Product::create(['title' => 'Workbook', 'slug' => 'workbook', 'category' => 'Books', 'also' => ['Student things'], 'kind' => 'physical', 'price' => 2500, 'published' => true, 'audience' => 'all']);
    $printed = $product->variants()->create(['name' => 'Printed', 'position' => 0]);
    $digital = $product->variants()->create(['name' => 'Digital', 'position' => 1, 'digital' => true]);

    $this->get('/shop?category=Student+things')->assertOk()->assertSee('Workbook');
    $this->post('/cart', ['product' => $product->id, 'choice' => $digital->id, 'quantity' => 3]);
    // Nothing is posted, so no address is asked for, and one file is one file.
    $this->post('/checkout', ['name' => 'A Buyer', 'email' => 'buyer@example.test'])->assertSessionHasNoErrors();

    expect(Order::sole()->items->sole()->only(['kind', 'quantity', 'choice']))->toBe(['kind' => 'download', 'quantity' => 1, 'choice' => 'Digital']);
});

test('an order brought from another shop keeps its number', function () {
    $order = Order::create(['token' => str_repeat('a', 40), 'name' => 'A Buyer', 'email' => 'buyer@example.test', 'language' => 'en', 'status' => 'paid', 'currency' => 'USD', 'subtotal' => 100, 'total' => 100, 'old_number' => '22889']);

    expect($order->number())->toBe('22889');
    $this->actingAs(person(Role::Owner, twoStep: true))->get('/admin/orders?search=22889')->assertOk()->assertSee('22889');
});
