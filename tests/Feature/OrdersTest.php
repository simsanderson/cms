<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Media;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Mail::fake();
    Setting::saveGroup('paypal', ['client_id' => 'id', 'secret' => 'secret', 'mode' => 'sandbox']);
});

/** PayPal that takes whatever amount the order was made for. */
function shopPayPal(string $status = 'COMPLETED', ?string $value = null): void
{
    $asked = null;
    Http::fake(function (Request $request) use (&$asked, $status, $value) {
        if (str_contains($request->url(), 'oauth2')) {
            return Http::response(['access_token' => 't', 'expires_in' => 3600]);
        }

        if (str_ends_with($request->url(), '/v2/checkout/orders')) {
            $asked = $request['purchase_units'][0]['amount'];

            return Http::response(['id' => 'PP1', 'links' => [['rel' => 'payer-action', 'href' => 'https://paypal.example/approve']]]);
        }

        return Http::response(['purchase_units' => [['payments' => ['captures' => [['id' => 'C1', 'status' => $status, 'amount' => ['currency_code' => $asked['currency_code'], 'value' => $value ?? $asked['value']]]]]]]]);
    });
}

function shopMug(array $more = []): Product
{
    return Product::create($more + ['title' => 'Mug', 'slug' => 'mug', 'price' => 1000, 'published' => true, 'stock' => 3]);
}

function shopBuyer(): array
{
    return ['name' => 'Pat Buyer', 'email' => 'pat@example.com', 'address' => ['line1' => '1 Main St', 'city' => 'Springfield', 'country' => 'US']];
}

/** Fills a cart and goes as far as the order page. */
function shopOrdered($test, Product $product, int $quantity = 2): Order
{
    $test->post('/cart', ['product' => $product->id, 'quantity' => $quantity])->assertRedirect('/cart');
    $test->post('/checkout', shopBuyer())->assertSessionHasNoErrors();

    return Order::latest('id')->first();
}

test('a visitor buys something: paid, taken from stock, buyer and staff told, then sent', function () {
    shopPayPal();
    Setting::saveGroup('store', ['currency' => 'USD', 'shipping' => [['name' => 'Post', 'price' => 500, 'extra' => 100, 'free_over' => null, 'countries' => []]]]);
    $admin = person(Role::Admin);
    $product = shopMug();
    $this->get('/shop/mug')->assertSee('Add to cart');
    $order = shopOrdered($this, $product);
    $this->get('/cart')->assertSee('Mug');
    $this->get("/order/{$order->token}")->assertOk()->assertSee('Post')->assertSee('$26.00');

    $this->post("/order/{$order->token}/pay", ['method' => 'Post'])->assertRedirect('https://paypal.example/approve');
    expect($order->fresh()->total)->toBe(2600)->and($product->fresh()->stock)->toBe(3);

    $this->get("/order/{$order->token}/paid?token=PP1")->assertRedirect("/order/{$order->token}");
    $this->get("/order/{$order->token}/paid?token=PP1");

    expect($order->fresh()->status)->toBe('paid')->and($product->fresh()->stock)->toBe(1)->and(session('cart'))->toBeNull();
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo('pat@example.com') && str_contains($mail->body, 'Mug'));
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo($admin->email));
    Mail::assertSentCount(2);

    $this->actingAs($admin)->get('/admin/orders')->assertOk();
    $this->get("/admin/orders/{$order->id}")->assertOk();
    $this->delete("/admin/orders/{$order->id}")->assertStatus(409);
    $this->post("/admin/orders/{$order->id}/send", ['tracking' => 'TRACK9'])->assertSessionHasNoErrors();

    expect($order->fresh()->status)->toBe('sent');
    Mail::assertSent(SiteNotice::class, fn ($mail) => str_contains($mail->body, 'TRACK9'));

    $this->post("/admin/orders/{$order->id}/cancel");
    // It has gone out, so it is not back on the shelf.
    expect($order->fresh()->status)->toBe('cancelled')->and($product->fresh()->stock)->toBe(1);
});

test('money that does not match leaves the order unpaid and the stock in place', function () {
    shopPayPal(value: '0.01');
    $product = shopMug();
    $order = shopOrdered($this, $product);
    $this->post("/order/{$order->token}/pay");
    $this->get("/order/{$order->token}/paid?token=PP1")->assertSessionHasErrors('order');

    expect($order->fresh()->status)->toBe('waiting')->and($product->fresh()->stock)->toBe(3);
    Mail::assertNothingSent();
});

test('the last one is not sold twice', function () {
    shopPayPal();
    $product = shopMug(['stock' => 2]);
    $order = shopOrdered($this, $product);
    $this->post("/order/{$order->token}/pay");
    $product->update(['stock' => 1]);

    $this->get("/order/{$order->token}/paid?token=PP1")->assertSessionHasErrors('order');

    expect($order->fresh()->status)->toBe('waiting')->and($product->fresh()->stock)->toBe(1);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'capture'));
});

test('the cart takes no more than there is, and asks which choice', function () {
    $product = shopMug(['stock' => 1]);
    $this->post('/cart', ['product' => $product->id, 'quantity' => 2])->assertSessionHasErrors('cart');
    $product->variants()->create(['name' => 'Blue']);
    $this->post('/cart', ['product' => $product->id])->assertSessionHasErrors('cart');
    expect(session('cart'))->toBeNull();
});

test('a price that has changed is not paid at the old one', function () {
    shopPayPal();
    $product = shopMug();
    $order = shopOrdered($this, $product);
    $product->update(['price' => 1200]);

    $this->post("/order/{$order->token}/pay")->assertRedirect('/cart')->assertSessionHasErrors('cart');
    Http::assertNothingSent();
});

test('shipping depends on the country', function () {
    Setting::saveGroup('store', ['currency' => 'USD', 'shipping' => [['name' => 'Home', 'price' => 300, 'extra' => 0, 'free_over' => 2000, 'countries' => ['CA']]]]);
    $product = shopMug();
    $this->post('/cart', ['product' => $product->id]);
    $this->post('/checkout', shopBuyer())->assertSessionHasErrors('address.country');

    $this->post('/checkout', ['address' => ['line1' => 'x', 'city' => 'y', 'country' => 'CA']] + shopBuyer())->assertSessionHasNoErrors();
    $this->get('/order/'.Order::sole()->token)->assertSee('$13.00');
});

test('a download is for whoever paid, and only then', function () {
    shopPayPal();
    Storage::fake('uploads');
    $this->actingAs(person(Role::Admin))->post('/admin/media', ['files' => [UploadedFile::fake()->image('book.jpg')]]);
    auth()->logout();
    $product = shopMug(['kind' => 'download', 'file_id' => Media::sole()->id, 'stock' => null]);

    $this->post('/cart', ['product' => $product->id, 'quantity' => 5]);
    $this->post('/checkout', ['name' => 'Pat', 'email' => 'pat@example.com'])->assertSessionHasNoErrors();
    $order = Order::sole();
    $link = "/order/{$order->token}/file/{$order->items->first()->id}";

    expect($order->total)->toBe(1000);
    $this->get($link)->assertNotFound();
    $this->post("/order/{$order->token}/pay");
    $this->get("/order/{$order->token}/paid?token=PP1");
    $this->get($link)->assertOk()->assertDownload();
});

test('a held payment is finished when staff check it', function () {
    shopPayPal('PENDING');
    $product = shopMug();
    $order = shopOrdered($this, $product);
    $this->post("/order/{$order->token}/pay");
    $this->get("/order/{$order->token}/paid?token=PP1");
    expect($order->fresh()->status)->toBe('held');

    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake([
        '*oauth2*' => Http::response(['access_token' => 't', 'expires_in' => 3600]),
        '*' => Http::response(['purchase_units' => [['payments' => ['captures' => [['id' => 'C1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'USD', 'value' => '20.00']]]]]]]),
    ]);
    $this->actingAs(person(Role::Admin))->post("/admin/orders/{$order->id}/check");

    expect($order->fresh()->status)->toBe('paid')->and($product->fresh()->stock)->toBe(1);
});

test('store settings keep shipping and who is told, and only administrators see orders', function () {
    $this->actingAs(person(Role::Admin))->post('/admin/settings/store', [
        'currency' => 'USD', 'notify' => [], 'emails' => 'shop@example.com',
        'shipping' => [['name' => 'Post', 'price' => '4.50', 'extra' => '', 'free_over' => '', 'countries' => 'us, ca']],
    ])->assertSessionHasNoErrors();

    expect(Setting::group('store')['shipping'][0])->toMatchArray(['price' => 450, 'free_over' => null, 'countries' => ['US', 'CA']]);
    $this->get('/admin/settings?tab=store')->assertOk();
    $this->post('/admin/settings/store', ['currency' => 'USD', 'shipping' => [['name' => 'Post', 'price' => '1', 'countries' => 'XX']]])->assertSessionHasErrors('shipping.0.countries');
    $this->actingAs(person(Role::Editor))->get('/admin/orders')->assertForbidden();
});

test('sales tax follows the closest rate, and only taxable things', function () {
    fakePayPal();
    $this->actingAs(person(Role::Admin))->post('/admin/settings/store', [
        'currency' => 'USD', 'tax_name' => 'Sales tax', 'tax_shipping' => false,
        'tax_rates' => "US, TX, , 6.25\nUS, Texas, 787, 8.25%",
    ])->assertSessionHasNoErrors();
    $this->post('/admin/settings/store', ['currency' => 'USD', 'tax_rates' => "US, ZZ, , 5\nnonsense"])->assertSessionHasErrors('tax_rates');
    auth()->logout();

    $mug = shopMug();
    $book = shopMug(['title' => 'Book', 'slug' => 'book', 'price' => 2000, 'taxable' => false]);
    $this->post('/cart', ['product' => $mug->id]);
    $this->post('/cart', ['product' => $book->id]);
    $address = ['line1' => '1 Main', 'city' => 'Austin', 'country' => 'US', 'postcode' => '78701'];

    $this->post('/checkout', ['address' => $address + ['region' => 'somewhere']] + shopBuyer())->assertSessionHasErrors('address.region');
    $this->post('/checkout', ['address' => $address + ['region' => 'texas']] + shopBuyer())->assertSessionHasNoErrors();
    $order = Order::sole();
    $this->get("/order/{$order->token}")->assertSee('$0.83')->assertSee('$30.83');
    $this->post("/order/{$order->token}/pay");

    expect($order->fresh()->tax)->toBe(83)->and($order->fresh()->total)->toBe(3083);
});

test('USPS prices are offered by weight, and Media Mail only for books', function () {
    Setting::saveGroup('usps', ['client_id' => 'k', 'secret' => 's']);
    $this->actingAs(person(Role::Admin))->post('/admin/settings/store', [
        'currency' => 'USD',
        'usps' => ['origin' => '78664', 'services' => ['USPS_GROUND_ADVANTAGE', 'MEDIA_MAIL'], 'length' => 9, 'width' => 6, 'height' => 2, 'packing' => 4],
    ])->assertSessionHasNoErrors();
    auth()->logout();
    Http::fake([
        '*oauth2/v3/token' => Http::response(['access_token' => 't']),
        '*v1/oauth2/token' => Http::response(['access_token' => 'p', 'expires_in' => 3600]),
        '*base-rates/search' => fn (Request $request) => Http::response(['totalBasePrice' => $request['mailClass'] === 'MEDIA_MAIL' ? 4.63 : 8.02]),
        '*' => Http::response(['id' => 'PP1', 'links' => [['rel' => 'payer-action', 'href' => 'https://paypal.example/approve']]]),
    ]);
    $mug = shopMug(['weight' => 12]);
    $this->post('/cart', ['product' => $mug->id, 'quantity' => 2]);
    $this->post('/checkout', shopBuyer())->assertSessionHasErrors('address.postcode');
    $this->post('/checkout', ['address' => ['line1' => '1 Main', 'city' => 'Austin', 'country' => 'US', 'postcode' => '78701-1234']] + shopBuyer())->assertSessionHasNoErrors();
    $order = Order::sole();

    $this->get("/order/{$order->token}")->assertSee('USPS Ground Advantage')->assertSee('$8.02')->assertDontSee('USPS Media Mail');
    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'base-rates') && $request['weight'] === 1.75 && $request['destinationZIPCode'] === '78701');
    $this->post("/order/{$order->token}/pay", ['method' => 'USPS Ground Advantage'])->assertRedirect('https://paypal.example/approve');
    expect($order->fresh()->shipping)->toBe(802);

    $this->post("/order/{$order->token}/pay", ['method' => 'USPS Media Mail'])->assertSessionHasErrors('order');
});

test('without a weight or an answer from USPS there is nothing to guess', function () {
    Setting::saveGroup('usps', ['client_id' => 'k', 'secret' => 's']);
    Setting::saveGroup('store', ['currency' => 'USD', 'usps' => ['origin' => '78664', 'services' => ['PRIORITY_MAIL']]]);
    Http::fake();
    $mug = shopMug();
    $this->post('/cart', ['product' => $mug->id]);
    $this->post('/checkout', ['address' => ['line1' => '1 Main', 'city' => 'Austin', 'country' => 'US', 'postcode' => '78701']] + shopBuyer());
    $order = Order::sole();

    $this->post("/order/{$order->token}/pay")->assertSessionHasErrors('order');
    Http::assertNothingSent();
});

test('paid orders go out as a spreadsheet, and tracking numbers come back', function () {
    $admin = person(Role::Admin);
    $order = fn (string $name, string $status) => tap(Order::create([
        'token' => \Illuminate\Support\Str::random(40), 'name' => $name, 'email' => 'a@example.com', 'language' => 'en', 'status' => $status,
        'currency' => 'USD', 'subtotal' => 100, 'total' => 100, 'address' => ['line1' => '1 Main', 'city' => 'Austin', 'region' => 'Texas', 'postcode' => '78701', 'country' => 'US'],
    ]), fn (Order $made) => $made->items()->create(['title' => 'Mug', 'kind' => 'physical', 'price' => 100, 'quantity' => 2, 'weight' => 12]));
    $paid = $order('=HYPERLINK("x")', 'paid');
    $second = $order('Sam', 'paid');
    $order('Unpaid Person', 'waiting');

    $sheet = $this->actingAs($admin)->get('/admin/orders/pirate-ship')->assertOk()->streamedContent();

    expect($sheet)->toContain('Order ID')->toContain("'=HYPERLINK")->toContain('TX')->toContain('28')->not->toContain('Unpaid Person');

    $this->post('/admin/orders/tracking', ['tracking' => 'nothing here'])->assertSessionHasErrors('tracking');
    $this->post('/admin/orders/tracking', ['tracking' => "{$paid->number()}, 9400AAA\n9999, 9400BBB"])->assertSessionHasNoErrors();
    $this->post('/admin/orders/tracking', ['tracking' => "Recipient,Tracking Number,Order ID\nSam,9400CCC,{$second->number()}"])->assertSessionHasNoErrors();

    expect($paid->fresh()->tracking)->toBe('9400AAA')->and($paid->fresh()->status)->toBe('sent')->and($second->fresh()->tracking)->toBe('9400CCC');
    Mail::assertSentCount(2);
});

test('a discount code takes money off what it covers, once only when it says so', function () {
    fakePayPal(value: '28.00');
    $this->actingAs(person(Role::Admin));
    $mug = shopMug();
    $book = shopMug(['title' => 'Book', 'slug' => 'book', 'price' => 2000]);
    $code = ['code' => 'spring', 'percent' => '10', 'amount' => '', 'minimum' => '', 'most_uses' => 1, 'ends' => '', 'products' => [$book->id], 'active' => true];
    $this->post('/admin/discounts', $code)->assertSessionHasNoErrors();
    $this->post('/admin/discounts', ['code' => 'BOTH', 'amount' => '1'] + $code)->assertSessionHasErrors('percent');
    $this->get('/admin/discounts')->assertOk()->assertSee('SPRING');
    auth()->logout();

    $this->post('/cart', ['product' => $mug->id]);
    $this->post('/cart/update', ['code' => 'spring'])->assertSessionHasErrors('code');
    $this->post('/cart', ['product' => $book->id]);
    $this->post('/cart/update', ['code' => 'Spring'])->assertSessionHasNoErrors();
    $this->get('/cart')->assertSee('$2.00')->assertSee('$28.00');
    $this->post('/checkout', shopBuyer())->assertSessionHasNoErrors();
    $order = Order::sole();
    $this->post("/order/{$order->token}/pay");
    $this->get("/order/{$order->token}/paid?token=ORDER1");

    expect($order->fresh()->only('discount', 'total', 'status'))->toBe(['discount' => 200, 'total' => 2800, 'status' => 'paid'])
        ->and(\App\Models\DiscountCode::sole()->uses)->toBe(1);
    $this->post('/cart', ['product' => $book->id]);
    $this->post('/cart/update', ['code' => 'spring'])->assertSessionHasErrors('code');
});

test('a sent order shows and takes a corrected tracking number, is found by number, and cancelling tells the buyer without restocking', function () {
    shopPayPal();
    $admin = person(Role::Admin);
    $product = shopMug();
    $order = shopOrdered($this, $product);
    $this->post("/order/{$order->token}/pay");
    $this->get("/order/{$order->token}/paid?token=PP1");
    $this->actingAs($admin)->post("/admin/orders/{$order->id}/send", ['tracking' => 'ABC1'])->assertSessionHasNoErrors();
    $this->post("/admin/orders/{$order->id}/send", ['tracking' => 'ABC2'])->assertSessionHasNoErrors();
    $this->get("/admin/orders/{$order->id}")->assertInertia(fn ($screen) => $screen->where('order.tracking', 'ABC2'));
    $this->get('/admin/orders?search=%23'.$order->number())->assertInertia(fn ($screen) => $screen->where('rows.0.id', $order->id));
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo('pat@example.com') && str_contains($mail->body, 'ABC2'));

    $this->post("/admin/orders/{$order->id}/cancel");
    expect($order->fresh()->status)->toBe('cancelled')->and($product->fresh()->stock)->toBe(1);
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo('pat@example.com') && str_contains($mail->heading, 'cancelled'));
});

test('a file that is for sale cannot be deleted', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Admin))->post('/admin/media', ['files' => [UploadedFile::fake()->create('book.pdf', 10, 'application/pdf')]]);
    $file = Media::latest('id')->first() ?? Media::create(['disk' => 'uploads', 'name' => 'book', 'path' => 'book.pdf', 'type' => 'application/pdf', 'ext' => 'pdf', 'size' => 10, 'title' => 'Book']);
    shopMug(['slug' => 'book', 'kind' => 'download', 'file_id' => $file->id]);

    $this->delete("/admin/media/{$file->id}");

    expect(Media::find($file->id))->not->toBeNull()->and(session('notice')['type'])->toBe('error');
});

test('a payment whose answer was lost is never taken twice, and a refund made in PayPal closes the order', function () {
    $down = true;
    $captured = 'COMPLETED';
    $made = 0;
    Http::fake(function (Request $request) use (&$down, &$captured, &$made) {
        if (str_contains($request->url(), 'oauth2')) {
            return Http::response(['access_token' => 't', 'expires_in' => 3600]);
        }

        if (str_ends_with($request->url(), '/v2/checkout/orders')) {
            $made++;

            return Http::response(['id' => 'PP1', 'links' => [['rel' => 'payer-action', 'href' => 'https://paypal.example/approve']]]);
        }

        if (str_contains($request->url(), '/v2/payments/captures/')) {
            return Http::response(['id' => 'C1', 'status' => $captured]);
        }

        return $down ? Http::response([], 500) : Http::response(['status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'C1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'USD', 'value' => '20.00']]]]]]]);
    });
    $product = shopMug();
    $order = shopOrdered($this, $product);
    $this->post("/order/{$order->token}/pay");
    $this->get("/order/{$order->token}/paid?token=PP1")->assertSessionHasErrors('order');

    $this->get("/order/{$order->token}")->assertSee('Check my payment')->assertDontSee('Pay with PayPal');
    $this->post("/order/{$order->token}/pay")->assertSessionHasErrors('order');
    $this->post('/checkout', shopBuyer())->assertRedirect("/order/{$order->token}");
    expect($made)->toBe(1)->and(Order::count())->toBe(1);

    $down = false;
    app(App\Services\Payments::class)->check($order->fresh());
    expect($order->fresh()->status)->toBe('paid')->and($product->fresh()->stock)->toBe(1);

    $captured = 'REFUNDED';
    expect(app(App\Services\Payments::class)->check($order->fresh()))->toBe('returned')
        ->and($order->fresh()->status)->toBe('cancelled')->and($product->fresh()->stock)->toBe(3);
});

test('a blank postal code cannot dodge tax by postal code, and USPS alone cannot be set up with weightless goods', function () {
    Setting::saveGroup('store', ['currency' => 'USD', 'tax_rates' => [['country' => 'US', 'region' => '', 'postcode' => '787', 'rate' => 8.0]]]);
    $mug = shopMug();
    $this->post('/cart', ['product' => $mug->id]);
    $this->post('/checkout', shopBuyer())->assertSessionHasErrors('address.postcode');

    $store = ['currency' => 'USD', 'usps' => ['origin' => '78664', 'services' => ['PRIORITY_MAIL']]];
    $this->actingAs(person(Role::Admin))->post('/admin/settings/store', $store)->assertSessionHasErrors('usps.services');
    $mug->update(['weight' => 12]);
    $this->post('/admin/settings/store', $store)->assertSessionHasNoErrors();
    $this->post('/admin/settings/store', ['usps' => ['origin' => '78664', 'services' => ['MEDIA_MAIL']]] + $store)->assertSessionHasErrors('usps.services');
});

test('a code for free shipping is taken in the cart and sending then costs nothing', function () {
    shopPayPal();
    Setting::saveGroup('store', ['currency' => 'USD', 'shipping' => [['name' => 'Post', 'price' => 500, 'extra' => 0, 'free_over' => null, 'countries' => []]]]);
    $this->actingAs(person(Role::Owner))->post('/admin/discounts', ['code' => 'pickup', 'free_shipping' => true, 'active' => true])->assertSessionHasNoErrors();
    $product = shopMug();
    $this->post('/cart', ['product' => $product->id, 'quantity' => 1]);
    $this->post('/cart/update', ['code' => 'pickup'])->assertSessionHasNoErrors();
    $this->post('/checkout', shopBuyer())->assertSessionHasNoErrors();
    $order = Order::latest('id')->first();
    expect($order->code)->toBe('PICKUP');

    $this->post("/order/{$order->token}/pay", ['method' => 'Post'])->assertRedirect('https://paypal.example/approve');
    expect($order->fresh()->shipping)->toBe(0)->and($order->fresh()->total)->toBe(1000);
});

test('a way of sending for one shipping class is offered only when the cart holds it', function () {
    Setting::saveGroup('store', ['currency' => 'USD', 'shipping' => [
        ['name' => 'Pick up', 'price' => 0, 'extra' => 0, 'free_over' => null, 'countries' => []],
        ['name' => 'Flat rate', 'price' => 2500, 'extra' => 0, 'free_over' => null, 'countries' => [], 'only' => 'Banner'],
    ]]);

    expect(array_column(App\Support\Shipping::for('US', 1, 100), 'name'))->toBe(['Pick up'])
        ->and(array_column(App\Support\Shipping::for('US', 2, 100, [null, 'banner']), 'name'))->toBe(['Pick up', 'Flat rate']);
});
