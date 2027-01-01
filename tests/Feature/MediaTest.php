<?php

use App\Enums\Role;
use App\Models\Media;
use App\Models\Post;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('an editor uploads a picture, it shows on a post, and deleting it removes the files', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Editor));

    $this->post('/admin/media', ['files' => [UploadedFile::fake()->image('photo.jpg', 800, 600)]])->assertSessionHasNoErrors();

    $media = Media::sole();
    Storage::disk('uploads')->assertExists([$media->path, $media->thumbPath()]);
    expect($media->only('ext', 'width', 'title'))->toBe(['ext' => 'jpg', 'width' => 800, 'title' => 'photo']);

    $post = Post::create(['title' => 'With picture', 'slug' => 'picture', 'published' => true, 'image_id' => $media->id]);
    $this->get('/blog/picture')->assertOk()->assertSee($media->url, false);

    $this->delete("/admin/media/{$media->id}");
    Storage::disk('uploads')->assertExists([$media->path]);
    $this->delete("/admin/trash/files/{$media->id}");
    expect(Storage::disk('uploads')->allFiles())->toBeEmpty()->and($post->refresh()->image_id)->toBeNull();
});

test('the ending follows what is inside the file, and scripts are refused', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Editor));

    $this->post('/admin/media', ['files' => [UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;')]])->assertSessionHasErrors();
    expect(Storage::disk('uploads')->allFiles())->toBeEmpty();

    // A picture sent under the wrong name is kept as the picture it is.
    $source = UploadedFile::fake()->image('a.png', 2, 2);
    $picture = file_get_contents($source->getRealPath());
    $sent = UploadedFile::fake()->createWithContent('a.jpg', $picture)->mimeType('image/png');
    $this->post('/admin/media', ['files' => [$sent]])->assertSessionHasNoErrors();

    expect(Media::sole()->path)->toEndWith('.png');
});

test('only people who edit content reach the library', function () {
    $this->actingAs(person(Role::Member))->get('/admin/media')->assertForbidden();
    $this->actingAs(person(Role::Editor))->get('/admin/media')->assertOk();
});

test('a photograph larger than any screen is made smaller when uploaded', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Editor));

    $this->post('/admin/media', ['files' => [UploadedFile::fake()->image('phone.jpg', 4000, 3000)]])->assertSessionHasNoErrors();

    $media = Media::sole();
    expect($media->only('width', 'height'))->toBe(['width' => 2560, 'height' => 1920])
        ->and($media->size)->toBe(Storage::disk('uploads')->size($media->path));
});
