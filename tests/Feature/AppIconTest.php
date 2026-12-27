<?php

use App\Enums\Role;
use App\Services\AppIcon;
use App\Services\MediaLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('the owner gives the site its own icon, in every size a phone asks for', function () {
    Storage::fake('uploads');
    $media = app(MediaLibrary::class)->add(UploadedFile::fake()->image('mark.png', 800, 600));
    $this->actingAs(person(Role::Admin))->post('/admin/settings/icon', ['media' => $media->id, 'color' => '#112233'])->assertForbidden();
    $this->actingAs(person(Role::Owner))->post('/admin/settings/icon', ['media' => $media->id, 'color' => '#112233'])->assertSessionHasNoErrors();

    $folder = AppIcon::saved()['folder'];

    foreach (['icon-192.png' => 192, 'icon-512.png' => 512, 'maskable-512.png' => 512, 'apple-touch-icon.png' => 180] as $file => $side) {
        $size = getimagesizefromstring(Storage::disk('uploads')->get("app-icons/$folder/$file"));
        expect([$size[0], $size[1]])->toBe([$side, $side]);
    }

    $this->getJson('/admin-manifest')->assertJsonPath('icons.2.src', AppIcon::url('maskable-512.png'));
    expect(AppIcon::url('icon-192.png'))->toContain("app-icons/$folder/");

    // Deleting the picture from the library leaves the icon.
    app(MediaLibrary::class)->remove($media);
    Storage::disk('uploads')->assertExists("app-icons/$folder/icon-192.png");

    $this->delete('/admin/settings/icon');
    Storage::disk('uploads')->assertMissing("app-icons/$folder/icon-192.png");
    expect(AppIcon::url('maskable-512.png'))->toEndWith('app-icons/icon-512.png');
});

test('a picture too small to be sharp is refused', function () {
    Storage::fake('uploads');
    $media = app(MediaLibrary::class)->add(UploadedFile::fake()->image('tiny.png', 100, 100));

    $this->actingAs(person(Role::Owner))->post('/admin/settings/icon', ['media' => $media->id, 'color' => '#ffffff'])->assertSessionHasErrors('media');
});

test('a picture with a shape gives its own status-bar mark, and a solid one keeps the built-in', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Owner));
    $add = function (bool $shaped) {
        $image = imagecreatetruecolor(600, 600);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, $shaped ? 127 : 0));
        imagefilledellipse($image, 300, 300, 400, 400, imagecolorallocate($image, 200, 0, 0));
        imagepng($image, $path = tempnam(sys_get_temp_dir(), 'icon'));

        return app(MediaLibrary::class)->add(new UploadedFile($path, 'mark.png', null, null, true));
    };

    $this->post('/admin/settings/icon', ['media' => $add(true)->id, 'color' => '#ffffff']);
    expect(AppIcon::url('badge.png'))->toContain('app-icons/'.AppIcon::saved()['folder'].'/badge.png');

    $this->post('/admin/settings/icon', ['media' => $add(false)->id, 'color' => '#ffffff']);
    expect(AppIcon::url('badge.png'))->toEndWith('app-icons/badge.png')->not->toContain(AppIcon::saved()['folder']);
});
