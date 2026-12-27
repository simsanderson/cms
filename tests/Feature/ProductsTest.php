<?php

use App\Enums\Role;
use App\Models\Media;
use App\Models\MemberLevel;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function productSent(array $more = []): array
{
    return $more + [
        'title' => 'Study Bible', 'slug' => 'study-bible', 'category' => 'Books', 'excerpt' => 'Leather.', 'body' => '<p>Wide margins.</p>',
        'kind' => 'physical', 'price' => '19.99', 'was_price' => '', 'sku' => 'SB1', 'stock' => '5', 'image_id' => null, 'pictures' => [], 'file_id' => null,
        'published' => true, 'variants' => [], 'translations' => ['es' => ['title' => 'Biblia de estudio', 'excerpt' => '', 'body' => '']],
    ];
}

test('an administrator adds a product and it shows in the shop, at the exact price', function () {
    $this->actingAs(person(Role::Admin))->post('/admin/products', productSent())->assertSessionHasNoErrors();
    $product = Product::sole();

    expect($product->price)->toBe(1999)->and($product->stock)->toBe(5);
    auth()->logout();
    $this->get('/shop')->assertOk()->assertSee('Study Bible')->assertSee('$19.99');
    $this->get('/shop/study-bible')->assertOk()->assertSee('Wide margins.', false);
    $this->withUnencryptedCookie('locale', 'es')->get('/shop/study-bible')->assertSee('Biblia de estudio');
    $this->get('/search?q=margins')->assertSee('/shop/study-bible', false);
    $this->get('/search?q=estudio')->assertSee('/shop/study-bible', false);
});

test('a product not published is kept from visitors', function () {
    Product::create(['title' => 'Coming soon', 'slug' => 'soon', 'price' => 500, 'published' => false]);

    $this->get('/shop')->assertOk()->assertDontSee('Coming soon');
    $this->get('/shop/soon')->assertNotFound();
    $this->get('/search?q=coming')->assertDontSee('/shop/soon', false);
    $this->actingAs(person(Role::Admin))->get('/shop/soon')->assertOk();
});

test('choices keep their number through a save, and price the list from the lowest', function () {
    $admin = person(Role::Admin);
    $this->actingAs($admin)->post('/admin/products', productSent(['variants' => [
        ['id' => null, 'name' => 'Small', 'price' => '', 'sku' => '', 'stock' => '0'],
        ['id' => null, 'name' => 'Large', 'price' => '25', 'sku' => '', 'stock' => ''],
    ]]))->assertSessionHasNoErrors();
    $product = Product::sole();
    [$small, $large] = $product->variants->all();

    expect($large->price)->toBe(2500)->and($small->price)->toBeNull()->and($product->soldOut())->toBeFalse();
    $this->get('/shop')->assertSee('From $19.99');

    $this->put("/admin/products/{$product->id}", productSent(['variants' => [['id' => $large->id, 'name' => 'Extra large', 'price' => '30', 'sku' => '', 'stock' => '0']]]))->assertSessionHasNoErrors();

    expect($product->variants()->pluck('id')->all())->toBe([$large->id])->and($product->fresh()->soldOut())->toBeTrue();
});

test('a choice cannot be taken from another product', function () {
    $other = Product::create(['title' => 'Other', 'slug' => 'other', 'price' => 100]);
    $theirs = $other->variants()->create(['name' => 'Theirs']);

    $this->actingAs(person(Role::Admin))->post('/admin/products', productSent(['variants' => [['id' => $theirs->id, 'name' => 'Mine', 'price' => '', 'sku' => '', 'stock' => '']]]));

    expect($theirs->fresh()->name)->toBe('Theirs')->and($theirs->fresh()->product_id)->toBe($other->id);
});

test('a download needs its file, and money follows the currency', function () {
    $admin = person(Role::Admin);
    $this->actingAs($admin)->post('/admin/products', productSent(['kind' => 'download']))->assertSessionHasErrors('file_id');
    $this->post('/admin/products', productSent(['price' => '1.999']))->assertSessionHasErrors('price');

    Setting::saveGroup('store', ['currency' => 'JPY']);
    $this->post('/admin/products', productSent(['price' => '1500.50']))->assertSessionHasErrors('price');
    $this->post('/admin/products', productSent(['price' => '1500']))->assertSessionHasNoErrors();

    expect(Product::sole()->price)->toBe(1500);
});

test('only those who run the site can change what is sold', function () {
    $this->actingAs(person(Role::Editor))->get('/admin/products')->assertForbidden();
    $this->actingAs(person(Role::Member))->post('/admin/products', productSent())->assertForbidden();
    expect(Product::count())->toBe(0);
});

test('the shop and product layouts can be changed, and keep what they cannot do without', function () {
    $this->actingAs(person(Role::Admin))->get('/admin/templates/product/builder')->assertOk();
    $this->get('/admin/templates/shop/builder')->assertOk();
    $this->put('/admin/templates/shop/blocks', ['blocks' => []])->assertSessionHasErrors('blocks');
});

test('pictures show in the order chosen, and one removed from the library is passed over', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Admin))->post('/admin/media', ['files' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')]]);
    [$front, $back] = Media::orderBy('id')->get()->all();

    $this->post('/admin/products', productSent(['image_id' => $front->id, 'pictures' => [$back->id, $front->id]]))->assertSessionHasNoErrors();
    $product = Product::sole();

    expect($product->gallery()->pluck('id')->all())->toBe([$back->id, $front->id]);
    $this->get('/shop')->assertSee($front->thumb_url ?? $front->url, false);
    $this->get('/shop/study-bible')->assertSee($back->url, false);
    $this->get("/admin/products/{$product->id}/edit")->assertOk();

    $this->delete("/admin/media/{$back->id}");

    expect($product->gallery()->pluck('id')->all())->toBe([$front->id]);
    $this->get('/shop/study-bible')->assertOk();
});

test('a product for registered people is kept from visitors, in the shop, by address and in search', function () {
    $this->actingAs(person(Role::Admin))->post('/admin/products', productSent(['audience' => 'members', 'translations' => []]))->assertSessionHasNoErrors();
    Product::create(['title' => 'Bookmark', 'slug' => 'bookmark', 'price' => 100, 'published' => true]);
    auth()->logout();

    $this->get('/shop')->assertOk()->assertSee('Bookmark')->assertDontSee('Study Bible')->assertDontSee('category=Books', false);
    $this->get('/search?q=margins')->assertDontSee('/shop/study-bible', false);
    $this->get('/shop/study-bible')->assertRedirect(route('login'));

    $this->actingAs(person(Role::Member))->get('/shop')->assertSee('Study Bible')->assertSee('Bookmark');
    $this->get('/shop/study-bible')->assertOk()->assertSee('Wide margins.', false);
    $this->get('/search?q=margins')->assertSee('/shop/study-bible', false);
});

test('a product kept to a member level is refused to those below it', function () {
    $level = MemberLevel::create(['name' => 'Partner', 'rank' => 5]);
    Product::create(['title' => 'Partner pack', 'slug' => 'pack', 'price' => 100, 'published' => true, 'audience' => "level:{$level->id}"]);
    $member = person(Role::Member);

    $this->actingAs($member)->get('/shop')->assertDontSee('Partner pack');
    $this->get('/shop/pack')->assertForbidden();

    $member->forceFill(['member_level_id' => $level->id])->save();

    $this->actingAs($member->fresh())->get('/shop/pack')->assertOk();
});
