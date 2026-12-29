<?php

use App\Models\Event;
use App\Models\Order;
use App\Models\Product;
use App\Services\StoreImport;
use App\Services\WordPressImport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

test('products, past orders and events come over, and nobody is told', function () {
    Storage::fake('public');
    Mail::fake();
    $product = [
        'id' => 7, 'name' => 'Workbook', 'slug' => 'workbook', 'type' => 'variable', 'status' => 'publish', 'virtual' => false, 'downloadable' => false, 'downloads' => [],
        'price' => '20', 'regular_price' => '', 'sale_price' => '', 'sku' => '', 'manage_stock' => false, 'stock_status' => 'instock', 'weight' => '16', 'tax_status' => 'taxable', 'shipping_class' => 'media',
        'description' => '<p onclick="bad()">About it</p>', 'short_description' => 'Short words', 'images' => [],
        'categories' => [['name' => 'Books'], ['name' => 'Awards']], 'meta_data' => [['key' => '_alg_wc_pvbur_visible', 'value' => ['somemember']]],
    ];
    $choice = fn (int $id, string $name, string $price, array $downloads) => ['id' => $id, 'attributes' => [['option' => $name]], 'price' => $price, 'sku' => '', 'weight' => '16', 'virtual' => (bool) $downloads, 'downloads' => $downloads, 'stock_status' => 'instock', 'manage_stock' => false];
    $order = [
        'id' => 22889, 'number' => '22889', 'status' => 'completed', 'currency' => 'USD', 'discount_total' => '0', 'shipping_total' => '5.00', 'total_tax' => '0', 'total' => '55.00',
        'billing' => ['first_name' => 'A', 'last_name' => 'Buyer', 'company' => '', 'email' => 'buyer@example.test', 'phone' => '', 'address_1' => '1 Road', 'address_2' => '', 'city' => 'Town', 'state' => 'OK', 'postcode' => '73000', 'country' => 'US'],
        'shipping' => ['address_1' => ''], 'coupon_lines' => [], 'shipping_lines' => [['method_title' => 'Post']], 'tax_lines' => [], 'refunds' => [],
        'date_created_gmt' => '2024-03-01T10:00:00', 'date_modified_gmt' => '2024-03-02T10:00:00', 'date_paid_gmt' => '2024-03-01T10:01:00', 'date_completed_gmt' => '2024-03-02T10:00:00',
        'line_items' => [['product_id' => 7, 'variation_id' => 71, 'name' => 'Workbook - Printed', 'parent_name' => 'Workbook', 'sku' => '', 'quantity' => 2, 'subtotal' => '50.00', 'total' => '50.00', 'total_tax' => '0', 'meta_data' => [['key' => 'format', 'display_value' => 'Printed']]]],
    ];
    $event = ['id' => 3, 'slug' => 'summit', 'title' => 'Summit', 'status' => 'publish', 'excerpt' => '', 'description' => '<p>Come.</p><div class="gform_wrapper"><h3>Register</h3><form><label>First name</label></form></div>', 'timezone' => 'America/Chicago', 'all_day' => false,
        'start_date' => '2027-01-14 09:00:00', 'utc_start_date' => '2027-01-14 15:00:00', 'utc_end_date' => '2027-01-15 23:00:00', 'cost' => '$35', 'website' => '', 'venue' => ['venue' => 'Our Church', 'address' => '1 Road', 'city' => 'Town', 'state' => 'OK', 'zip' => '73000']];

    Http::fake([
        '*/variations*' => Http::response([$choice(71, 'Printed', '25', []), $choice(72, 'Download', '20', [['file' => 'x.pdf']])]),
        '*/wc/v3/products*' => Http::response([$product]),
        '*/wc/v3/orders*' => Http::response([$order]),
        '*/tribe/events*' => Http::response(['events' => [$event], 'total_pages' => 1]),
    ]);

    $old = app(WordPressImport::class)->from('https://old.example', 'name', 'word');

    foreach ([1, 2] as $run) {
        $store = new StoreImport($old);
        $store->products();
        $store->orders();
        $store->events();
    }

    $brought = Product::sole();
    expect($brought->only(['category', 'also', 'audience', 'published', 'price', 'media_mail']))->toBe(['category' => 'Books', 'also' => ['Awards'], 'audience' => 'members', 'published' => true, 'price' => 2000, 'media_mail' => true])
        ->and($brought->body)->not->toContain('onclick')
        ->and($brought->variants->pluck('stock', 'name')->all())->toBe(['Printed' => null, 'Download' => 0])
        ->and($old->left)->toHaveCount(2);

    expect($brought->show_to_all)->toBeTrue();
    // Seen with its price by a visitor, who cannot buy it.
    $this->get('/shop')->assertOk()->assertSee('Workbook');
    $this->get('/shop/workbook')->assertOk()->assertSee('Sign in to buy this')->assertDontSee('Add to cart');
    $this->post('/cart', ['product' => $brought->id])->assertNotFound();

    $past = Order::sole();
    expect($past->only(['status', 'subtotal', 'shipping', 'total']))->toBe(['status' => 'sent', 'subtotal' => 5000, 'shipping' => 500, 'total' => 5500])
        ->and($past->number())->toBe('22889')
        ->and($past->created_at->toDateString())->toBe('2024-03-01')
        ->and($past->items->sole()->only(['title', 'choice', 'quantity', 'price']))->toBe(['title' => 'Workbook', 'choice' => 'Printed', 'quantity' => 2, 'price' => 2500])
        ->and(Event::sole()->only(['title', 'place', 'timezone']))->toBe(['title' => 'Summit', 'place' => 'Our Church', 'timezone' => 'America/Chicago'])
        ->and(Event::sole()->body)->toContain('$35')->not->toContain('First name')
        ->and(Event::sole()->excerpt)->toBe('Come.');

    Mail::assertNothingOutgoing();
});
