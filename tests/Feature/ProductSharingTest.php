<?php

use App\Enums\Role;
use App\Models\Media;
use App\Models\Product;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function sharedProduct(array $more = []): array
{
    return $more + [
        'id' => 7, 'title' => 'Study Bible', 'slug' => 'study-bible', 'kind' => 'physical', 'currency' => 'USD', 'price' => 2000, 'was_price' => null,
        'weight' => 20, 'counted' => true, 'variants' => [['id' => 3, 'name' => 'Black', 'price' => null, 'counted' => true], ['id' => 4, 'name' => 'Brown', 'price' => 2500, 'counted' => false]],
    ];
}

test('a product arrives unpublished, and sending again keeps this site stock and own price', function () {
    siteNamed('caller');
    $this->withToken('caller')->postJson('/api/products', sharedProduct())->assertForbidden();
    siteNamed('shop')->update(['may_send_content' => true]);

    $this->withToken('shop')->postJson('/api/products', sharedProduct())->assertOk();
    $copy = Product::sole();
    [$black, $brown] = $copy->variants->all();

    expect($copy->published)->toBeFalse()->and($copy->price)->toBe(2000)->and($copy->stock)->toBe(0)
        ->and($black->stock)->toBe(0)->and($brown->stock)->toBeNull()->and($brown->price)->toBe(2500);

    // This site counts its own and sets its own price.
    $copy->update(['published' => true, 'price' => 2200]);
    $black->update(['stock' => 5]);

    $this->withToken('shop')->postJson('/api/products', sharedProduct(['title' => 'Study Bible, 2nd', 'price' => 1800,
        'variants' => [['id' => 3, 'name' => 'Black', 'price' => 1900, 'counted' => true]]]))->assertOk();

    expect($copy->fresh()->only('title', 'price', 'published', 'source_price'))->toBe(['title' => 'Study Bible, 2nd', 'price' => 2200, 'published' => true, 'source_price' => 1800])
        ->and($black->fresh()->stock)->toBe(5)->and($black->fresh()->price)->toBe(1900)->and($copy->variants()->count())->toBe(1)->and(Product::count())->toBe(1);
});

test('a price left as it came follows the main site', function () {
    siteNamed('shop')->update(['may_send_content' => true]);
    $this->withToken('shop')->postJson('/api/products', sharedProduct(['variants' => []]))->assertOk();
    $this->withToken('shop')->postJson('/api/products', sharedProduct(['variants' => [], 'price' => 1500]))->assertOk();

    expect(Product::sole()->price)->toBe(1500);
});

test('a file for sale comes across and only staff can open it there', function () {
    Storage::fake('uploads');
    Storage::fake('local');
    siteNamed('shop')->update(['may_send_content' => true]);
    Http::fake(['https://shop.test/shared-file/*' => Http::response("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")]);

    $this->withToken('shop')->postJson('/api/products', sharedProduct(['kind' => 'download', 'variants' => [], 'file' => ['path' => '/shared-file/1?signature=x', 'key' => 'abc', 'name' => 'guide.pdf']]))->assertOk();

    $file = Media::sole();
    expect($file->disk)->toBe('local')->and($file->audience)->toBe('staff')->and(Product::sole()->file_id)->toBe($file->id);
    $this->actingAs(person(Role::Member))->get("/private/{$file->id}/file")->assertForbidden();
});

test('an owner sends a product, with an address for its file that only works signed', function () {
    Storage::fake('uploads');
    $owner = person(Role::Owner, true);
    $this->actingAs($owner)->post('/admin/media', ['files' => [UploadedFile::fake()->image('book.jpg')]]);
    $file = Media::sole();
    $product = Product::create(['title' => 'Guide', 'slug' => 'guide', 'price' => 500, 'kind' => 'download', 'file_id' => $file->id]);
    $site = siteNamed('store');
    Http::fake(['https://store.test/*' => Http::response(['id' => 1])]);
    $path = '';

    $this->post("/admin/products/{$product->id}/send", ['sites' => [$site->id]])->assertSessionHasNoErrors();

    Http::assertSent(function (Request $request) use (&$path) {
        $path = $request['file']['path'] ?? '';

        return str_ends_with($request->url(), '/api/products') && $request['price'] === 500;
    });
    auth()->logout();
    $this->get($path)->assertOk()->assertDownload();
    $this->get("/shared-file/{$file->id}")->assertForbidden();
});

test('taking it off sale, its category and its choice names reach the copy, and a file that does not arrive is said', function () {
    Storage::fake('local');
    siteNamed('shop')->update(['may_send_content' => true]);
    Http::fake(['*' => Http::response('', 404)]);
    $this->withToken('shop')->postJson('/api/products', sharedProduct(['category' => 'Books']))->assertOk();
    $copy = Product::sole();
    $copy->update(['published' => true]);

    $this->withToken('shop')->postJson('/api/products', sharedProduct(['category' => 'Bibles', 'published' => false, 'wording' => ['es' => ['Black' => 'Negro']]]))->assertOk();
    expect($copy->fresh()->only('category', 'published'))->toBe(['category' => 'Bibles', 'published' => false])
        ->and(App\Models\Translation::where(['locale' => 'es', 'key' => 'Black'])->value('value'))->toBe('Negro');

    $copy->update(['published' => true]);
    $this->withToken('shop')->postJson('/api/products/withdraw', ['id' => 7])->assertOk();
    expect($copy->fresh()->published)->toBeFalse();

    $this->withToken('shop')->postJson('/api/products', sharedProduct(['id' => 8, 'slug' => 'g', 'kind' => 'download', 'variants' => [], 'file' => ['path' => '/shared-file/1?signature=x', 'key' => 'abc', 'name' => 'guide.pdf']]))
        ->assertOk()->assertJson(['missing' => true]);
});
