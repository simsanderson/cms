<?php

use App\Enums\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('a person shows their initials, can add a picture, swap it and take it away', function () {
    Storage::fake('uploads');
    $user = person(Role::Member);
    $user->forceFill(['name' => 'Ada Mary Lovelace'])->save();

    $this->actingAs($user)->get('/account')->assertSee('>AL</span>', false)->assertSee('account-menu');

    $this->post('/account/picture', ['picture' => UploadedFile::fake()->image('me.jpg', 900, 600)])->assertRedirect('/account#picture');
    $first = $user->refresh()->avatar;
    Storage::disk('uploads')->assertExists($first);
    expect(getimagesizefromstring(Storage::disk('uploads')->get($first))[0])->toBe(256);

    $this->post('/account/picture', ['picture' => UploadedFile::fake()->image('again.png')]);
    Storage::disk('uploads')->assertMissing($first);

    $second = $user->refresh()->avatar;
    $this->delete('/account/picture')->assertRedirect('/account#picture');
    expect($user->refresh()->avatar)->toBeNull();
    Storage::disk('uploads')->assertMissing($second);
});

test('a picture goes with the person, and only pictures are taken', function () {
    Storage::fake('uploads');
    $user = person(Role::Member);
    $this->actingAs($user)->post('/account/picture', ['picture' => UploadedFile::fake()->create('me.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('picture');

    $this->post('/account/picture', ['picture' => UploadedFile::fake()->image('me.jpg')]);
    $path = $user->refresh()->avatar;
    $user->delete();
    Storage::disk('uploads')->assertMissing($path);
});

test('signed in, the header has one avatar and keeps signing out to it', function () {
    App\Models\MenuItem::create(['location' => 'header', 'url' => App\Models\MenuItem::ACCOUNT, 'position' => 0]);

    $html = $this->actingAs(person(Role::Member))->get('/account')->getContent();

    expect(substr_count($html, 'member-number account-menu'))->toBe(1)->and(substr_count($html, 'action="'.route('logout').'"'))->toBe(1);
});
