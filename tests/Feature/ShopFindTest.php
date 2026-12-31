<?php

use App\Enums\Role;
use App\Models\Product;

test('the shop can be searched, sorted and narrowed, with a count by each category', function () {
    Product::create(['title' => 'Blue book', 'slug' => 'blue', 'price' => 20, 'category' => 'Books', 'published' => true, 'show_to_all' => true]);
    Product::create(['title' => 'Red badge', 'slug' => 'red', 'price' => 5, 'category' => 'Awards', 'published' => true, 'show_to_all' => true]);

    $this->get('/shop')->assertOk()->assertSee('Books <span>1</span>', false)->assertSee('All <span>2</span>', false);
    $this->get('/shop?q=badge')->assertSee('Red badge')->assertDontSee('Blue book');
    $this->get('/shop?sort=low')->assertSeeInOrder(['Red badge', 'Blue book']);
    $this->get('/shop?sort=high')->assertSeeInOrder(['Blue book', 'Red badge']);
    $this->get('/shop?category=Books')->assertSee('Blue book')->assertDontSee('Red badge');
    $this->get('/shop?q[]=x&sort[]=y')->assertOk();
});

test('the shop can open on a picture for each category', function () {
    Product::create(['title' => 'Blue book', 'slug' => 'blue', 'price' => 20, 'category' => 'Books', 'published' => true, 'show_to_all' => true]);
    Product::create(['title' => 'Red badge', 'slug' => 'red', 'price' => 5, 'category' => 'Awards', 'published' => true, 'show_to_all' => true]);

    $this->actingAs(person(Role::Owner))->post('/admin/products/front', ['opens' => 'categories'])->assertRedirect();

    $this->get('/shop')->assertOk()->assertSee('Books (1)')->assertSee('See every product')->assertDontSee('Blue book');
    $this->get('/shop?all=1')->assertSee('Blue book')->assertSee('Red badge');
    $this->get('/shop?category=Books')->assertSee('Blue book')->assertDontSee('Red badge');
    $this->get('/shop?q=badge')->assertSee('Red badge')->assertDontSee('Blue book');
});
