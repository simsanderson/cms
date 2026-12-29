<?php

use App\Enums\Role;
use App\Models\Ad;
use App\Models\Media;
use App\Models\Page;
use App\Blocks\Blocks;

function adPage(): void
{
    Page::create(['title' => 'News', 'slug' => 'news', 'published' => true, 'blocks' => Blocks::clean([['type' => 'ad', 'props' => ['spot' => 'top']]])]);
}

test('a sold ad shows between its dates, and its views and clicks are counted', function () {
    $picture = Media::create(['disk' => 'uploads', 'name' => 'a', 'path' => 'a.png', 'ext' => 'png', 'type' => 'image/png', 'title' => 'Banner', 'size' => 4]);
    $this->actingAs(person(Role::Editor))->post('/admin/ads', ['name' => 'Feed store', 'spot' => 'top', 'image_id' => $picture->id, 'url' => 'https://store.example', 'paused' => '0'])->assertSessionHasNoErrors();
    $this->post('/admin/ads', ['name' => 'Bad', 'spot' => 'top', 'image_id' => $picture->id, 'url' => 'javascript:alert(1)'])->assertSessionHasErrors('url');
    adPage();
    auth()->logout();
    $ad = Ad::sole();

    $this->get('/news')->assertSee("/ad/{$ad->id}", false);
    $this->get("/ad/{$ad->id}")->assertRedirect('https://store.example');
    expect($ad->refresh()->views)->toBe(1)->and($ad->clicks)->toBe(1);

    $ad->update(['ends_on' => today()->subDay()]);
    $this->get('/news')->assertDontSee("/ad/{$ad->id}", false);
    $this->get("/ad/{$ad->id}")->assertNotFound();
});

test('network code is the owner\'s to set, and fills a spot nothing is sold in', function () {
    $this->actingAs(person(Role::Admin))->post('/admin/settings/ads', ['codes' => ['top' => '<ins id="net"></ins>']])->assertForbidden();
    $this->actingAs(person(Role::Owner))->post('/admin/settings/ads', ['head' => '<script data-net></script>', 'codes' => ['top' => '<ins id="net"></ins>']])->assertSessionHasNoErrors();
    adPage();
    auth()->logout();

    $this->get('/news')->assertSee('<ins id="net"></ins>', false)->assertSee('<script data-net></script>', false);
});
