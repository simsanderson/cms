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
